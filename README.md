# Messaging Hub — API de mensajes y bot

API en Laravel para **enviar y recibir mensajes de WhatsApp** y atender con un **bot que se asigna por roles**.
La usan varios sistemas (el CRM de cobranza, un sistema automotriz…) para no programar lo mismo en cada uno.

```
 CRM cobranza ──┐   API v1 (llave por empresa)      ┌─► Meta Cloud API
 Sist. automotriz ┼──────────────────► MESSAGING HUB ┼─► Twilio
 Otro sistema ──┘ ◄── webhooks firmados ──          └─► Simulador (pruebas)
                  ◄── el bot consulta las "herramientas" HTTP de cada sistema ──
```

**Reglas del diseño**

- El hub **no guarda datos de negocio** (saldos, artículos, vehículos). Guarda números, conversaciones y mensajes.
- Cada sistema es una **empresa** (`tenant`) con su llave de API y sus **canales** (números de WhatsApp).
- A cada canal se le asigna un **rol del bot**: sus intenciones (palabras clave), cuáles requieren identidad verificada
  y la URL de las **herramientas** del sistema que responden ("¿cuánto debo?", "¿está listo mi carro?").
- La verificación de identidad la decide el sistema, pero el **estado** (intentos, bloqueo, vencimiento) lo lleva el hub.
  El `contact_ref` verificado lo guarda el hub y se lo pasa a las herramientas: **el contacto nunca puede elegir de quién
  consulta información**.

Stack: PHP 8.4, Laravel 13, MySQL 8 (pruebas en SQLite en memoria).

---

## Instalación (Herd en Windows)

```bash
cd C:\Users\MiguelAmaya\PhpstormProjects\messaging-hub
composer install
copy .env.example .env          # ajustar DB_* y HUB_PUBLIC_URL
php artisan key:generate
php artisan migrate
```

Procesos en segundo plano (envíos, webhooks hacia los sistemas):

```bash
php artisan queue:work --queue=whatsapp,webhooks,default
```

Pruebas: `php artisan test`.

> `APP_KEY` cifra las credenciales de los canales y los secretos de las empresas. Si se pierde, hay que volver a
> registrarlos.

## Panel de administración

`https://<hub>/` (inicio de sesión). Ahí se configuran:

- **Números** (`/numeros`): proveedor de cada número (Meta, Twilio o simulador) con sus credenciales cifradas, rol del
  bot que lo atiende, límite de envíos, URL del webhook para registrar en Meta/Twilio y prueba de envío.
- **Empresas** (`/empresas`): sistemas que usan el hub, su URL de eventos y su llave de API (se muestra una sola vez;
  se puede renovar).

Administradores: `php artisan hub:admin correo@ejemplo.com` (pide la contraseña) o `--generate` para generar una.

Los sistemas (como el CRM) ya no configuran Meta ni Twilio: solo se conectan al hub con su llave.

## Alta por comandos (alternativa al panel)

```bash
# 1) Empresa: muestra UNA sola vez la llave de API y el secreto de webhooks
php artisan hub:tenant "CRM Cobranza" --company="Almacenes XYZ" --webhook-url=https://crm.ejemplo.com/hub/webhook

# 2) Número de WhatsApp (simulator | meta | twilio). Las credenciales se piden en pantalla.
php artisan hub:channel crm-cobranza --provider=simulator --name="Pruebas"

# 3) Rol del bot con intenciones iniciales (base | cobranza | automotriz) y asignarlo al canal
php artisan hub:role crm-cobranza "Cobranza" --preset=cobranza --tools-url=https://crm.ejemplo.com/hub/tools --channel=ch_...
```

Llave nueva (la anterior deja de funcionar): `php artisan hub:tenant crm-cobranza --rotate-key`.

En Meta/Twilio se registra la URL que muestra `hub:channel`: `https://<hub>/api/webhooks/whatsapp/{key del canal}`.

---

## API v1

Todas las peticiones llevan `Authorization: Bearer hub_...` y responden JSON. Los errores de reglas devuelven 422 con
`{"message": "...", "code": "..."}`.

