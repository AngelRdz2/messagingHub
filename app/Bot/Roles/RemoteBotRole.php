<?php

namespace App\Bot\Roles;

use App\Bot\Contracts\BotRole as BotRoleContract;
use App\Bot\Contracts\IdentityVerifier;
use App\Bot\Data\BotAnswer;
use App\Bot\Data\VerificationResult;
use App\Bot\ToolClient;
use App\Models\BotRole;
use App\Models\Conversation;

/**
 * Rol cuyo negocio vive en el sistema de la empresa: el hub le pregunta por HTTP.
 *
 * Herramientas que el sistema debe exponer en {tools_url}:
 *  POST identity/begin    {conversation, input}                         → resultado de verificación
 *  POST identity/confirm  {conversation, candidate_ref, input}          → resultado de verificación
 *  POST answer            {conversation, intent, contact_ref, just_verified} → {text, options?}
 *  POST option            {conversation, contact_ref, option_id}        → {text|null}
 * Resultado de verificación: {outcome: invalid|challenge|verified|failed|restart, message?, contact_ref?, method_label?, keep_state?}
 *
 * contact_ref en answer/option es SIEMPRE el que el motor guardó al verificar: el contacto no puede elegirlo.
 */
class RemoteBotRole implements BotRoleContract, IdentityVerifier
{
    public function __construct(
        private BotRole $role,
        private ToolClient $tools,
    ) {}

    public function protectedIntents(): array
    {
        return array_values((array) ($this->role->protected_intents ?? []));
    }

    public function identity(): IdentityVerifier
    {
        return $this;
    }

    public function prompt(Conversation $conversation): string
    {
        return (string) $this->role->setting('bot.identity_prompt');
    }

    public function begin(Conversation $conversation, string $input): VerificationResult
    {
        return $this->verification('identity/begin', ['conversation' => $this->context($conversation), 'input' => $input]);
    }

    public function confirm(Conversation $conversation, string $candidateRef, string $input): VerificationResult
    {
        return $this->verification('identity/confirm', ['conversation' => $this->context($conversation), 'candidate_ref' => $candidateRef, 'input' => $input]);
    }

    public function answer(Conversation $conversation, ?string $intent, string $contactRef, bool $justVerified = false): BotAnswer
    {
        $data = $this->tools->call($this->role, 'answer', [
            'conversation' => $this->context($conversation),
            'intent' => $intent,
            'contact_ref' => $contactRef,
            'just_verified' => $justVerified,
        ]);

        $text = is_array($data) && is_string($data['text'] ?? null) && trim($data['text']) !== '' ? $data['text'] : null;
        if ($text === null) {
            return new BotAnswer($this->unavailable());
        }

        $options = array_values(array_filter((array) ($data['options'] ?? []), fn ($o) => is_int($o) || (is_string($o) && $o !== '')));

        return new BotAnswer($text, $options);
    }

    public function answerOption(Conversation $conversation, string $contactRef, int|string $optionId): ?string
    {
        $data = $this->tools->call($this->role, 'option', [
            'conversation' => $this->context($conversation),
            'contact_ref' => $contactRef,
            'option_id' => $optionId,
        ]);

        if ($data === null) {
            return $this->unavailable();
        }

        return is_string($data['text'] ?? null) && trim($data['text']) !== '' ? $data['text'] : null;
    }

    /** @param array<string, mixed> $payload */
    private function verification(string $tool, array $payload): VerificationResult
    {
        $data = $this->tools->call($this->role, $tool, $payload);

        // Si el sistema no responde, se vuelve a pedir el dato sin contarlo como intento fallido.
        return ($data !== null ? VerificationResult::fromArray($data) : null) ?? VerificationResult::invalid($this->unavailable());
    }

    /** @return array<string, mixed> datos de la conversación que recibe cada herramienta */
    private function context(Conversation $conversation): array
    {
        return [
            'id' => $conversation->id,
            'channel' => $conversation->channel?->key,
            'phone' => $conversation->phone,
            'contact_ref' => $conversation->contact_ref,
            'contact_name' => $conversation->contact_name,
        ];
    }

    private function unavailable(): string
    {
        return (string) $this->role->setting('bot.unavailable_message');
    }
}
