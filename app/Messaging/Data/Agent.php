<?php

namespace App\Messaging\Data;

/**
 * Asesor humano que atiende desde el sistema de la empresa. El hub no tiene usuarios propios:
 * guarda la referencia y el nombre que envía el sistema.
 */
final readonly class Agent
{
    public function __construct(
        public ?string $ref,
        public string $name,
    ) {}

    /** @param array{ref?: string|int|null, name?: string|null}|null $data */
    public static function fromArray(?array $data): ?self
    {
        $name = trim((string) ($data['name'] ?? ''));

        return $name === '' ? null : new self(isset($data['ref']) ? (string) $data['ref'] : null, $name);
    }
}
