<?php

namespace App\Bot;

use App\Models\BotRole;
use InvalidArgumentException;

/**
 * Plantillas para crear roles del bot con sus intenciones iniciales. Después se ajustan en la base de datos.
 */
final class RolePresets
{
    /** Intenciones que todo rol necesita (asesor, menú, saludo, cerrar sesión, agradecimiento). */
    private const BASE = [
        ['agent', 'Hablar con un asesor', ['asesor', 'hablar con un asesor', 'necesito ayuda', 'quiero hablar con una persona', 'persona', 'humano', 'agente', 'ejecutivo', 'operador', 'atencion personalizada'], null, false, 100],
        ['thanks', 'Agradecimiento', ['gracias', 'muchas gracias', 'ok gracias', 'perfecto', 'excelente'], '¡Con mucho gusto! 😊 Si necesitas algo más, escribe *menú*.', false, 20],
        ['menu', 'Menú principal', ['menu', 'opciones', 'inicio', 'ayuda', 'volver'], null, false, 15],
        ['logout', 'Cerrar consulta verificada', ['salir', 'cerrar sesion', 'terminar'], 'Tu sesión de consulta fue cerrada. Para volver a consultar tu información deberás verificar tu identidad nuevamente. ¡Hasta pronto! 👋', false, 12],
        ['greeting', 'Saludo', ['hola', 'buenos dias', 'buenas tardes', 'buenas noches', 'buenas', 'saludos', 'que tal', 'hey'], null, false, 10],
    ];

    /** @var array<string, array{protected: list<string>, settings: array<string, string>, flows: list<array{0: string, 1: string, 2: list<string>, 3: ?string, 4: bool, 5: int}>}> */
    private const PRESETS = [
        // Cobranza (CRM): las mismas intenciones que el chatbot original del CRM.
        'cobranza' => [
            'protected' => ['balance', 'articles', 'installments', 'next_payment'],
            'settings' => [
                'bot.welcome_message' => "¡Hola! 👋 Bienvenido(a) a {{empresa}}.\n\nPuedo ayudarte con:\n1️⃣ Consultar cuánto debes\n2️⃣ Consultar tus artículos\n3️⃣ Consultar cuotas pendientes\n4️⃣ Consultar tu próxima fecha de pago\n5️⃣ Hablar con un asesor\n6️⃣ Información general\n\nEscribe el número de la opción o tu consulta.",
                'bot.identity_prompt' => 'Con gusto te ayudamos. Para consultar tu información, por favor ingresa tu número de DUI (ejemplo: 01234567-8).',
            ],
            'flows' => [
                ['agent', 'Hablar con un asesor', ['5', 'asesor', 'hablar con un asesor', 'necesito ayuda', 'quiero hablar con una persona', 'persona', 'humano', 'agente', 'ejecutivo', 'operador', 'atencion personalizada'], null, false, 100],
                ['balance', 'Consultar cuánto debo', ['1', 'cuanto debo', 'saldo', 'deuda', 'debo', 'cuanto me falta', 'estado de cuenta'], null, true, 80],
                ['installments', 'Consultar cuotas pendientes', ['3', 'cuotas', 'cuotas pendientes', 'cuantas cuotas', 'me faltan cuotas'], null, true, 75],
                ['next_payment', 'Próxima fecha de pago', ['4', 'fecha de pago', 'proximo pago', 'proxima cuota', 'cuando pago', 'cuando vence', 'vencimiento'], null, true, 74],
                ['articles', 'Consultar mis artículos', ['2', 'articulos', 'articulo', 'productos', 'mis compras', 'que compre', 'contrato', 'contratos'], null, true, 70],
                ['general_info', 'Información general', ['6', 'informacion', 'horario', 'horarios', 'direccion', 'ubicacion', 'sucursal', 'sucursales', 'telefono', 'info'],
                    "📍 *{{empresa}}*\n\n🕗 Horario de atención: {{horario}}\n📞 Teléfono: {{telefono_empresa}}\n✉️ Correo: {{correo_empresa}}\n\nEscribe *menú* para volver a las opciones.", false, 50],
            ],
        ],
        // Taller automotriz: ejemplo de otro rol con otras consultas.
        'automotriz' => [
            'protected' => ['vehicle_status', 'service_history', 'financing_balance'],
            'settings' => [
                'bot.welcome_message' => "¡Hola! 👋 Bienvenido(a) a {{empresa}}.\n\nPuedo ayudarte con:\n1️⃣ Estado de tu vehículo en el taller\n2️⃣ Historial de servicios\n3️⃣ Saldo de tu financiamiento\n4️⃣ Hablar con un asesor\n\nEscribe el número de la opción o tu consulta.",
                'bot.identity_prompt' => 'Para consultar la información de tu vehículo, escribe el número de placa (ejemplo: P123456).',
            ],
            'flows' => [
                ['agent', 'Hablar con un asesor', ['4', 'asesor', 'hablar con un asesor', 'persona', 'humano', 'agente', 'mecanico'], null, false, 100],
                ['vehicle_status', 'Estado del vehículo', ['1', 'mi carro', 'mi vehiculo', 'estado', 'esta listo', 'taller'], null, true, 80],
                ['service_history', 'Historial de servicios', ['2', 'historial', 'servicios', 'mantenimientos'], null, true, 75],
                ['financing_balance', 'Saldo del financiamiento', ['3', 'saldo', 'cuanto debo', 'financiamiento', 'cuotas'], null, true, 70],
            ],
        ],
    ];

    /** @return list<string> */
    public static function names(): array
    {
        return array_merge(['base'], array_keys(self::PRESETS));
    }

    /** Aplica la plantilla al rol: intenciones protegidas, textos e intenciones (sin borrar las que ya existan). */
    public static function apply(BotRole $role, string $preset): void
    {
        if ($preset !== 'base' && ! isset(self::PRESETS[$preset])) {
            throw new InvalidArgumentException("Plantilla de rol desconocida: {$preset}. Opciones: ".implode(', ', self::names()));
        }

        $definition = self::PRESETS[$preset] ?? ['protected' => [], 'settings' => [], 'flows' => []];
        $flows = collect(self::BASE)->keyBy(0)->merge(collect($definition['flows'])->keyBy(0));

        $role->forceFill([
            'protected_intents' => $definition['protected'],
            'settings' => array_merge($role->settings ?? [], $definition['settings']),
        ])->save();

        foreach ($flows as [$intent, $name, $keywords, $response, $verification, $priority]) {
            $role->flows()->firstOrCreate(['intent' => $intent], [
                'name' => $name,
                'keywords' => $keywords,
                'response' => $response,
                'requires_verification' => $verification,
                'priority' => $priority,
                'is_active' => true,
            ]);
        }
    }
}
