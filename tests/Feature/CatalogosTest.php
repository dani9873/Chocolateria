<?php

use App\Models\Cliente;
use App\Models\Compra;
use App\Models\Cupon;
use App\Models\Gasto;
use App\Models\Meta;
use App\Models\Producto;
use App\Models\Proveedor;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

beforeEach(fn () => iniciarSesion());

// ---------------------------------------------------------------- Clientes

it('guarda los datos comerciales del cliente', function () {
    $this->post('/clientes', [
        'nombre' => 'Hotel Casa', 'telefono' => '7820-1220', 'tipo_cliente' => 'restaurante_hotel',
        'fecha_nacimiento' => '1985-05-14', 'preferencias' => 'sin lactosa', 'notas' => 'Facturar a 30 días',
        'descuento_habitual' => 10, 'dias_credito' => 30,
    ])->assertSessionHasNoErrors();

    $cliente = Cliente::firstOrFail();
    expect($cliente->tipo_cliente)->toBe('restaurante_hotel')
        ->and($cliente->fecha_nacimiento->format('m-d'))->toBe('05-14')
        ->and($cliente->descuento_habitual)->toBe(10.0)
        ->and($cliente->dias_credito)->toBe(30);
});

it('valida el cliente: tipo, correo único, teléfono obligatorio y descuentos en rango', function () {
    nuevoCliente(['email' => 'a@example.com']);
    $base = ['nombre' => 'X', 'telefono' => '1', 'tipo_cliente' => 'empresa'];

    $this->post('/clientes', array_merge($base, ['tipo_cliente' => 'inventado']))->assertSessionHasErrors('tipo_cliente');
    $this->post('/clientes', array_merge($base, ['email' => 'a@example.com']))->assertSessionHasErrors('email');
    $this->post('/clientes', array_merge($base, ['telefono' => '']))->assertSessionHasErrors('telefono');
    $this->post('/clientes', array_merge($base, ['descuento_habitual' => 101]))->assertSessionHasErrors('descuento_habitual');
    $this->post('/clientes', array_merge($base, ['fecha_nacimiento' => '2999-01-01']))->assertSessionHasErrors('fecha_nacimiento');
    $this->post('/clientes', array_merge($base, ['dias_credito' => -1]))->assertSessionHasErrors('dias_credito');
});

it('no elimina un cliente con ventas (evita borrar su historial), pero sí uno sin ventas', function () {
    $producto = nuevoProducto();
    $conVentas = nuevoCliente();
    $sinVentas = nuevoCliente();
    ventaDirecta($conVentas, [[$producto, 1, 10]]);

    $this->delete("/clientes/{$conVentas->id}")->assertSessionHas('error');
    $this->delete("/clientes/{$sinVentas->id}")->assertSessionHas('success');

    expect(Cliente::count())->toBe(1);
});

// ---------------------------------------------------------------- Productos

it('el SKU es único y la imagen se guarda, se reemplaza y se borra con el producto', function () {
    Storage::fake('public');
    $datos = ['nombre' => 'Barra', 'categoria' => 'Barras', 'precio' => 28, 'stock_minimo' => 1, 'cantidadDisponible' => 5, 'sku' => 'CHOC-001'];

    $this->post('/productos', $datos + ['imagen' => UploadedFile::fake()->image('a.jpg')])->assertSessionHasNoErrors();
    $producto = Producto::firstOrFail();
    Storage::disk('public')->assertExists($producto->imagen);
    expect($producto->imagen_url)->toContain('/storage/productos/');

    $this->post('/productos', array_merge($datos, ['nombre' => 'Otra']))->assertSessionHasErrors('sku');

    $anterior = $producto->imagen;
    $this->post("/productos/{$producto->id}", $datos + ['_method' => 'put', 'imagen' => UploadedFile::fake()->image('b.png')])->assertSessionHasNoErrors();
    Storage::disk('public')->assertMissing($anterior);
    Storage::disk('public')->assertExists($producto->fresh()->imagen);

    $this->delete("/productos/{$producto->id}");
    Storage::disk('public')->assertMissing($producto->fresh()?->imagen ?? 'x');
    expect(Producto::count())->toBe(0);
});

it('rechaza archivos que no son imágenes o pesan más de 2 MB y permite quitar la imagen', function () {
    Storage::fake('public');
    $datos = ['nombre' => 'Barra', 'categoria' => 'Barras', 'precio' => 28, 'stock_minimo' => 1, 'cantidadDisponible' => 5];

    $this->post('/productos', $datos + ['imagen' => UploadedFile::fake()->create('doc.pdf', 10, 'application/pdf')])->assertSessionHasErrors('imagen');
    $this->post('/productos', $datos + ['imagen' => UploadedFile::fake()->image('grande.jpg')->size(3000)])->assertSessionHasErrors('imagen');
    expect(Producto::count())->toBe(0);

    $this->post('/productos', $datos + ['imagen' => UploadedFile::fake()->image('a.jpg')]);
    $producto = Producto::firstOrFail();
    $this->post("/productos/{$producto->id}", $datos + ['_method' => 'put', 'quitar_imagen' => true]);

    expect($producto->fresh()->imagen)->toBeNull();
});

