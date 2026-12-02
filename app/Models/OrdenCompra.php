<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class OrdenCompra extends Model
{
    protected $table = 'ordenes_compra';

    protected $fillable = [
        'numero', 'proveedor_id', 'fecha', 'fecha_esperada', 'estado', 'fecha_recepcion',
        'pagada_at', 'metodo_pago', 'total', 'notas', 'usuario_id',
    ];

    protected $casts = [
        'fecha' => 'date:Y-m-d',
        'fecha_esperada' => 'date:Y-m-d',
        'fecha_recepcion' => 'date:Y-m-d',
        'pagada_at' => 'date:Y-m-d',
        'total' => 'float',
    ];

    public function proveedor()
    {
        return $this->belongsTo(Proveedor::class, 'proveedor_id');
    }

    public function items()
    {
        return $this->hasMany(OrdenCompraItem::class, 'orden_compra_id');
    }

    public function usuario()
    {
        return $this->belongsTo(User::class, 'usuario_id');
    }

    public function compras()
    {
        return $this->hasMany(Compra::class, 'orden_compra_id');
    }

    /** Siguiente número correlativo: OC-0001. */
    public static function siguienteNumero(): string
    {
        $ultimo = (int) preg_replace('/\D/', '', (string) static::max('numero'));
        return 'OC-' . str_pad((string) ($ultimo + 1), 4, '0', STR_PAD_LEFT);
    }
}
