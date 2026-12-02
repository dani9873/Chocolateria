<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class OrdenCompraItem extends Model
{
    protected $table = 'orden_compra_items';

    protected $fillable = ['orden_compra_id', 'materia_prima_id', 'cantidad', 'costo_unitario', 'fecha_vencimiento'];

    protected $casts = ['cantidad' => 'float', 'costo_unitario' => 'float', 'fecha_vencimiento' => 'date:Y-m-d'];

    public function materiaPrima()
    {
        return $this->belongsTo(MateriaPrima::class, 'materia_prima_id');
    }
}
