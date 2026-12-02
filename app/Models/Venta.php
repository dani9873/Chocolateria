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

    public const TIPOS = ['venta', 'encargo', 'cotizacion'];
    public const TIPOS_ENTREGA = ['tienda', 'domicilio', 'recoger'];

    protected $fillable = [
        'tipo', 'fecha', 'hora', 'total', 'subtotal', 'cliente_id', 'usuario_id',
        'descuento_tipo', 'descuento_valor', 'descuento_monto', 'cupon_id', 'descuento_cupon',
        'tipo_entrega', 'costo_envio', 'direccion_entrega', 'fecha_entrega',
        'forma_pago', 'fecha_vencimiento', 'valida_hasta', 'notas',
    ];

    protected $casts = [
        'fecha' => 'date:Y-m-d',
        'fecha_entrega' => 'date:Y-m-d',
        'fecha_vencimiento' => 'date:Y-m-d',
        'valida_hasta' => 'date:Y-m-d',
        'total' => 'float',
        'subtotal' => 'float',
        'descuento_valor' => 'float',
        'descuento_monto' => 'float',
        'descuento_cupon' => 'float',
        'costo_envio' => 'float',
    ];

    protected $appends = ['pagado', 'saldo'];

    /**
     * Ventas que sí cuentan: excluye cotizaciones, canceladas y reembolsadas.
     */
    public function scopeValidas($query)
    {
        return $query->where('ventas.tipo', '!=', 'cotizacion')
            ->whereDoesntHave('estados', function ($q) {
                $q->whereIn('nombre', self::ESTADOS_ANULADOS);
            });
    }

    /** Total abonado por venta, una sola vez (para unir en consultas grandes en lugar de una subconsulta por fila). */
    public static function subconsultaPagos()
    {
        return \Illuminate\Support\Facades\DB::table('pagos')->selectRaw('venta_id, SUM(monto) AS s')->groupBy('venta_id');
    }

    /** Ids de ventas canceladas o reembolsadas. */
    public static function subconsultaAnuladas()
    {
        return \Illuminate\Support\Facades\DB::table('estado_venta_venta AS ev')
            ->join('estados_ventas AS e', 'e.id', '=', 'ev.estado_venta_id')
            ->whereIn('e.nombre', self::ESTADOS_ANULADOS)
            ->selectRaw('DISTINCT ev.idventa');
    }

    public static function estadoEsAnulado($estadoId): bool
    {
        return EstadoVenta::whereKey($estadoId)->whereIn('nombre', self::ESTADOS_ANULADOS)->exists();
    }

    public function estaAnulada(): bool
    {
        return $this->estados()->whereIn('nombre', self::ESTADOS_ANULADOS)->exists();
    }

    public function esCotizacion(): bool
    {
        return $this->tipo === 'cotizacion';
    }

    /** ¿Esta venta tiene los productos descontados del inventario? */
    public function descuentaStock(): bool
    {
        return ! $this->esCotizacion() && ! $this->estaAnulada();
    }

    public function getPagadoAttribute(): float
    {
        $suma = $this->relationLoaded('pagos') ? $this->pagos->sum('monto') : $this->pagos()->sum('monto');
        return round((float) $suma, 2);
    }

    public function getSaldoAttribute(): float
    {
        return max(0, round($this->total - $this->pagado, 2));
    }

    public function productos()
    {
        return $this->belongsToMany(Producto::class, 'venta_producto', 'idventa', 'idProducto')
            ->withPivot('cantidad', 'precio_unitario', 'descuento_porcentaje', 'costo_materia', 'costo_adicional')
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

    public function cupon()
    {
        return $this->belongsTo(Cupon::class, 'cupon_id');
    }

    public function pagos()
    {
        return $this->hasMany(Pago::class, 'venta_id')->orderBy('fecha')->orderBy('id');
    }

    public function estados()
    {
        return $this->belongsToMany(EstadoVenta::class, 'estado_venta_venta', 'idventa', 'estado_venta_id')
            ->withTimestamps();
    }
}
