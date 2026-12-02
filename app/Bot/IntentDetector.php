<?php

namespace App\Bot;

use App\Models\ChatbotFlow;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Detección de intenciones por reglas: palabras clave de cada rol (tabla chatbot_flows), ordenadas por prioridad.
 * Las opciones numéricas del menú ("1", "2"...) solo coinciden si el mensaje es exactamente ese número.
 */
class IntentDetector
{
    /** @var array<int, Collection<int, ChatbotFlow>> por rol */
    private array $flows = [];

    public static function normalize(string $text): string
    {
        $text = Str::lower(Str::ascii($text));
        $text = preg_replace('/[^a-z0-9\s]/', ' ', $text);

        return trim(preg_replace('/\s+/', ' ', $text));
    }

    public function detect(string $text, int $botRoleId): ?ChatbotFlow
    {
        $normalized = self::normalize($text);
        if ($normalized === '') {
            return null;
        }

        $best = null;
        $bestScore = 0;

        foreach ($this->flows($botRoleId) as $flow) {
            foreach ((array) $flow->keywords as $keyword) {
                $kw = self::normalize((string) $keyword);
                if ($kw === '') {
                    continue;
                }

                $matches = ctype_digit($kw)
                    ? $normalized === $kw
                    : preg_match('/(^|\s)'.preg_quote($kw, '/').'(\s|$)/', $normalized) === 1;

                if ($matches) {
                    // Prioridad del flujo + especificidad (frases más largas pesan más).
                    $score = $flow->priority * 100 + strlen($kw);
                    if ($score > $bestScore) {
                        $best = $flow;
                        $bestScore = $score;
                    }
                }
            }
        }

        return $best;
    }

    /** @return Collection<int, ChatbotFlow> intenciones activas del rol */
    private function flows(int $botRoleId): Collection
    {
        return $this->flows[$botRoleId] ??= ChatbotFlow::query()->where('bot_role_id', $botRoleId)->active()->orderByDesc('priority')->get();
    }
}
