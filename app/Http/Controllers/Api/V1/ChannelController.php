<?php

namespace App\Http\Controllers\Api\V1;

use App\Models\Channel;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** GET /v1/channels — números de WhatsApp de la empresa autenticada. */
class ChannelController extends ApiController
{
    public function index(Request $request): JsonResponse
    {
        $channels = $this->tenant($request)->channels()->with('botRole:id,name')->orderBy('id')->get();

        return response()->json(['data' => $channels->map(fn (Channel $c) => [
            'key' => $c->key,
            'name' => $c->name,
            'provider' => $c->provider,
            'phone_number' => $c->phone_number,
            'bot_role' => $c->botRole?->name,
            'is_active' => $c->is_active,
            'webhook_url' => $c->webhookUrl(),
        ])]);
    }
}
