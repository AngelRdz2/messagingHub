<?php

namespace App\Http\Controllers\Api\V1;

use App\Messaging\OutboundMessageService;
use App\Models\Contact;
use App\Support\Phone;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * GET /v1/contacts/{phone}  vínculo y baja de un número
 * PUT /v1/contacts/{phone}  {"contact_ref": "151", "name": "Miguel", "opted_out": false}
 */
class ContactController extends ApiController
{
    public function __construct(private OutboundMessageService $outbound) {}

    public function show(Request $request, string $phone): JsonResponse
    {
        $contact = Contact::where('tenant_id', $this->tenant($request)->id)->where('phone', $this->phone($phone))->first()
            ?? $this->fail(404, 'not_found', 'Contacto no encontrado.');

        return response()->json(['data' => $this->payload($contact)]);
    }

    public function update(Request $request, string $phone): JsonResponse
    {
        $tenant = $this->tenant($request);
        $phone = $this->phone($phone);
        $data = $request->validate([
            'contact_ref' => ['nullable', 'string', 'max:100'],
            'name' => ['nullable', 'string', 'max:200'],
            'opted_out' => ['nullable', 'boolean'],
        ]);

        $contact = Contact::firstOrNew(['tenant_id' => $tenant->id, 'phone' => $phone]);
        $contact->fill(array_filter([
            'name' => $data['name'] ?? null,
        ], fn ($v) => $v !== null));
        if (array_key_exists('opted_out', $data) && $data['opted_out'] !== null) {
            $contact->opted_out_at = $data['opted_out'] ? ($contact->opted_out_at ?? now()) : null;
        }
        $contact->save();

        if (! empty($data['contact_ref'])) {
            $channel = $tenant->channels()->first();
            $contact = $channel
                ? $this->outbound->linkContact($channel, $phone, $data['contact_ref'], $data['name'] ?? null)
                : tap($contact)->update(['contact_ref' => $data['contact_ref']]);
        }

        return response()->json(['data' => $this->payload($contact->fresh())]);
    }

    private function phone(string $phone): string
    {
        return Phone::normalize($phone) ?? $this->fail(422, 'invalid_phone', 'El número de teléfono no es válido.');
    }

    private function payload(Contact $contact): array
    {
        return [
            'phone' => $contact->phone,
            'contact_ref' => $contact->contact_ref,
            'name' => $contact->name,
            'opted_out' => $contact->opted_out_at !== null,
            'opted_out_at' => $contact->opted_out_at?->toIso8601String(),
        ];
    }
}
