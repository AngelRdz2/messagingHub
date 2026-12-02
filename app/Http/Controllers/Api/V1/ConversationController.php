<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\ConversationStatus;
use App\Messaging\ConversationService;
use App\Models\Conversation;
use App\Models\ConversationEntry;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use RuntimeException;

/**
 * Conversaciones de la empresa autenticada, para que su sistema muestre la bandeja y responda como asesor.
 */
class ConversationController extends ApiController
{
    public function __construct(private ConversationService $conversations) {}

    public function index(Request $request): JsonResponse
    {
        $tenant = $this->tenant($request);
        $filters = $request->validate([
            'channel' => ['nullable', 'string', 'max:40'],
            'phone' => ['nullable', 'string', 'max:20'],
            'contact_ref' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::enum(ConversationStatus::class)],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $page = Conversation::query()
            ->whereIn('channel_id', $tenant->channels()->select('id'))
            ->with('channel')
            ->when($filters['channel'] ?? null, fn ($q, $key) => $q->whereHas('channel', fn ($c) => $c->where('key', $key)))
            ->when($filters['phone'] ?? null, fn ($q, $phone) => $q->where('phone', preg_replace('/\D/', '', $phone)))
            ->when($filters['contact_ref'] ?? null, fn ($q, $ref) => $q->where('contact_ref', $ref))
            ->when($filters['status'] ?? null, fn ($q, $status) => $q->where('status', $status))
            ->latest('last_message_at')
            ->paginate($filters['per_page'] ?? 50);

        return response()->json([
            'data' => $page->getCollection()->map(fn (Conversation $c) => $this->conversations->payload($c))->values(),
            'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'total' => $page->total()],
        ]);
    }

    public function show(Request $request, Conversation $conversation): JsonResponse
    {
        $conversation = $this->ownConversation($this->tenant($request), $conversation);
        $entries = $conversation->entries()->with('message:id,status,error_message')->latest('id')->limit(200)->get()->reverse()->values();

        return response()->json(['data' => $this->conversations->payload($conversation) + [
            'entries' => $entries->map(fn (ConversationEntry $e) => [
                'id' => $e->id,
                'type' => $e->type,
                'sender_type' => $e->sender_type->value,
                'agent_name' => $e->agent_name,
                'body' => $e->body,
                'message_id' => $e->message_id,
                'message_status' => $e->message?->status->value,
                'created_at' => $e->created_at?->toIso8601String(),
            ]),
        ]]);
    }

    /** Respuesta de un asesor: {"body": "...", "agent": {"ref": "12", "name": "Carlos"}} */
    public function reply(Request $request, Conversation $conversation): JsonResponse
    {
        $conversation = $this->ownConversation($this->tenant($request), $conversation);
        $agent = $this->agent($request);
        $body = (string) $request->validate(['body' => ['required', 'string', 'max:4096']])['body'];

        try {
            $message = $this->conversations->agentReply($conversation, $agent, $body);
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage(), 'code' => 'outside_service_window'], 422);
        }

        return response()->json(['data' => $message->fresh('channel')->toPayload()], 201);
    }

    /** Nota interna (no se envía al contacto). */
    public function note(Request $request, Conversation $conversation): JsonResponse
    {
        $conversation = $this->ownConversation($this->tenant($request), $conversation);
        $agent = $this->agent($request);
        $this->conversations->addNote($conversation, $agent, (string) $request->validate(['body' => ['required', 'string', 'max:4096']])['body']);

        return response()->json(['data' => $this->conversations->payload($conversation)], 201);
    }

    public function take(Request $request, Conversation $conversation): JsonResponse
    {
        $conversation = $this->ownConversation($this->tenant($request), $conversation);
        $this->conversations->take($conversation, $this->agent($request));

        return response()->json(['data' => $this->conversations->payload($conversation->fresh())]);
    }

    /** Pasa la conversación a un asesor (como si el contacto lo pidiera). */
    public function handoff(Request $request, Conversation $conversation): JsonResponse
    {
        $conversation = $this->ownConversation($this->tenant($request), $conversation);
        $reason = $request->validate(['reason' => ['nullable', 'string', 'max:300']])['reason'] ?? 'Transferida a un asesor';
        $this->conversations->requestAgent($conversation, $reason);

        return response()->json(['data' => $this->conversations->payload($conversation->fresh())]);
    }

    public function returnToBot(Request $request, Conversation $conversation): JsonResponse
    {
        $conversation = $this->ownConversation($this->tenant($request), $conversation);
        $agent = $this->agent($request);
        $notify = $request->boolean('notify_customer', true);
        $this->conversations->returnToBot($conversation, $agent, $notify);

        return response()->json(['data' => $this->conversations->payload($conversation->fresh())]);
    }

    public function close(Request $request, Conversation $conversation): JsonResponse
    {
        $conversation = $this->ownConversation($this->tenant($request), $conversation);
        $this->conversations->close($conversation, $this->agent($request));

        return response()->json(['data' => $this->conversations->payload($conversation->fresh())]);
    }
}
