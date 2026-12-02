<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

/**
 * Crea (o cambia la contraseña de) un administrador del panel del hub.
 *   php artisan hub:admin admin@ejemplo.com             (pide la contraseña en pantalla)
 *   php artisan hub:admin admin@ejemplo.com --generate  (genera una y la muestra una sola vez)
 */
class CreateAdmin extends Command
{
    protected $signature = 'hub:admin {email} {--name=Administrador} {--generate : Genera una contraseña aleatoria}';

    protected $description = 'Crea un administrador del panel del hub o cambia su contraseña';

    public function handle(): int
    {
        $email = (string) $this->argument('email');
        if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $this->error('Correo inválido.');

            return self::FAILURE;
        }

        $password = $this->option('generate') ? Str::password(16, symbols: false) : (string) $this->secret('Contraseña (mínimo 10 caracteres)');
        if (mb_strlen($password) < 10) {
            $this->error('La contraseña debe tener al menos 10 caracteres.');

            return self::FAILURE;
        }

        $user = User::updateOrCreate(['email' => $email], ['name' => (string) $this->option('name'), 'password' => $password]);
        $user->forceFill(['email_verified_at' => now()])->save();

        $this->info("Administrador listo: {$user->email}");
        if ($this->option('generate')) {
            $this->line("Contraseña: {$password}");
        }

        return self::SUCCESS;
    }
}
