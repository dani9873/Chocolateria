<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Cupon extends Model
{
    protected $table = 'cupones';

    protected $fillable = [
        'codigo', 'descripcion', 'tipo', 'valor', 'monto_minimo',
        'usos_maximos', 'vigente_desde', 'vigente_hasta', 'activo',
    ];

    protected $casts = [
        'valor' => 'float',
        'monto_minimo' => 'float',
        'usos_maximos' => 'integer',
        'vigente_desde' => 'date:Y-m-d',
        'vigente_hasta' => 'date:Y-m-d',
        'activo' => 'boolean',
    ];

    public function ventas()
    {
        return $this->hasMany(Venta::class, 'cupon_id');
    }

    /** Ventas que realmente usaron el cupón (sin cotizaciones, canceladas ni reembolsadas). */
    public function usos(?int $exceptoVentaId = null): int
    {
        return $this->ventas()->validas()
            ->when($exceptoVentaId, fn ($q) => $q->where('ventas.id', '!=', $exceptoVentaId))
            ->count();
    }

    /** Devuelve el motivo por el que no se puede usar, o null si es válido. */
    public function motivoInvalido(float $base, ?int $exceptoVentaId = null): ?string
    {
        $hoy = now()->toDateString();

        if (! $this->activo) return 'El cupón está desactivado.';
        if ($this->vigente_desde && $hoy < $this->vigente_desde->toDateString()) return 'El cupón todavía no está vigente.';
        if ($this->vigente_hasta && $hoy > $this->vigente_hasta->toDateString()) return 'El cupón ya venció.';
        if ($base < $this->monto_minimo) return 'El cupón requiere una compra mínima de Q' . number_format($this->monto_minimo, 2) . '.';
        if ($this->usos_maximos !== null && $this->usos($exceptoVentaId) >= $this->usos_maximos) return 'El cupón ya alcanzó su límite de usos.';

        return null;
    }

    public function descuentoSobre(float $base): float
    {
        $descuento = $this->tipo === 'porcentaje' ? $base * $this->valor / 100 : $this->valor;
        return round(min($descuento, $base), 2);
    }
}
