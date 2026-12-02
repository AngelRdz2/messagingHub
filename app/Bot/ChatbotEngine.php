<?php

namespace App\Bot;

use App\Bot\Contracts\BotRole;
use App\Bot\Data\VerificationOutcome;
use App\Bot\Data\VerificationResult;
use App\Enums\ChatbotState;
use App\Enums\SenderType;
use App\Messaging\ConversationService;
use App\Messaging\MessageSender;
use App\Messaging\TextRenderer;
use App\Models\Channel;
use App\Models\ChatbotFlow;
use App\Models\ChatbotSession;
use App\Models\Conversation;

/**
 * Motor del bot basado en reglas, común a todos los roles.
 *
 * El motor maneja la conversación: intenciones del rol (chatbot_flows), menú, transferencia a asesor, estado de la
 * verificación, intentos fallidos y bloqueo. El rol aporta lo que depende del negocio: qué consultas requieren identidad,
 * cómo se verifica y qué se responde.
 *
 * Seguridad: las intenciones protegidas solo se responden con identidad verificada. El contact_ref verificado lo guarda
 * el motor en la sesión y se lo entrega al rol; el contacto nunca puede elegir de quién consulta información.
 */
class ChatbotEngine
{
    public function __construct(
        private IntentDetector $detector,
        private MessageSender $sender,
        private TextRenderer $renderer,
        private ConversationService $conversations,
        private BotRoleResolver $roles,
    ) {}

    public function handle(Conversation $conversation, string $text): void
    {
        $channel = $conversation->channel;
        $role = $this->roles->for($channel);
        if ($role === null || ! $channel->setting('bot.enabled', true) || ! $conversation->isBotHandling()) {
            return;
        }

        $session = ChatbotSession::firstOrCreate(['conversation_id' => $conversation->id], ['state' => ChatbotState::Idle]);
        $session->forceFill(['last_interaction_at' => now()])->save();
        $this->expireVerification($session);

        $flow = $this->detector->detect($text, (int) $channel->bot_role_id);

        // Solicitar asesor siempre tiene prioridad, incluso a mitad de una verificación o con la sesión bloqueada.
        if ($flow?->intent === 'agent') {
            $this->conversations->requestAgent($conversation);

            return;
        }

        if ($session->isLocked()) {
            $this->reply($conversation, 'Por seguridad, la consulta de información está bloqueada temporalmente por varios intentos fallidos. Escribe *asesor* si necesitas ayuda de una persona.');

            return;
        }

        if (in_array($flow?->intent, ['menu', 'greeting'], true) && $session->state !== ChatbotState::Idle) {
            $session->forceFill(['state' => ChatbotState::Idle, 'pending_intent' => null])->save();
        }

        match ($session->state) {
            ChatbotState::AwaitingDui => $this->applyVerification($conversation, $session, $role, $role->identity()->begin($conversation, $text)),
            ChatbotState::AwaitingSecondFactor => $this->handleSecondFactor($conversation, $session, $role, $text),
            default => $this->handleIntent($conversation, $session, $role, $flow, $text),
        };
    }

    /* ============================== Intenciones ============================== */

    private function handleIntent(Conversation $conversation, ChatbotSession $session, BotRole $role, ?ChatbotFlow $flow, string $text): void
    {
        $channel = $conversation->channel;

        // Selección de una opción después de un listado ("1", "2"...)
        $options = $session->context['options'] ?? [];
        $digit = IntentDetector::normalize($text);
        if ($options && ctype_digit($digit) && isset($options[(int) $digit - 1]) && $session->isVerified()) {
            $this->clearContext($session, 'options');
            $this->reply($conversation, $role->answerOption($conversation, (string) $session->contact_ref, $options[(int) $digit - 1]) ?? $this->text($channel, 'bot.fallback_message'));

            return;
        }

        if ($flow === null) {
            $this->reply($conversation, $this->text($channel, 'bot.fallback_message'));

            return;
        }

        if (in_array($flow->intent, $role->protectedIntents(), true) || $flow->requires_verification) {
            if (! $session->isVerified()) {
                $session->forceFill(['state' => ChatbotState::AwaitingDui, 'pending_intent' => $flow->intent])->save();
                $this->reply($conversation, $role->identity()->prompt($conversation));

                return;
            }
            $this->answer($conversation, $session, $role, $flow->intent);

            return;
        }

        match ($flow->intent) {
            'greeting', 'menu' => $this->reply($conversation, $this->text($channel, 'bot.welcome_message')),
            'logout' => $this->logout($conversation, $session, $flow),
            default => $flow->response
                ? $this->reply($conversation, $this->renderer->render($flow->response, $channel->tenant))
                : $this->reply($conversation, $this->text($channel, 'bot.fallback_message')),
        };
    }

    /** Respuesta del rol para el contacto verificado; si trae opciones, se recuerdan para el siguiente mensaje. */
    private function answer(Conversation $conversation, ChatbotSession $session, BotRole $role, ?string $intent, bool $justVerified = false): void
    {
        $answer = $role->answer($conversation, $intent, (string) $session->contact_ref, $justVerified);

        if ($answer->options !== []) {
            $session->forceFill(['context' => array_merge($session->context ?? [], ['options' => $answer->options])])->save();
        }

        $this->reply($conversation, $answer->text);
    }

