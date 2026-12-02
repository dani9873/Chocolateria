<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Cliente extends Model
{
    use HasFactory;
    protected $table = 'clientes';

    protected $fillable = [
        'nombre',
        'email',
        'telefono',
        'tipo_cliente',
        'fecha_nacimiento',
        'preferencias',
        'notas',
        'descuento_habitual',
        'dias_credito',
    ];

    public const TIPOS = ['consumidor_final', 'empresa', 'restaurante_hotel', 'revendedor'];

    protected $casts = [
        'fecha_nacimiento' => 'date:Y-m-d',
        'descuento_habitual' => 'float',
        'dias_credito' => 'integer',
    ];

    public function ventas()
    {
        return $this->hasMany(Venta::class, 'cliente_id');
    }
}
