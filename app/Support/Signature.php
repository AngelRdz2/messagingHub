<?php

namespace App\Support;

/**
 * Firma de las peticiones del hub hacia los sistemas (webhooks y herramientas del bot).
 *
 * Encabezados: X-Hub-Timestamp (segundos Unix) y X-Hub-Signature = "sha256=" + HMAC-SHA256("{timestamp}.{cuerpo}", secreto).
 * El sistema que recibe debe recalcular la firma con su secreto, compararla con hash_equals y rechazar
 * timestamps con más de 5 minutos de diferencia.
 */
final class Signature
{
    public static function sign(string $body, string $secret, int $timestamp): string
    {
        return 'sha256='.hash_hmac('sha256', $timestamp.'.'.$body, $secret);
    }

    public static function verify(string $body, string $secret, int $timestamp, string $signature, int $toleranceSeconds = 300): bool
    {
        return abs(time() - $timestamp) <= $toleranceSeconds
            && hash_equals(self::sign($body, $secret, $timestamp), $signature);
    }

    /** @return array<string, string> encabezados para enviar $body firmado */
    public static function headers(string $body, string $secret): array
    {
        $timestamp = time();

        return [
            'X-Hub-Timestamp' => (string) $timestamp,
            'X-Hub-Signature' => self::sign($body, $secret, $timestamp),
        ];
    }
}
