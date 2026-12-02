<?php

namespace App\Http\Controllers\Api\V1;

use App\Messaging\Data\Agent;
use App\Models\Channel;
use App\Models\Conversation;
use App\Models\Tenant;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;

/** Utilidades comunes: empresa autenticada y verificación de que cada recurso le pertenece. */
abstract class ApiController
{
    protected function tenant(Request $request): Tenant
    {
        return $request->attributes->get('tenant');
    }

    /** Canal indicado por su key o, si la empresa tiene uno solo activo, ese. */
    protected function channel(Tenant $tenant, ?string $key): Channel
    {
        $channels = $tenant->channels()->where('is_active', true)->with('tenant', 'botRole');

        if ($key !== null && $key !== '') {
            return $channels->where('key', $key)->first() ?? $this->fail(404, 'channel_not_found', 'Canal no encontrado.');
        }

        $all = $channels->limit(2)->get();

        return $all->count() === 1 ? $all->first() : $this->fail(422, 'channel_required', 'Indica el canal (campo channel): la empresa tiene varios números o ninguno activo.');
    }

    protected function ownConversation(Tenant $tenant, Conversation $conversation): Conversation
    {
        $conversation->loadMissing('channel.tenant', 'channel.botRole');

        return $conversation->channel->tenant_id === $tenant->id ? $conversation : $this->fail(404, 'not_found', 'Conversación no encontrada.');
    }

    /** Asesor del sistema de la empresa que hace la acción: {"agent": {"ref": "12", "name": "Carlos"}} */
    protected function agent(Request $request): Agent
    {
        $request->validate(['agent' => ['required', 'array'], 'agent.ref' => ['nullable', 'string', 'max:100'], 'agent.name' => ['required', 'string', 'max:150']]);

        return Agent::fromArray($request->input('agent'));
    }

    protected function fail(int $status, string $code, string $message): never
    {
        throw new HttpResponseException(response()->json(['message' => $message, 'code' => $code], $status));
    }
}
