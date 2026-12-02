<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ConteoItem extends Model
{
    protected $fillable = ['conteo_id', 'item_id', 'item_nombre', 'unidad', 'cantidad_sistema', 'cantidad_contada', 'valor_unitario'];

    protected $casts = ['cantidad_sistema' => 'float', 'cantidad_contada' => 'float', 'valor_unitario' => 'float'];
}
