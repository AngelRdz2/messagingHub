<?php

namespace App\Bot\Contracts;

use App\Bot\Data\BotAnswer;
use App\Models\Conversation;

/**
 * Comportamiento de un rol del bot: qué consultas requieren identidad verificada, cómo se verifica y qué responde.
 * El motor (ChatbotEngine) es el mismo para todos los roles.
 */
interface BotRole
{
    /** @return list<string> intenciones que solo se responden después de verificar la identidad */
    public function protectedIntents(): array;

    public function identity(): IdentityVerifier;

    /**
     * Responde una intención protegida para el contacto ya verificado. $contactRef lo pone el motor (nunca el contacto).
     * $justVerified es true en la primera respuesta después de verificar.
     */
    public function answer(Conversation $conversation, ?string $intent, string $contactRef, bool $justVerified = false): BotAnswer;

    /** Respuesta cuando el contacto elige una opción numerada de la respuesta anterior; null si ya no existe. */
    public function answerOption(Conversation $conversation, string $contactRef, int|string $optionId): ?string;
}
