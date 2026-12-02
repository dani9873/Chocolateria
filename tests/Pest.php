<?php

/*
|--------------------------------------------------------------------------
| Test Case
|--------------------------------------------------------------------------
|
| The closure you provide to your test functions is always bound to a specific PHPUnit test
| case class. By default, that class is "PHPUnit\Framework\TestCase". Of course, you may
| need to change it using the "pest()" function to bind a different classes or traits.
|
*/

pest()->extend(Tests\TestCase::class)
    ->use(Illuminate\Foundation\Testing\RefreshDatabase::class)
    ->in('Feature');

/*
|--------------------------------------------------------------------------
| Expectations
|--------------------------------------------------------------------------
|
| When you're writing tests, you often need to check that values meet certain conditions. The
| "expect()" function gives you access to a set of "expectations" methods that you can use
| to assert different things. Of course, you may extend the Expectation API at any time.
|
*/

expect()->extend('toBeOne', function () {
    return $this->toBe(1);
});

/*
|--------------------------------------------------------------------------
| Functions
|--------------------------------------------------------------------------
|
| While Pest is very powerful out-of-the-box, you may have some testing code specific to your
| project that you don't want to repeat in every file. Here you can also expose helpers as
| global functions to help you to reduce the number of lines of code in your test files.
|
*/

function something()
{
    // ..
}

/*
|--------------------------------------------------------------------------
| Ayudas para las pruebas del negocio
|--------------------------------------------------------------------------
*/

use App\Models\Cliente;
use App\Models\EstadoVenta;
use App\Models\MateriaPrima;
use App\Models\Producto;
use App\Models\User;
use App\Models\Venta;

function iniciarSesion(): User
{
    $usuario = User::factory()->create();
    test()->actingAs($usuario);

    return $usuario;
}

function estadoVenta(string $nombre = 'Pendiente'): EstadoVenta
{
    return EstadoVenta::firstOrCreate(['nombre' => $nombre]);
}

function nuevoCliente(array $datos = []): Cliente
{
    static $n = 0;
    $n++;

    return Cliente::create($datos + ['nombre' => "Cliente {$n}", 'telefono' => '5555-' . str_pad((string) $n, 4, '0', STR_PAD_LEFT)]);
}

function nuevaMateria(array $datos = []): MateriaPrima
{
    static $n = 0;
    $n++;

    return MateriaPrima::create($datos + [
        'nombre' => "Materia {$n}", 'cantidadDisponible' => 100, 'unidadMedida' => 'kg', 'costoUnitario' => 10, 'stock_minimo' => 0,
    ]);
}

/** Producto con receta opcional: $receta = [[MateriaPrima, cantidad_por_unidad], ...]. */
function nuevoProducto(array $datos = [], array $receta = []): Producto
{
    static $n = 0;
    $n++;

    $producto = Producto::create($datos + [
        'nombre' => "Producto {$n}", 'categoria' => 'Barras', 'precio' => 50, 'cantidadDisponible' => 100, 'stock_minimo' => 0,
    ]);
    foreach ($receta as [$materia, $cantidad]) {
        $producto->materiasPrimas()->attach($materia->id, ['cantidad_por_unidad' => $cantidad]);
    }

    return $producto->load('materiasPrimas');
}

/** Cuerpo de una venta válida para POST /ventas; $lineas = [[Producto, cantidad, precio?, descuento?], ...]. */
function datosVenta(Cliente $cliente, array $lineas, array $extra = []): array
{
    return $extra + [
        'tipo' => 'venta',
        'fecha' => now()->toDateString(),
        'cliente_id' => $cliente->id,
        'estado' => estadoVenta('Pendiente')->id,
        'productos' => array_map(fn ($l) => array_filter([
            'id' => $l[0]->id, 'cantidad' => $l[1], 'precio_unitario' => $l[2] ?? null, 'descuento_porcentaje' => $l[3] ?? null,
        ], fn ($v) => $v !== null), $lineas),
        'tipo_entrega' => 'tienda',
        'forma_pago' => 'contado',
        'metodo_pago' => 'efectivo',
    ];
}

/**
 * Crea una venta directamente en la base (sin pasar por el controlador) para probar reportes y KPIs.
 * $lineas = [[Producto, cantidad, precio], ...]; el total es la suma de las líneas.
 */
function ventaDirecta(Cliente $cliente, array $lineas, array $datos = [], string $estado = 'Completada', float $pagado = 0): Venta
{
    $total = collect($lineas)->sum(fn ($l) => $l[1] * $l[2]);

    // unguarded: permite fijar created_at para probar reportes por hora.
    $venta = Venta::unguarded(fn () => Venta::create($datos + [
        'tipo' => 'venta', 'fecha' => now()->toDateString(), 'cliente_id' => $cliente->id,
        'usuario_id' => User::query()->value('id') ?? User::factory()->create()->id,
        'subtotal' => $total, 'total' => $total,
    ]));
    foreach ($lineas as [$producto, $cantidad, $precio]) {
        $venta->productos()->attach($producto->id, ['cantidad' => $cantidad, 'precio_unitario' => $precio, 'descuento_porcentaje' => 0]);
    }
    if ($venta->tipo !== 'cotizacion') {
        $venta->estados()->attach(estadoVenta($estado)->id);
    }
    if ($pagado > 0) {
        $venta->pagos()->create(['monto' => $pagado, 'fecha' => $venta->fecha, 'metodo' => 'efectivo']);
    }

    return $venta->fresh();
}
