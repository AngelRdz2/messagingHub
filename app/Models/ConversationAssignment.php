<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Historial de atención: agent_requested | taken | returned_to_bot | closed | reopened */
#[Fillable(['conversation_id', 'action', 'agent_ref', 'agent_name', 'notes'])]
class ConversationAssignment extends Model
{
    public const UPDATED_AT = null;

    public function conversation(): BelongsTo
    {
        return $this->belongsTo(Conversation::class);
    }
}
