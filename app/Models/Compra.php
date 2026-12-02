<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Compra extends Model
{
    use HasFactory;
    protected $table = 'compras';

    protected $fillable = [
        'tipoTransaccion', 'monto', 'descripcion', 'fecha', 'categoria', 'usuario_id', 'materia_prima_id', 'cantidad',
        'proveedor_id', 'orden_compra_id', 'fecha_vencimiento',
    ];

    // 'date:Y-m-d' evita que la fecha viaje como "2026-12-01T00:00:00Z", que el navegador
    // mostraba como el día anterior y que el campo <input type="date"> no podía cargar al editar.
    protected $casts = [
        'fecha' => 'date:Y-m-d',
        'fecha_vencimiento' => 'date:Y-m-d',
        'monto' => 'float',
        'cantidad' => 'float',
    ];

    public function usuario()
    {
        return $this->belongsTo(User::class, 'usuario_id');
    }

    public function orden()
    {
        return $this->belongsTo(OrdenCompra::class, 'orden_compra_id');
    }

    public function proveedor()
    {
        return $this->belongsTo(Proveedor::class, 'proveedor_id');
    }

    public function materiaPrima()
    {
        return $this->belongsTo(MateriaPrima::class, 'materia_prima_id');
    }
}
