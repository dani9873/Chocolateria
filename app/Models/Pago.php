<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Pago extends Model
{
    public const METODOS = ['efectivo', 'tarjeta', 'transferencia', 'cheque'];

    protected $fillable = ['venta_id', 'monto', 'fecha', 'metodo', 'referencia', 'usuario_id'];

    protected $casts = [
        'monto' => 'float',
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
