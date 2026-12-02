<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Gasto extends Model
{
    public const CATEGORIAS = ['Alquiler', 'Servicios (luz, agua, internet)', 'Sueldos', 'Transporte y combustible', 'Marketing', 'Mantenimiento', 'Impuestos', 'Otros'];

    protected $fillable = ['fecha', 'categoria', 'descripcion', 'monto', 'proveedor_id', 'usuario_id'];

    protected $casts = ['fecha' => 'date:Y-m-d', 'monto' => 'float'];

    public function proveedor()
    {
        return $this->belongsTo(Proveedor::class, 'proveedor_id');
    }

    public function usuario()
    {
        return $this->belongsTo(User::class, 'usuario_id');
    }
}