| Método | Ruta | Para qué |
|---|---|---|
| GET | `/api/v1/channels` | Números de la empresa (key, proveedor, rol, URL del webhook) |
| POST | `/api/v1/messages` | Enviar un mensaje (se encola) |
| POST | `/api/v1/messages/batch` | Hasta 1000 mensajes (campañas); resultado por cada uno |
| GET | `/api/v1/messages/{id}` | Estado de un mensaje |
| GET | `/api/v1/conversations` | Bandeja: filtros `status`, `phone`, `contact_ref`, `channel` |
| GET | `/api/v1/conversations/{id}` | Conversación con su línea de tiempo |
| POST | `/api/v1/conversations/{id}/messages` | Respuesta de un asesor |
| POST | `/api/v1/conversations/{id}/notes` | Nota interna (no se envía) |
| POST | `/api/v1/conversations/{id}/take` | El asesor toma la conversación |
| POST | `/api/v1/conversations/{id}/handoff` | Pasarla a un asesor |
| POST | `/api/v1/conversations/{id}/return-to-bot` | Devolverla al bot |
| POST | `/api/v1/conversations/{id}/close` | Cerrarla |
| GET / PUT | `/api/v1/contacts/{phone}` | Vincular el número con el id del contacto en el sistema y su baja |

### Enviar un mensaje

```json
POST /api/v1/messages
{
  "channel": "ch_...",                 // opcional si la empresa tiene un solo número
  "to": "7012-3456",
  "text": "Hola María, su cuota de $35.00 vence el 05/12.",
  "type": "direct",                    // direct | campaign (campaign respeta la lista de bajas)
  "idempotency_key": "cobro-151-2026-12",   // repetir la petición no duplica el envío
  "template": {"name": "cobranza_recordatorio", "language": "es", "parameters": ["María", "35.00", "05/12"]},
  "contact_ref": "151",                // id del cliente en el sistema (vincula el número)
  "metadata": {"campaign_ref": "nov"}, // vuelve tal cual en el webhook message.status
  "record_in_conversation": true,      // el mensaje queda en la conversación (respuesta llega a la bandeja)
  "agent": {"ref": "12", "name": "Carlos"}   // opcional: lo envía un asesor
}
```

- Fuera de la ventana de 24 h (el contacto no ha escrito), WhatsApp exige una **plantilla aprobada**: sin `template`
  responde 422 `outside_service_window`. `template.name` es el nombre aprobado en Meta o el Content SID (`HX…`) en Twilio.
- `type: "campaign"` a un contacto dado de baja → 422 `opted_out`.
- Códigos: `invalid_phone`, `channel_not_found`, `channel_required`, `outside_service_window`, `opted_out`.

### Respuesta de un asesor

```json
POST /api/v1/conversations/42/messages
{"body": "Hola, soy Carlos. ¿En qué te ayudo?", "agent": {"ref": "12", "name": "Carlos"}}
```

---

## Webhooks del hub hacia cada sistema

`POST {webhook_url}` con JSON `{"id", "event", "created_at", "data"}` y encabezados `X-Hub-Event`, `X-Hub-Delivery`,
`X-Hub-Timestamp` y `X-Hub-Signature`. Si el sistema no responde 2xx se reintenta (10 s, 1 min, 5 min, 15 min, 1 h).

| Evento | `data` |
|---|---|
| `message.received` | `message`, `conversation`, `is_new_conversation` |
| `message.sent` | `message`, `conversation` (respuestas que genera el hub: bot y avisos; para la copia del sistema) |
| `message.status` | `message` (solo mensajes enviados por la API: `sent`, `delivered`, `read`, `failed`) |
| `contact.opted_out` | `phone`, `contact_ref`, `conversation_id` |
| `conversation.handoff_requested` | `conversation`, `reason`, `within_business_hours` |

**Validar la firma** (igual para las herramientas del bot):

```php
$expected = 'sha256='.hash_hmac('sha256', $timestamp.'.'.$rawBody, $secreto);
$valida = hash_equals($expected, $request->header('X-Hub-Signature'))
    && abs(time() - (int) $request->header('X-Hub-Timestamp')) <= 300;
```

---

## Herramientas que expone cada sistema para su rol del bot