it('el costo por unidad de la receta usa el costo actual de cada materia prima', function () {
    $cacao = nuevaMateria(['costoUnitario' => 60]);
    $azucar = nuevaMateria(['costoUnitario' => 8]);
    $producto = nuevoProducto([], [[$cacao, 0.07], [$azucar, 0.02]]);

    expect($producto->costoReceta())->toEqual(4.36); // 4.20 + 0.16
});

it('no elimina un producto que aparece en ventas', function () {
    $producto = nuevoProducto();
    ventaDirecta(nuevoCliente(), [[$producto, 1, 10]]);

    $this->delete("/productos/{$producto->id}")->assertSessionHas('error');

    expect(Producto::count())->toBe(1);
});

it('la receta no duplica materias primas: agregar la misma actualiza la cantidad', function () {
    $cacao = nuevaMateria();
    $producto = nuevoProducto();

    foreach ([0.05, 0.08] as $cantidad) {
        $this->post('/productos/materia-prima', ['producto_id' => $producto->id, 'materia_prima_id' => $cacao->id, 'cantidad_por_unidad' => $cantidad]);
    }

    $receta = $producto->fresh()->materiasPrimas;
    expect($receta)->toHaveCount(1)->and((float) $receta->first()->pivot->cantidad_por_unidad)->toBe(0.08);
});

// ---------------------------------------------------------------- Cupones, proveedores, gastos y metas

it('el código del cupón se guarda en mayúsculas, es único y el porcentaje no pasa de 100', function () {
    $this->post('/cupones', ['codigo' => 'cumple15', 'tipo' => 'porcentaje', 'valor' => 15, 'activo' => true])->assertSessionHasNoErrors();
    expect(Cupon::firstOrFail()->codigo)->toBe('CUMPLE15');

    $this->post('/cupones', ['codigo' => 'CUMPLE15', 'tipo' => 'monto', 'valor' => 5])->assertSessionHasErrors('codigo');
    $this->post('/cupones', ['codigo' => 'GRANDE', 'tipo' => 'porcentaje', 'valor' => 150])->assertSessionHasErrors('valor');
    $this->post('/cupones', ['codigo' => 'MAL CODIGO', 'tipo' => 'monto', 'valor' => 5])->assertSessionHasErrors('codigo');
});

it('un cupón ya usado en ventas no se elimina', function () {
    $cupon = Cupon::create(['codigo' => 'USADO', 'tipo' => 'monto', 'valor' => 5]);
    ventaDirecta(nuevoCliente(), [[nuevoProducto(), 1, 100]], ['cupon_id' => $cupon->id]);
    $libre = Cupon::create(['codigo' => 'LIBRE', 'tipo' => 'monto', 'valor' => 5]);

    $this->delete("/cupones/{$cupon->id}")->assertSessionHas('error');
    $this->delete("/cupones/{$libre->id}")->assertSessionHas('success');

    expect(Cupon::count())->toBe(1);
});

it('un proveedor con compras u órdenes no se elimina', function () {
    $usado = Proveedor::create(['nombre' => 'Usado']);
    $libre = Proveedor::create(['nombre' => 'Libre']);
    Compra::create(['tipoTransaccion' => 'compra', 'monto' => 10, 'descripcion' => 'x', 'fecha' => '2026-12-01', 'categoria' => 'Materia prima',
        'usuario_id' => auth()->id(), 'materia_prima_id' => nuevaMateria()->id, 'cantidad' => 1, 'proveedor_id' => $usado->id]);

    $this->delete("/proveedores/{$usado->id}")->assertSessionHas('error');
    $this->delete("/proveedores/{$libre->id}")->assertSessionHas('success');

    expect(Proveedor::count())->toBe(1);
});

it('un gasto exige monto mayor que cero, categoría y descripción', function () {
    $base = ['fecha' => '2026-12-01', 'categoria' => 'Alquiler', 'descripcion' => 'Local', 'monto' => 1500];

    $this->post('/gastos', $base)->assertSessionHasNoErrors();
    $this->post('/gastos', array_merge($base, ['monto' => 0]))->assertSessionHasErrors('monto');
    $this->post('/gastos', array_merge($base, ['descripcion' => '']))->assertSessionHasErrors('descripcion');

    expect(Gasto::count())->toBe(1)->and(Gasto::first()->usuario_id)->toBe(auth()->id());
});

it('las metas se guardan por mes; un monto vacío o cero elimina la meta', function () {
    $this->post('/metas', ['anio' => 2026, 'metas' => [['mes' => 1, 'monto' => 5000], ['mes' => 2, 'monto' => 6000]]]);
    expect(Meta::count())->toBe(2);

    $this->post('/metas', ['anio' => 2026, 'metas' => [['mes' => 1, 'monto' => 7000], ['mes' => 2, 'monto' => '']]]);

    expect(Meta::count())->toBe(1)->and(Meta::first()->monto)->toBe(7000.0);
    $this->post('/metas', ['anio' => 2026, 'metas' => [['mes' => 13, 'monto' => 1]]])->assertSessionHasErrors('metas.0.mes');
});
