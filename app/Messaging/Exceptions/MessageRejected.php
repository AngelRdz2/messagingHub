<?php

namespace App\Messaging\Exceptions;

use RuntimeException;

/** El mensaje no se puede enviar por una regla de WhatsApp o del contacto. $reason es un código estable para la API. */
class MessageRejected extends RuntimeException
{
    public function __construct(public readonly string $reason, string $message)
    {
        parent::__construct($message);
    }
}