    private function logout(Conversation $conversation, ChatbotSession $session, ChatbotFlow $flow): void
    {
        $session->forceFill(['contact_ref' => null, 'verified_at' => null, 'verification_expires_at' => null, 'state' => ChatbotState::Idle, 'context' => null])->save();
        $this->reply($conversation, $this->renderer->render((string) $flow->response, $conversation->channel->tenant));
    }

    /* =========================== Verificación de identidad =========================== */

    private function handleSecondFactor(Conversation $conversation, ChatbotSession $session, BotRole $role, string $text): void
    {
        $candidate = $session->context['candidate_ref'] ?? null;
        $result = $candidate !== null
            ? $role->identity()->confirm($conversation, (string) $candidate, $text)
            : VerificationResult::restart();

        $this->applyVerification($conversation, $session, $role, $result);
    }

    private function applyVerification(Conversation $conversation, ChatbotSession $session, BotRole $role, VerificationResult $result): void
    {
        match ($result->outcome) {
            VerificationOutcome::Invalid => $this->reply($conversation, (string) $result->message),
            VerificationOutcome::Challenge => $this->challenge($conversation, $session, (string) $result->contactRef, (string) $result->message),
            VerificationOutcome::Verified => $this->verified($conversation, $session, $role, (string) $result->contactRef, (string) $result->methodLabel),
            VerificationOutcome::Failed => $this->fail($conversation, $session, $result->message, $result->keepState),
            VerificationOutcome::Restart => $this->restart($conversation, $session),
        };
    }

    private function challenge(Conversation $conversation, ChatbotSession $session, string $candidateRef, string $message): void
    {
        $session->forceFill([
            'state' => ChatbotState::AwaitingSecondFactor,
            'context' => array_merge($session->context ?? [], ['candidate_ref' => $candidateRef]),
        ])->save();
        $this->reply($conversation, $message);
    }

    private function verified(Conversation $conversation, ChatbotSession $session, BotRole $role, string $contactRef, string $methodLabel): void
    {
        $intent = $session->pending_intent;
        $session->forceFill([
            'contact_ref' => $contactRef,
            'verified_at' => now(),
            'verification_expires_at' => now()->addMinutes((int) $conversation->channel->setting('bot.verification_ttl_minutes', 30)),
            'state' => ChatbotState::Idle,
            'pending_intent' => null,
            'failed_attempts' => 0,
            'context' => array_diff_key($session->context ?? [], ['candidate_ref' => 1]),
        ])->save();

        // La conversación queda identificada con el contacto verificado.
        if ($conversation->contact_ref === null) {
            $conversation->forceFill(['contact_ref' => $contactRef])->save();
        }

        $this->conversations->event($conversation, '🔐 Identidad verificada ('.$methodLabel.').');
        $this->answer($conversation, $session->fresh(), $role, $intent, justVerified: true);
    }

    private function fail(Conversation $conversation, ChatbotSession $session, ?string $message, bool $keepState): void
    {
        $channel = $conversation->channel;
        $attempts = $session->failed_attempts + 1;

        if ($attempts >= (int) $channel->setting('bot.max_failed_attempts', 3)) {
            $session->forceFill([
                'failed_attempts' => 0, 'state' => ChatbotState::Idle, 'pending_intent' => null,
                'locked_until' => now()->addMinutes((int) $channel->setting('bot.lock_minutes', 30)), 'context' => null,
            ])->save();
            $this->conversations->event($conversation, '⚠️ Verificación de identidad bloqueada por intentos fallidos.');
            $this->reply($conversation, 'No fue posible verificar tu identidad. Por seguridad bloqueamos la consulta temporalmente. Escribe *asesor* para que una persona de nuestro equipo te ayude.');

            return;
        }

        $session->forceFill(['failed_attempts' => $attempts, 'state' => $keepState ? $session->state : ChatbotState::AwaitingDui])->save();
        // Mensaje genérico: no se revela si el identificador existe o no.
        $this->reply($conversation, $message ?? 'No pudimos verificar tu identidad con los datos proporcionados. Inténtalo de nuevo o escribe *asesor*.');
    }

    /** El candidato de la verificación ya no existe: se vuelve al inicio. */
    private function restart(Conversation $conversation, ChatbotSession $session): void
    {
        $session->forceFill(['state' => ChatbotState::Idle])->save();
        $this->reply($conversation, $this->text($conversation->channel, 'bot.fallback_message'));
    }

    private function expireVerification(ChatbotSession $session): void
    {
        if ($session->contact_ref && ! $session->isVerified()) {
            $session->forceFill(['contact_ref' => null, 'verified_at' => null, 'verification_expires_at' => null, 'context' => null])->save();
        }
    }

    /* ================================ Utilidades ================================ */

    private function text(Channel $channel, string $key): string
    {
        return $this->renderer->render((string) $channel->setting($key), $channel->tenant);
    }

    private function reply(Conversation $conversation, string $text): void
    {
        $this->sender->replyInConversation($conversation, $text, SenderType::Bot);
    }

    private function clearContext(ChatbotSession $session, string $key): void
    {
        $context = $session->context ?? [];
        unset($context[$key]);
        $session->forceFill(['context' => $context ?: null])->save();
    }
}
