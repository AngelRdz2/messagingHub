<?php

namespace App\Http\Controllers\Api\V1;

use App\Messaging\Exceptions\MessageRejected;
use App\Messaging\OutboundMessageService;
use App\Models\Message;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

/**
 * POST /v1/messages        envía un mensaje (se encola; el resultado llega por el webhook message.status)
 * POST /v1/messages/batch  hasta 1000 mensajes en una petición (campañas)
 * GET  /v1/messages/{id}   estado de un mensaje
 */
class MessageController extends ApiController
{
    public function __construct(private OutboundMessageService $outbound) {}

    public function store(Request $request): JsonResponse
    {
        $tenant = $this->tenant($request);
        $data = $request->validate($this->rules());
        $channel = $this->channel($tenant, $data['channel'] ?? null);

        try {
            $message = $this->outbound->send($channel, $data);
        } catch (MessageRejected $e) {
            return response()->json(['message' => $e->getMessage(), 'code' => $e->reason], 422);
        }

        return response()->json(['data' => $message->fresh('channel')->toPayload()], $message->wasRecentlyCreated ? 202 : 200);
    }

    public function batch(Request $request): JsonResponse
    {
        $tenant = $this->tenant($request);
        $request->validate(['channel' => ['nullable', 'string', 'max:40'], 'messages' => ['required', 'array', 'min:1', 'max:1000']]);
        $channel = $this->channel($tenant, $request->input('channel'));

        $results = [];
        foreach ((array) $request->input('messages') as $index => $item) {
            $validator = Validator::make(is_array($item) ? $item : [], $this->rules());
            if ($validator->fails()) {
                $results[] = ['index' => $index, 'error' => ['code' => 'validation_failed', 'message' => $validator->errors()->first(), 'errors' => $validator->errors()->toArray()]];

                continue;
            }

            try {
                $message = $this->outbound->send($channel, $validator->validated());
                $results[] = ['index' => $index, 'data' => $message->fresh('channel')->toPayload()];
            } catch (MessageRejected $e) {
                $results[] = ['index' => $index, 'error' => ['code' => $e->reason, 'message' => $e->getMessage()]];
            }
        }

        return response()->json([
            'data' => $results,
            'accepted' => count(array_filter($results, fn ($r) => isset($r['data']))),
            'rejected' => count(array_filter($results, fn ($r) => isset($r['error']))),
        ]);
    }

    public function show(Request $request, Message $message): JsonResponse
    {
        $message->loadMissing('channel');
        if ($message->channel->tenant_id !== $this->tenant($request)->id) {
            $this->fail(404, 'not_found', 'Mensaje no encontrado.');
        }

        return response()->json(['data' => $message->toPayload()]);
    }

    /** @return array<string, mixed> */
    private function rules(): array
    {
        return [
            'channel' => ['nullable', 'string', 'max:40'],
            'to' => ['required', 'string', 'max:20'],
            'text' => ['required', 'string', 'max:4096'],
            'type' => ['nullable', 'in:direct,campaign'],
            'idempotency_key' => ['nullable', 'string', 'max:191'],
            'template' => ['nullable', 'array'],
            'template.name' => ['required_with:template', 'string', 'max:191'],
            'template.language' => ['nullable', 'string', 'max:10'],
            'template.parameters' => ['nullable', 'array', 'max:20'],
            'template.parameters.*' => ['nullable', 'string', 'max:1000'],
            'contact_ref' => ['nullable', 'string', 'max:100'],
            'contact_name' => ['nullable', 'string', 'max:200'],
            'metadata' => ['nullable', 'array'],
            'record_in_conversation' => ['nullable', 'boolean'],
            'agent' => ['nullable', 'array'],
            'agent.ref' => ['nullable', 'string', 'max:100'],
            'agent.name' => ['required_with:agent', 'string', 'max:150'],
        ];
    }
}
