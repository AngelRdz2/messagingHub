<?php

namespace App\Http\Controllers;

use App\Messaging\InboundMessageService;
use App\Messaging\StatusUpdateService;
use App\Models\Channel;
use App\WhatsApp\WhatsAppManager;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Webhooks de Meta/Twilio para un número (canal):
 *  GET  /api/webhooks/whatsapp/{key}  verificación de suscripción de Meta (hub.challenge)
 *  POST /api/webhooks/whatsapp/{key}  mensajes entrantes y estados de entrega
 */
class ProviderWebhookController
{
    public function __construct(
        private WhatsAppManager $whatsapp,
        private InboundMessageService $inbound,
        private StatusUpdateService $statuses,
    ) {}

    public function verify(Request $request, Channel $channel): Response
    {
        abort_unless($channel->is_active, 404);

        return $this->whatsapp->for($channel)->verificationChallenge($request) ?? response('Not found', 404);
    }

    public function receive(Request $request, Channel $channel): Response
    {
        abort_unless($channel->is_active, 404);
        $provider = $this->whatsapp->for($channel);

        if (! $provider->validateWebhookSignature($request)) {
            Log::warning('Webhook de WhatsApp rechazado: firma inválida', ['channel' => $channel->key, 'ip' => $request->ip()]);

            return response('Firma inválida', 403);
        }

        $payload = $provider->parseWebhook($request);
        $channel->loadMissing('tenant', 'botRole');

        foreach ($payload->messages as $message) {
            try {
                $this->inbound->receive($channel, $message);
            } catch (Throwable $e) {
                report($e);
            }
        }

        foreach ($payload->statuses as $status) {
            try {
                $this->statuses->apply($status);
            } catch (Throwable $e) {
                report($e);
            }
        }

        // Twilio espera TwiML; una respuesta vacía indica "sin respuesta automática" (el bot responde por la API).
        if ($provider->name() === 'twilio') {
            return response('<?xml version="1.0" encoding="UTF-8"?><Response></Response>', 200, ['Content-Type' => 'text/xml']);
        }

        return response()->json(['received' => count($payload->messages), 'statuses' => count($payload->statuses)]);
    }
}
