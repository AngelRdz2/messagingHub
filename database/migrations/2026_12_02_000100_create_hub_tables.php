<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Sistema/empresa que usa el hub (el CRM de cobranza, el sistema automotriz…)
        Schema::create('tenants', function (Blueprint $table) {
            $table->id();
            $table->string('name', 150);
            $table->string('slug', 80)->unique();
            $table->string('api_key_hash', 64)->unique(); // sha256 de la llave; la llave solo se muestra al crearla
            $table->string('api_key_prefix', 16);
            $table->string('webhook_url', 500)->nullable(); // adonde el hub avisa los eventos
            $table->text('webhook_secret'); // cifrado; firma de webhooks y de llamadas a herramientas del bot
            $table->json('settings')->nullable(); // empresa, horario y textos (ver config/hub.php)
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        // Rol del bot: personalidad, intenciones y herramientas del sistema que lo usa
        Schema::create('bot_roles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('name', 120);
            $table->string('driver', 30)->default('remote'); // remote = herramientas HTTP del sistema
            $table->string('tools_url', 500)->nullable();
            $table->json('protected_intents')->nullable(); // intenciones que requieren identidad verificada
            $table->json('settings')->nullable(); // sobrescribe textos del bot de la empresa
            $table->timestamps();
        });

        // Número de WhatsApp de una empresa, con su proveedor y credenciales
        Schema::create('channels', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('bot_role_id')->nullable()->constrained()->nullOnDelete(); // null = sin bot
            $table->string('key', 40)->unique(); // identificador público (URL del webhook)
            $table->string('name', 120);
            $table->string('provider', 30); // simulator | meta | twilio
            $table->string('phone_number', 20)->nullable();
            $table->text('credentials')->nullable(); // cifrado (json)
            $table->unsignedInteger('rate_limit_per_minute')->default(60);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        // Contacto de una empresa: vínculo con su id en el sistema y lista de bajas
        Schema::create('contacts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('phone', 20);
            $table->string('contact_ref', 100)->nullable(); // id del contacto en el sistema de la empresa
            $table->string('name', 200)->nullable();
            $table->timestamp('opted_out_at')->nullable();
            $table->timestamps();

            $table->unique(['tenant_id', 'phone']);
            $table->index(['tenant_id', 'contact_ref']);
        });

        Schema::create('conversations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('channel_id')->constrained()->cascadeOnDelete();
            $table->string('phone', 20);
            $table->string('contact_ref', 100)->nullable();
            $table->string('contact_name', 200)->nullable();
            // bot | pending_agent | assigned | in_progress | closed
            $table->string('status', 20)->default('bot')->index();
            $table->string('assigned_agent_ref', 100)->nullable();
            $table->string('assigned_agent_name', 150)->nullable();
            $table->unsignedInteger('unread_count')->default(0);
            $table->timestamp('last_message_at')->nullable()->index();
            $table->timestamp('last_inbound_at')->nullable(); // ventana de atención de 24 h
            $table->string('last_message_preview', 255)->nullable();
            $table->timestamp('agent_requested_at')->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->timestamps();

            $table->unique(['channel_id', 'phone']);
        });

        Schema::create('messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('channel_id')->constrained()->cascadeOnDelete();
            $table->foreignId('conversation_id')->nullable()->constrained()->nullOnDelete();
            $table->string('direction', 10)->index(); // outbound | inbound
            $table->string('sender_type', 20)->index(); // customer | bot | agent | campaign | system
            $table->string('agent_ref', 100)->nullable();
            $table->string('agent_name', 150)->nullable();
            $table->string('phone', 20)->index();
            $table->text('body');
            $table->json('template')->nullable(); // plantilla aprobada: name, language, parameters
            $table->string('provider', 30);
            $table->string('provider_message_id', 191)->nullable()->unique();
            $table->string('idempotency_key', 191)->nullable();
            // pending | queued | sent | delivered | read | failed | received
            $table->string('status', 20)->default('pending')->index();
            $table->string('error_code', 50)->nullable();
            $table->string('error_message', 500)->nullable();
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('delivered_at')->nullable();
            $table->timestamp('read_at')->nullable();
            $table->timestamp('failed_at')->nullable();
            $table->json('metadata')->nullable(); // datos del sistema que envió (customer_ref, campaign_ref…), se devuelven en los webhooks
            $table->json('meta')->nullable(); // uso interno
            $table->timestamps();

            $table->unique(['channel_id', 'idempotency_key']);
        });

        // Línea de tiempo: mensajes, eventos y notas internas
        Schema::create('conversation_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('conversation_id')->constrained()->cascadeOnDelete();
            $table->foreignId('message_id')->nullable()->constrained()->nullOnDelete();
            $table->string('type', 20)->default('message'); // message | event | note
            $table->string('sender_type', 20);
            $table->string('agent_name', 150)->nullable();
            $table->text('body');
            $table->timestamp('created_at')->useCurrent();

            $table->index(['conversation_id', 'id']);
        });

        Schema::create('conversation_assignments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('conversation_id')->constrained()->cascadeOnDelete();
            // agent_requested | taken | returned_to_bot | closed | reopened
            $table->string('action', 30)->index();
            $table->string('agent_ref', 100)->nullable();
            $table->string('agent_name', 150)->nullable();
            $table->string('notes', 500)->nullable();
            $table->timestamp('created_at')->useCurrent();
        });

        Schema::create('chatbot_flows', function (Blueprint $table) {
            $table->id();
            $table->foreignId('bot_role_id')->constrained()->cascadeOnDelete();
            $table->string('intent', 50);
            $table->string('name', 120);
            $table->json('keywords');
            $table->text('response')->nullable();
            $table->boolean('requires_verification')->default(false);
            $table->unsignedSmallInteger('priority')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['bot_role_id', 'intent']);
        });

        Schema::create('chatbot_sessions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('conversation_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('contact_ref', 100)->nullable(); // contacto verificado
            // idle | awaiting_dui (= esperando identificador) | awaiting_second_factor
            $table->string('state', 30)->default('idle');
            $table->string('pending_intent', 50)->nullable();
            $table->json('context')->nullable();
            $table->unsignedTinyInteger('failed_attempts')->default(0);
            $table->timestamp('verified_at')->nullable();
            $table->timestamp('verification_expires_at')->nullable();
            $table->timestamp('locked_until')->nullable();
            $table->timestamp('last_interaction_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('chatbot_sessions');
        Schema::dropIfExists('chatbot_flows');
        Schema::dropIfExists('conversation_assignments');
        Schema::dropIfExists('conversation_entries');
        Schema::dropIfExists('messages');
        Schema::dropIfExists('conversations');
        Schema::dropIfExists('contacts');
        Schema::dropIfExists('channels');
        Schema::dropIfExists('bot_roles');
        Schema::dropIfExists('tenants');
    }
};
