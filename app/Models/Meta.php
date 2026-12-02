<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Meta extends Model
{
    protected $fillable = ['anio', 'mes', 'monto'];

    protected $casts = ['anio' => 'integer', 'mes' => 'integer', 'monto' => 'float'];
}
