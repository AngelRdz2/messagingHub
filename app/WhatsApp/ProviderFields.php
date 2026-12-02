<?php

namespace App\WhatsApp;

/**
 * Datos que pide cada proveedor de WhatsApp para un número (se guardan cifrados en channels.credentials).
 * Los campos secretos nunca se muestran: en la pantalla se dejan vacíos para conservar el valor guardado.
 */
final class ProviderFields
{
    public const LABELS = [
        'simulator' => 'Simulador (pruebas)',
        'meta' => 'WhatsApp Cloud API (Meta)',
        'twilio' => 'Twilio WhatsApp',
    ];

    public const DESCRIPTIONS = [
        'simulator' => 'No envía mensajes reales. Los números que terminan en 0000 siempre fallan.',
        'meta' => 'API oficial de Meta (Graph API) con tu número de WhatsApp Business.',
        'twilio' => 'WhatsApp a través de Twilio (número propio o Sandbox).',
    ];

    /** @var array<string, array<string, array{label: string, secret: bool, required: bool, hint: ?string}>> */
    public const FIELDS = [
        'simulator' => [
            'failure_rate' => ['label' => 'Errores simulados (%)', 'secret' => false, 'required' => false, 'hint' => 'Porcentaje de envíos que fallan a propósito para probar reintentos (0–100).'],
        ],
        'meta' => [
            'phone_number_id' => ['label' => 'Phone Number ID', 'secret' => false, 'required' => true, 'hint' => 'Meta for Developers › WhatsApp › Configuración de la API.'],
            'business_account_id' => ['label' => 'Business Account ID', 'secret' => false, 'required' => false, 'hint' => null],
            'access_token' => ['label' => 'Access token', 'secret' => true, 'required' => true, 'hint' => 'Token permanente de un usuario del sistema de Meta Business.'],
            'app_secret' => ['label' => 'App secret', 'secret' => true, 'required' => true, 'hint' => 'Valida la firma de los webhooks (X-Hub-Signature-256).'],
            'verify_token' => ['label' => 'Verify token', 'secret' => true, 'required' => true, 'hint' => 'Texto que tú defines y repites en Meta al registrar el webhook.'],
        ],
        'twilio' => [
            'account_sid' => ['label' => 'Account SID', 'secret' => false, 'required' => true, 'hint' => 'Twilio Console › Account Info.'],
            'auth_token' => ['label' => 'Auth token', 'secret' => true, 'required' => true, 'hint' => 'Autentica los envíos y valida la firma de los webhooks.'],
        ],
    ];

    /** @return array<string, array{label: string, secret: bool, required: bool, hint: ?string}> */
    public static function for(string $provider): array
    {
        return self::FIELDS[$provider] ?? [];
    }
}
