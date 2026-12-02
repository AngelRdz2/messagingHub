<?php

namespace App\Bot\Contracts;

use App\Bot\Data\VerificationResult;
use App\Models\Conversation;

/**
 * Verificación de identidad de un rol, en dos pasos: identificador (DUI, placa…) y, si aplica, segundo factor.
 * El motor lleva el estado, los intentos fallidos y el bloqueo; el verificador solo decide si los datos son correctos.
 */
interface IdentityVerifier
{
    /** Mensaje que pide el identificador. */
    public function prompt(Conversation $conversation): string;

    /** El contacto envió su identificador. */
    public function begin(Conversation $conversation, string $input): VerificationResult;

    /** El contacto envió el segundo factor para el candidato encontrado en begin(). */
    public function confirm(Conversation $conversation, string $candidateRef, string $input): VerificationResult;
}
