<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Venta extends Model
{
    use HasFactory;
    protected $table = 'ventas';

    /**
     * Estados que anulan la venta: no descuentan inventario ni cuentan como ingreso.
     */
    public const ESTADOS_ANULADOS = ['Cancelada', 'Reembolsada'];

    protected $fillable = [
        'fecha',
        'total',
        'cliente_id',
        'usuario_id',
    ];

    protected $casts = [
        'fecha' => 'date:Y-m-d',
        'total' => 'float',
    ];

    /**
     * Ventas que sí cuentan (excluye canceladas y reembolsadas).
     */
    public function scopeValidas($query)
    {
        return $query->whereDoesntHave('estados', function ($q) {
            $q->whereIn('nombre', self::ESTADOS_ANULADOS);
        });
    }

    public static function estadoEsAnulado($estadoId): bool
    {
        return EstadoVenta::whereKey($estadoId)->whereIn('nombre', self::ESTADOS_ANULADOS)->exists();
    }

    public function estaAnulada(): bool
    {
        return $this->estados()->whereIn('nombre', self::ESTADOS_ANULADOS)->exists();
    }

    public function productos()
    {
        return $this->belongsToMany(Producto::class, 'venta_producto', 'idventa', 'idProducto')
            ->withPivot('cantidad')
            ->withTimestamps();
    }

    public function cliente()
    {
        return $this->belongsTo(Cliente::class, 'cliente_id');
    }

    public function usuario()
    {
        return $this->belongsTo(User::class, 'usuario_id');
    }

    public function estados()
    {
        return $this->belongsToMany(EstadoVenta::class, 'estado_venta_venta', 'idventa', 'estado_venta_id')
            ->withTimestamps();
    }
}
