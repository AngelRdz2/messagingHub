<?php

namespace App\Bot\Data;

/**
 * Respuesta de un rol del bot. Si incluye opciones, el contacto puede escribir su número (1, 2…)
 * para pedir el detalle de esa opción en el siguiente mensaje.
 */
final readonly class BotAnswer
{
    /** @param list<int|string> $options */
    public function __construct(
        public string $text,
        public array $options = [],
    ) {}
}
