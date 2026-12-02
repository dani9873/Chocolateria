<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Pago extends Model
{
    public const METODOS = ['efectivo', 'tarjeta', 'transferencia', 'cheque'];

    protected $fillable = ['venta_id', 'monto', 'fecha', 'metodo', 'referencia', 'es_reembolso', 'usuario_id'];

    protected $casts = [
        'monto' => 'float',
        'es_reembolso' => 'boolean',
        'fecha' => 'date:Y-m-d',
    ];

    public function venta()
    {
        return $this->belongsTo(Venta::class);
    }

    public function usuario()
    {
        return $this->belongsTo(User::class, 'usuario_id');
    }
}
