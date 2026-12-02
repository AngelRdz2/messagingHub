<?php

namespace App\Bot\Data;

final readonly class VerificationResult
{
    private function __construct(
        public VerificationOutcome $outcome,
        public ?string $message = null,
        public ?string $contactRef = null,
        public ?string $methodLabel = null,
        public bool $keepState = false,
    ) {}

    public static function invalid(string $message): self
    {
        return new self(VerificationOutcome::Invalid, $message);
    }

    /** @param string $candidateRef contacto encontrado con el identificador, pendiente del segundo factor */
    public static function challenge(string $candidateRef, string $message): self
    {
        return new self(VerificationOutcome::Challenge, $message, $candidateRef);
    }

    /** @param string $methodLabel cómo se verificó, para el historial de la conversación (p. ej. "número registrado") */
    public static function verified(string $contactRef, string $methodLabel): self
    {
        return new self(VerificationOutcome::Verified, contactRef: $contactRef, methodLabel: $methodLabel);
    }

    /**
     * @param  string|null  $message  null = mensaje genérico del motor. No debe revelar si el identificador existe.
     * @param  bool  $keepState  true = se queda esperando el mismo dato; false = vuelve a pedir el identificador
     */
    public static function failed(?string $message = null, bool $keepState = false): self
    {
        return new self(VerificationOutcome::Failed, $message, keepState: $keepState);
    }

    public static function restart(): self
    {
        return new self(VerificationOutcome::Restart);
    }

    /**
     * Respuesta de la herramienta de verificación de un sistema:
     * {"outcome": "invalid|challenge|verified|failed|restart", "message": "...", "contact_ref": "...", "method_label": "...", "keep_state": false}
     * Devuelve null si la respuesta no es válida.
     *
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): ?self
    {
        $outcome = VerificationOutcome::tryFrom((string) ($data['outcome'] ?? ''));
        $message = isset($data['message']) && is_scalar($data['message']) && trim((string) $data['message']) !== '' ? (string) $data['message'] : null;
        $ref = isset($data['contact_ref']) && is_scalar($data['contact_ref']) && (string) $data['contact_ref'] !== '' ? (string) $data['contact_ref'] : null;

        return match ($outcome) {
            VerificationOutcome::Invalid => $message !== null ? self::invalid($message) : null,
            VerificationOutcome::Challenge => $ref !== null && $message !== null ? self::challenge($ref, $message) : null,
            VerificationOutcome::Verified => $ref !== null ? self::verified($ref, (string) ($data['method_label'] ?? 'verificación del sistema')) : null,
            VerificationOutcome::Failed => self::failed($message, (bool) ($data['keep_state'] ?? false)),
            VerificationOutcome::Restart => self::restart(),
            null => null,
        };
    }
}
