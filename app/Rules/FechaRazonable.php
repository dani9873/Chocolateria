<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Carbon;

/**
 * Fecha dentro de un rango razonable: no antes del año 2000 y no más allá del límite indicado.
 * Usa el reloj de la aplicación (now()), así que respeta la zona horaria configurada.
 */
class FechaRazonable implements ValidationRule
{
    private function __construct(private readonly string $maximo)
    {
    }

    /** Fechas de hechos ya ocurridos (ventas, pagos, gastos, producción...): no pueden ser futuras. */
    public static function hastaHoy(): self
    {
        return new self('today');
    }

    /** Fechas de vencimientos o entregas: hasta dentro de, por ejemplo, '+3 years'. */
    public static function hasta(string $relativo): self
    {
        return new self($relativo);
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        try {
            $fecha = Carbon::parse($value)->startOfDay();
        } catch (\Throwable) {
            $fail('La fecha no es válida.');
            return;
        }

        if ($fecha->lt(Carbon::create(2000, 1, 1))) {
            $fail('La fecha no puede ser anterior al año 2000.');
            return;
        }

        $limite = $this->maximo === 'today' ? now()->endOfDay() : now()->modify($this->maximo)->endOfDay();
        if ($fecha->gt($limite)) {
            $fail($this->maximo === 'today' ? 'La fecha no puede ser posterior a hoy.' : 'La fecha es demasiado lejana (máximo ' . $limite->format('d/m/Y') . ').');
        }
    }
}
