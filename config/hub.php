<?php

/*
| Configuración del hub de mensajería y bot.
| Las credenciales de cada número de WhatsApp se guardan cifradas en el canal (tabla channels), no aquí.
*/
return [
    /*
    | URL pública HTTPS por la que Meta/Twilio alcanzan el hub (dominio de producción o túnel en desarrollo).
    | Se usa para armar las URL de webhooks y validar la firma de Twilio. Si está vacía se usa APP_URL.
    */
    'public_url' => env('HUB_PUBLIC_URL'),

    'meta' => [
        'graph_url' => env('HUB_META_GRAPH_URL', 'https://graph.facebook.com'),
        'api_version' => env('HUB_META_API_VERSION', 'v23.0'),
    ],

    'twilio' => [
        'api_url' => env('HUB_TWILIO_API_URL', 'https://api.twilio.com/2010-04-01'),
    ],

    // Webhooks del hub hacia cada sistema (message.received, message.status, …)
    'webhooks' => [
        'timeout' => (int) env('HUB_WEBHOOK_TIMEOUT', 10),
        'tries' => (int) env('HUB_WEBHOOK_TRIES', 6),
    ],

    // Herramientas que el bot consulta en cada sistema (rol "remote")
    'tools' => [
        'timeout' => (int) env('HUB_TOOLS_TIMEOUT', 8),
    ],

    /*
    | Valores por defecto. Cada empresa (tenants.settings) y cada rol del bot (bot_roles.settings) pueden
    | sobrescribirlos. Los textos admiten {{empresa}}, {{telefono_empresa}}, {{correo_empresa}}, {{horario}} y
    | {{fecha_actual}}.
    */
    'defaults' => [
        'company.name' => 'Nuestra empresa',
        'company.phone' => '',
        'company.email' => '',
        'hours.timezone' => 'America/El_Salvador',
        // día => [desde, hasta] en formato HH:MM; null = cerrado
        'hours.schedule' => [
            'mon' => ['08:00', '17:00'], 'tue' => ['08:00', '17:00'], 'wed' => ['08:00', '17:00'],
            'thu' => ['08:00', '17:00'], 'fri' => ['08:00', '17:00'], 'sat' => ['08:00', '12:00'], 'sun' => null,
        ],

        'opt_out_keywords' => 'STOP, BAJA, NO MAS MENSAJES, CANCELAR SUSCRIPCION',
        'opt_out_message' => 'Has sido dado de baja de nuestras comunicaciones promocionales. Si deseas volver a recibirlas, comunícate con nosotros.',

        'bot.enabled' => true,
        'bot.verification_ttl_minutes' => 30,
        'bot.max_failed_attempts' => 3,
        'bot.lock_minutes' => 30,
        'bot.welcome_message' => "¡Hola! 👋 Bienvenido(a) a {{empresa}}.\n\nEscribe tu consulta o *asesor* para hablar con una persona.",
        'bot.fallback_message' => "Disculpa, no logré entender tu mensaje. 🤔\n\nEscribe *menú* para ver las opciones disponibles o *asesor* para hablar con una persona.",
        'bot.identity_prompt' => 'Con gusto te ayudamos. Para consultar tu información necesitamos verificar tu identidad.',
        'bot.unavailable_message' => 'En este momento no podemos consultar tu información. Inténtalo más tarde o escribe *asesor* para hablar con una persona.',
        'bot.agent_transfer_message' => 'Entendido. 🙋 Te estamos transfiriendo con un asesor. En breve una persona de nuestro equipo continuará la conversación.',
        'bot.out_of_hours_message' => 'Nuestro horario de atención es de {{horario}}. Tu solicitud quedó registrada y un asesor te contactará en cuanto estemos disponibles.',
        'bot.returned_to_bot_message' => 'Gracias por comunicarte con nosotros. Si necesitas algo más, escribe *menú* para ver las opciones.',
    ],
];
