<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Producto extends Model
{
    use HasFactory;
    protected $table = 'productos';

    protected $fillable = [
        'nombre',
        'sku',
        'codigo_barras',
        'imagen',
        'costo_adicional',
        'vida_util_dias',
        'categoria',
        'precio',
        'stock_minimo',
        'cantidadDisponible',
    ];

    protected $casts = [
        'precio' => 'float',
        'costo_adicional' => 'float',
        'vida_util_dias' => 'integer',
        'cantidadDisponible' => 'integer',
        'stock_minimo' => 'integer',
    ];

    protected $appends = ['imagen_url'];

    public function getImagenUrlAttribute(): ?string
    {
        return $this->imagen ? asset('storage/' . $this->imagen) : null;
    }

    public function producciones()
    {
        return $this->hasMany(Produccion::class, 'producto_id');
    }

    /** Costo de materia prima de una unidad según su receta (requiere materiasPrimas cargadas). */
    public function costoReceta(): float
    {
        return round($this->materiasPrimas->sum(fn ($mp) => $mp->pivot->cantidad_por_unidad * $mp->costoUnitario), 2);
    }

    public function materiasPrimas()
    {
        return $this->belongsToMany(MateriaPrima::class, 'producto_materia_prima', 'idProducto', 'idmateriaPrima')
                    ->withPivot('cantidad_por_unidad')
                    ->withTimestamps();
    }

    public function ventas()
    {
        return $this->belongsToMany(Venta::class, 'venta_producto', 'idProducto', 'idventa')
                    ->withPivot('cantidad', 'precio_unitario', 'descuento_porcentaje', 'costo_materia', 'costo_adicional')
                    ->withTimestamps();
    }
}
