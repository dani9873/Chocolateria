<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Conteo extends Model
{
    protected $fillable = ['tipo', 'fecha', 'estado', 'notas', 'usuario_id', 'aplicado_at'];

    protected $casts = ['fecha' => 'date:Y-m-d', 'aplicado_at' => 'datetime'];

    public function items()
    {
        return $this->hasMany(ConteoItem::class);
    }

    public function usuario()
    {
        return $this->belongsTo(User::class, 'usuario_id');
    }
}
