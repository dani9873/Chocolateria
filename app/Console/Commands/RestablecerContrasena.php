<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Restablece la contraseña de un usuario desde la consola.
 *
 * Sirve mientras el correo no esté configurado (MAIL_MAILER=log): el enlace de «¿Olvidaste tu contraseña?»
 * solo se escribe en storage/logs y no le llega a nadie.
 */
class RestablecerContrasena extends Command
{
    protected $signature = 'usuarios:restablecer-contrasena {email : Correo electrónico del usuario}';

    protected $description = 'Cambia la contraseña de un usuario sin necesidad de correo electrónico';

    public function handle(): int
    {
        $usuario = User::where('email', $this->argument('email'))->first();

        if (! $usuario) {
            $this->error('No existe ningún usuario con ese correo.');
            return self::FAILURE;
        }

        $clave = (string) $this->secret('Nueva contraseña');
        if (strlen($clave) < 8) {
            $this->error('La contraseña debe tener al menos 8 caracteres.');
            return self::FAILURE;
        }
        if ($clave !== (string) $this->secret('Repite la contraseña')) {
            $this->error('Las contraseñas no coinciden.');
            return self::FAILURE;
        }

        $usuario->forceFill([
            'password' => Hash::make($clave),
            'remember_token' => Str::random(60), // cierra las sesiones recordadas
        ])->save();

        $this->info("Contraseña de {$usuario->name} actualizada.");

        return self::SUCCESS;
    }
}
