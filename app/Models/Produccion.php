<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Produccion extends Model
{
    protected $table = 'producciones';

    protected $fillable = ['producto_id', 'cantidad', 'fecha', 'lote', 'fecha_vencimiento', 'costo_materia', 'consumo', 'notas', 'usuario_id'];

    protected $casts = [
        'fecha' => 'date:Y-m-d',
        'fecha_vencimiento' => 'date:Y-m-d',
        'cantidad' => 'integer',
        'costo_materia' => 'float',
        'consumo' => 'array',
    ];

    public function producto()
    {
        return $this->belongsTo(Producto::class, 'producto_id');
    }

    public function usuario()
    {
        return $this->belongsTo(User::class, 'usuario_id');
    }
}