El hub llama `POST {tools_url}/{herramienta}` con JSON firmado (mismos encabezados que los webhooks). Todas reciben
`conversation: {id, channel, phone, contact_ref, contact_name}`. Si el sistema no responde, el bot contesta
"no podemos consultar tu información" y no cuenta un intento fallido.

| Herramienta | Recibe | Responde |
|---|---|---|
| `identity/begin` | `input` (lo que escribió el contacto: DUI, placa…) | resultado de verificación |
| `identity/confirm` | `candidate_ref`, `input` (segundo factor) | resultado de verificación |
| `answer` | `intent`, `contact_ref`, `just_verified` | `{"text": "...", "options": [11, 12]}` |
| `option` | `contact_ref`, `option_id` (eligió "1", "2"… de `options`) | `{"text": "..."}` o `{"text": null}` |

Resultado de verificación:

```json
{"outcome": "verified",  "contact_ref": "151", "method_label": "número registrado"}
{"outcome": "challenge", "contact_ref": "151", "message": "Escribe los últimos 4 dígitos de tu contrato."}
{"outcome": "failed",    "message": "No pudimos verificar tu identidad…", "keep_state": false}
{"outcome": "invalid",   "message": "El DUI debe tener 9 dígitos."}   // no cuenta como intento
{"outcome": "restart"}
```

- `failed` cuenta un intento; al llegar a `bot.max_failed_attempts` el hub bloquea la consulta `bot.lock_minutes`.
- El mensaje de `failed` no debe revelar si el identificador existe.
- En `answer`/`option`, `contact_ref` es siempre el que el hub guardó al verificar: úsalo para buscar los datos.

### Ejemplo: rol "Cobranza" (CRM) vs. rol "Automotriz"

| | Cobranza | Automotriz |
|---|---|---|
| Intenciones protegidas | `balance`, `articles`, `installments`, `next_payment` | `vehicle_status`, `service_history`, `financing_balance` |
| Identificador | DUI + número registrado / OTP / contrato | Placa |
| `answer` responde | saldo, cuotas, fechas de pago | estado del vehículo, servicios, saldo del financiamiento |

Mismo motor, mismo hub; cambia el rol asignado al número.

---

## Configuración por empresa y por rol

`tenants.settings` y `bot_roles.settings` sobrescriben los valores de `config/hub.php` (`defaults`): nombre de la empresa,
horario, palabras de baja y textos del bot (`bot.welcome_message`, `bot.identity_prompt`, `bot.agent_transfer_message`,
`bot.out_of_hours_message`…). Los textos admiten `{{empresa}}`, `{{telefono_empresa}}`, `{{correo_empresa}}`,
`{{horario}}` y `{{fecha_actual}}`.

## Mapa del código

```
app/
├── WhatsApp/          Contrato del proveedor + Simulador, Meta Cloud API, Twilio (credenciales por canal)
├── Messaging/         MessageSender (único punto de salida), OutboundMessageService (reglas de la API),
│                      InboundMessageService, StatusUpdateService, ConversationService, TenantWebhooks, BusinessHours
├── Bot/               ChatbotEngine (motor común), IntentDetector, BotRoleResolver, Roles/RemoteBotRole, ToolClient, RolePresets
├── Jobs/              SendMessageJob (límite por canal y reintentos), DeliverTenantWebhook
├── Http/              API v1, webhooks de proveedores, AuthenticateTenant (llave de API)
├── Console/Commands/  hub:tenant, hub:channel, hub:role
└── Support/           Phone, Signature (firma de webhooks y herramientas)
```

## Sistemas conectados

- **CRM de cobranza** (`client-management`): proveedor "Hub de mensajería" en Configuración › WhatsApp. Envía por
  `POST /api/v1/messages`, recibe los eventos en `https://<crm>/api/hub/webhook` y expone las herramientas del rol
  "Cobranza" en `https://<crm>/api/hub/tools`. Pasos en su `CONTEXT.md` §5.2.

## Pendiente

- Prueba real de punta a punta con ambos proyectos corriendo (hasta ahora cada lado se probó simulando al otro).
- Editar roles del bot e intenciones desde el panel (hoy con `hub:role` y plantillas cobranza/automotriz).
- Driver de rol con IA (además de reglas) usando las mismas herramientas.
