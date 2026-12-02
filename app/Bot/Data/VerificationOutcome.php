<?php

namespace App\Bot\Data;

enum VerificationOutcome: string
{
    /** El dato no tiene el formato esperado: se vuelve a pedir sin contar un intento fallido. */
    case Invalid = 'invalid';

    /** Se encontró un candidato y se pide un segundo factor. */
    case Challenge = 'challenge';

    case Verified = 'verified';

    /** Cuenta como intento fallido (al llegar al máximo se bloquea la consulta). */
    case Failed = 'failed';

    /** El candidato ya no existe: la sesión vuelve al inicio. */
    case Restart = 'restart';
}
