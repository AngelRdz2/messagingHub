<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Contacto de una empresa: vincula un número con el id del contacto en el sistema de la empresa (contact_ref)
 * y guarda la baja de mensajes masivos.
 */
#[Fillable(['tenant_id', 'phone', 'contact_ref', 'name', 'opted_out_at'])]
class Contact extends Model
{
    protected function casts(): array
    {
        return ['opted_out_at' => 'datetime'];
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }
}
