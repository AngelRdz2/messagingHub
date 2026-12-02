<?php

namespace App\Messaging;

use App\Models\Tenant;

/**
 * Variables de los textos del sistema y del bot: {{empresa}}, {{telefono_empresa}}, {{correo_empresa}}, {{horario}},
 * {{fecha_actual}}. Los datos de cada contacto (saldo, nombre…) no viven en el hub: los arma el sistema de la empresa.
 */
class TextRenderer
{
    public function render(string $text, Tenant $tenant): string
    {
        $values = [
            'empresa' => (string) $tenant->setting('company.name'),
            'telefono_empresa' => (string) $tenant->setting('company.phone'),
            'correo_empresa' => (string) $tenant->setting('company.email'),
            'horario' => BusinessHours::describe($tenant),
            'fecha_actual' => now((string) $tenant->setting('hours.timezone', config('app.timezone')))->format('d/m/Y'),
        ];

        return (string) preg_replace_callback('/\{\{\s*([a-z0-9_]+)\s*\}\}/i', function ($m) use ($values) {
            $key = strtolower($m[1]);

            return array_key_exists($key, $values) ? $values[$key] : $m[0];
        }, $text);
    }
}
