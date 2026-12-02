<?php

namespace App\Bot;

use App\Models\BotRole;
use App\Support\Signature;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Llama a las herramientas que expone el sistema de una empresa para su rol del bot:
 * POST {tools_url}/{herramienta} con JSON, firmado como los webhooks (X-Hub-Timestamp, X-Hub-Signature).
 */
class ToolClient
{
    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>|null null si la herramienta no está configurada, no respondió o respondió algo inválido
     */
    public function call(BotRole $role, string $tool, array $payload): ?array
    {
        if (! $role->tools_url) {
            return null;
        }

        $role->loadMissing('tenant');
        $body = (string) json_encode(['tool' => $tool] + $payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        try {
            $response = Http::timeout((int) config('hub.tools.timeout', 8))
                ->acceptJson()
                ->withHeaders(['X-Hub-Tool' => $tool] + Signature::headers($body, (string) $role->tenant->webhook_secret))
                ->withBody($body, 'application/json')
                ->post(rtrim($role->tools_url, '/').'/'.$tool);
        } catch (ConnectionException $e) {
            Log::warning('Bot: no se pudo conectar con la herramienta', ['role' => $role->id, 'tool' => $tool, 'error' => $e->getMessage()]);

            return null;
        }

        $json = $response->json();
        if (! $response->successful() || ! is_array($json)) {
            Log::warning('Bot: la herramienta respondió con error', ['role' => $role->id, 'tool' => $tool, 'status' => $response->status()]);

            return null;
        }

        return $json;
    }
}
