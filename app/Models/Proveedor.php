<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Proveedor extends Model
{
    protected $table = 'proveedores';

    protected $fillable = ['nombre', 'contacto', 'telefono', 'email', 'nit', 'direccion', 'dias_credito', 'condiciones', 'notas', 'activo'];

    protected $casts = ['activo' => 'boolean', 'dias_credito' => 'integer'];

    public function compras()
    {
        return $this->hasMany(Compra::class, 'proveedor_id');
    }

    public function ordenes()
    {
        return $this->hasMany(OrdenCompra::class, 'proveedor_id');
    }
}
