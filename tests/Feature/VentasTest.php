<?php

use App\Models\Cupon;
use App\Models\Pago;
use App\Models\Venta;
use Illuminate\Support\Carbon;

beforeEach(function () {
    Carbon::setTestNow('2026-12-02 10:00:00');
    iniciarSesion();
});

afterEach(fn () => Carbon::setTestNow());

it('calcula descuentos de línea, descuento general, cupón y envío, y guarda cada importe', function () {
    $cliente = nuevoCliente(['dias_credito' => 30]);
    $barra = nuevoProducto(['precio' => 28]);
    $caja = nuevoProducto(['precio' => 210]);
    Cupon::create(['codigo' => 'NAVIDAD25', 'tipo' => 'monto', 'valor' => 25, 'monto_minimo' => 150]);

    $this->post('/ventas', datosVenta($cliente, [[$barra, 10, 28, 10], [$caja, 1, 210]], [
        'descuento_tipo' => 'porcentaje', 'descuento_valor' => 10, 'cupon' => 'navidad25',
        'tipo_entrega' => 'domicilio', 'costo_envio' => 20, 'direccion_entrega' => 'Zona 10',
        'forma_pago' => 'credito', 'abono_inicial' => 100, 'metodo_pago' => 'transferencia',
    ]))->assertRedirect()->assertSessionHasNoErrors();

    $venta = Venta::firstOrFail();
    expect($venta->subtotal)->toBe(462.0)
        ->and($venta->descuento_monto)->toBe(46.2)
        ->and($venta->descuento_cupon)->toBe(25.0)
        ->and($venta->costo_envio)->toBe(20.0)
        ->and($venta->total)->toBe(410.8)
        ->and($venta->pagado)->toBe(100.0)
        ->and($venta->saldo)->toBe(310.8)
        ->and($venta->fecha_vencimiento->toDateString())->toBe('2027-01-01'); // 30 días de crédito del cliente
});

it('guarda el precio de cada línea: un cambio de precio posterior no altera el historial', function () {
    $producto = nuevoProducto(['precio' => 40]);

    $this->post('/ventas', datosVenta(nuevoCliente(), [[$producto, 2]]))->assertSessionHasNoErrors();
    $producto->update(['precio' => 99]);

    $venta = Venta::with('productos')->firstOrFail();
    expect($venta->productos->first()->pivot->precio_unitario)->toBe('40.00')
        ->and($venta->total)->toBe(80.0);
});

it('permite vender a un precio distinto del de lista y lo conserva', function () {
    $producto = nuevoProducto(['precio' => 40]);

    $this->post('/ventas', datosVenta(nuevoCliente(), [[$producto, 2, 35]]))->assertSessionHasNoErrors();

    expect(Venta::firstOrFail()->total)->toBe(70.0);
});

it('une las líneas repetidas del mismo producto', function () {
    $producto = nuevoProducto(['precio' => 10, 'cantidadDisponible' => 20]);

    $this->post('/ventas', datosVenta(nuevoCliente(), [[$producto, 2], [$producto, 3]]))->assertSessionHasNoErrors();

    $venta = Venta::with('productos')->firstOrFail();
    expect($venta->productos)->toHaveCount(1)
        ->and($venta->productos->first()->pivot->cantidad)->toBe(5)
        ->and($producto->fresh()->cantidadDisponible)->toBe(15);
});

it('descuenta el inventario al vender y lo devuelve al cancelar, reactivar o eliminar', function () {
    $producto = nuevoProducto(['cantidadDisponible' => 10]);
    $this->post('/ventas', datosVenta(nuevoCliente(), [[$producto, 4]]));
    $venta = Venta::firstOrFail();
    expect($producto->fresh()->cantidadDisponible)->toBe(6);

    $this->putJson("/ventas/{$venta->id}/estado", ['estado' => estadoVenta('Cancelada')->id])->assertOk();
    expect($producto->fresh()->cantidadDisponible)->toBe(10);

    $this->putJson("/ventas/{$venta->id}/estado", ['estado' => estadoVenta('Completada')->id])->assertOk();
    expect($producto->fresh()->cantidadDisponible)->toBe(6);

    $this->delete("/ventas/{$venta->id}")->assertRedirect();
    expect($producto->fresh()->cantidadDisponible)->toBe(10)->and(Venta::count())->toBe(0);
});

it('una venta creada como cancelada no descuenta inventario', function () {
    $producto = nuevoProducto(['cantidadDisponible' => 10]);

    $this->post('/ventas', datosVenta(nuevoCliente(), [[$producto, 4]], ['estado' => estadoVenta('Cancelada')->id]));

    expect($producto->fresh()->cantidadDisponible)->toBe(10);
});

it('rechaza una venta sin stock suficiente y no deja nada a medias', function () {
    $producto = nuevoProducto(['cantidadDisponible' => 3]);

    $this->post('/ventas', datosVenta(nuevoCliente(), [[$producto, 5]]))->assertSessionHasErrors('productos');

    expect(Venta::count())->toBe(0)->and($producto->fresh()->cantidadDisponible)->toBe(3);
});

it('al editar una venta devuelve el stock anterior y descuenta el nuevo', function () {
    $a = nuevoProducto(['cantidadDisponible' => 10, 'precio' => 10]);
    $b = nuevoProducto(['cantidadDisponible' => 10, 'precio' => 20]);
    $cliente = nuevoCliente();
    $this->post('/ventas', datosVenta($cliente, [[$a, 4]]));
    $venta = Venta::firstOrFail();

    $this->put("/ventas/{$venta->id}", datosVenta($cliente, [[$b, 2]]))->assertSessionHasNoErrors();

    expect($a->fresh()->cantidadDisponible)->toBe(10)
        ->and($b->fresh()->cantidadDisponible)->toBe(8)
        ->and($venta->fresh()->total)->toBe(40.0);
});

it('valida los cupones: inexistente, desactivado, vencido, sin compra mínima y agotado', function (array $cupon, string $codigo, int $compra) {
    Cupon::create($cupon + ['tipo' => 'porcentaje', 'valor' => 10]);
    $producto = nuevoProducto(['precio' => $compra]);

    $this->post('/ventas', datosVenta(nuevoCliente(), [[$producto, 1]], ['cupon' => $codigo]))->assertSessionHasErrors('cupon');

    expect(Venta::count())->toBe(0);
})->with([
    'no existe' => [['codigo' => 'OTRO'], 'NOEXISTE', 100],
    'desactivado' => [['codigo' => 'OFF', 'activo' => false], 'OFF', 100],
    'vencido' => [['codigo' => 'VIEJO', 'vigente_hasta' => '2026-01-01'], 'VIEJO', 100],
    'aún no vigente' => [['codigo' => 'FUTURO', 'vigente_desde' => '2027-01-01'], 'FUTURO', 100],
    'compra mínima' => [['codigo' => 'MIN', 'monto_minimo' => 500], 'MIN', 100],
]);

it('un cupón con límite de usos se agota, pero las ventas canceladas no cuentan como uso', function () {
    Cupon::create(['codigo' => 'UNO', 'tipo' => 'monto', 'valor' => 5, 'usos_maximos' => 1]);
    $producto = nuevoProducto(['precio' => 100]);
    $cliente = nuevoCliente();

    $this->post('/ventas', datosVenta($cliente, [[$producto, 1]], ['cupon' => 'UNO']))->assertSessionHasNoErrors();
    $this->post('/ventas', datosVenta($cliente, [[$producto, 1]], ['cupon' => 'UNO']))->assertSessionHasErrors('cupon');

    $this->putJson('/ventas/' . Venta::firstOrFail()->id . '/estado', ['estado' => estadoVenta('Cancelada')->id]);
    $this->post('/ventas', datosVenta($cliente, [[$producto, 1]], ['cupon' => 'UNO']))->assertSessionHasNoErrors();
});

it('una cotización no descuenta inventario, no cuenta como venta válida y no tiene estado', function () {
    $producto = nuevoProducto(['cantidadDisponible' => 10]);

    $this->post('/ventas', datosVenta(nuevoCliente(), [[$producto, 2]], ['tipo' => 'cotizacion', 'estado' => null]))
        ->assertSessionHasNoErrors();

    $cotizacion = Venta::firstOrFail();
    expect($cotizacion->tipo)->toBe('cotizacion')
        ->and($cotizacion->estados)->toHaveCount(0)
        ->and($cotizacion->valida_hasta->toDateString())->toBe('2026-12-17')
        ->and($producto->fresh()->cantidadDisponible)->toBe(10)
        ->and(Venta::validas()->count())->toBe(0);

    $this->putJson("/ventas/{$cotizacion->id}/estado", ['estado' => estadoVenta()->id])->assertStatus(422);
});

it('convertir una cotización descuenta el inventario y la deja pendiente; un pedido solo se convierte una vez', function () {
    $producto = nuevoProducto(['cantidadDisponible' => 10]);
    $this->post('/ventas', datosVenta(nuevoCliente(), [[$producto, 2]], ['tipo' => 'cotizacion', 'estado' => null]));
    $venta = Venta::firstOrFail();

    $this->post("/ventas/{$venta->id}/convertir", ['tipo' => 'encargo'])->assertSessionHasNoErrors();

    expect($venta->fresh()->tipo)->toBe('encargo')
        ->and($venta->fresh()->estados->first()->nombre)->toBe('Pendiente')
        ->and($producto->fresh()->cantidadDisponible)->toBe(8);

    $this->post("/ventas/{$venta->id}/convertir", ['tipo' => 'venta'])->assertSessionHas('error');
    expect($producto->fresh()->cantidadDisponible)->toBe(8);
});

it('convertir una cotización falla si ya no hay stock', function () {
    $producto = nuevoProducto(['cantidadDisponible' => 10]);
    $this->post('/ventas', datosVenta(nuevoCliente(), [[$producto, 8]], ['tipo' => 'cotizacion', 'estado' => null]));
    $producto->update(['cantidadDisponible' => 3]);

    $this->post('/ventas/' . Venta::firstOrFail()->id . '/convertir', ['tipo' => 'venta'])->assertSessionHasErrors('productos');

    expect(Venta::firstOrFail()->tipo)->toBe('cotizacion');
});

it('un pedido por encargo exige fecha de entrega y la entrega a domicilio exige dirección', function () {
    $producto = nuevoProducto();
    $cliente = nuevoCliente();

    $this->post('/ventas', datosVenta($cliente, [[$producto, 1]], ['tipo' => 'encargo']))->assertSessionHasErrors('fecha_entrega');
    $this->post('/ventas', datosVenta($cliente, [[$producto, 1]], ['tipo_entrega' => 'domicilio']))->assertSessionHasErrors('direccion_entrega');
    $this->post('/ventas', datosVenta($cliente, [[$producto, 1]], ['tipo' => 'encargo', 'fecha_entrega' => '2026-12-20']))->assertSessionHasNoErrors();
});

it('contado con método de pago registra el pago completo; sin método queda por cobrar', function () {
    $producto = nuevoProducto(['precio' => 100]);
    $cliente = nuevoCliente();

    $this->post('/ventas', datosVenta($cliente, [[$producto, 1]], ['metodo_pago' => 'tarjeta']));
    $this->post('/ventas', datosVenta($cliente, [[$producto, 1]], ['metodo_pago' => null]));

    [$pagada, $sinPagar] = Venta::orderBy('id')->get()->all();
    expect($pagada->saldo)->toBe(0.0)->and($pagada->pagos->first()->metodo)->toBe('tarjeta')
        ->and($sinPagar->saldo)->toBe(100.0);
});

it('registra abonos, rechaza los que superan el saldo y permite eliminarlos', function () {
    $producto = nuevoProducto(['precio' => 100]);
    $this->post('/ventas', datosVenta(nuevoCliente(), [[$producto, 1]], ['forma_pago' => 'credito', 'abono_inicial' => 30]));
    $venta = Venta::firstOrFail();
    expect($venta->saldo)->toBe(70.0);

    $this->post("/ventas/{$venta->id}/pagos", ['monto' => 500, 'fecha' => '2026-12-02', 'metodo' => 'efectivo'])
        ->assertSessionHasErrors('monto');
    $this->post("/ventas/{$venta->id}/pagos", ['monto' => 70, 'fecha' => '2026-12-02', 'metodo' => 'efectivo'])
        ->assertSessionHasNoErrors();
    expect($venta->fresh()->saldo)->toBe(0.0);

    $this->delete("/ventas/{$venta->id}/pagos/" . Pago::latest('id')->first()->id);
    expect($venta->fresh()->saldo)->toBe(70.0);
});

it('no se registran pagos en cotizaciones ni en ventas anuladas', function () {
    $producto = nuevoProducto();
    $cliente = nuevoCliente();
    $cotizacion = ventaDirecta($cliente, [[$producto, 1, 50]], ['tipo' => 'cotizacion']);
    $cancelada = ventaDirecta($cliente, [[$producto, 1, 50]], [], 'Cancelada');

    foreach ([$cotizacion, $cancelada] as $venta) {
        $this->post("/ventas/{$venta->id}/pagos", ['monto' => 10, 'fecha' => '2026-12-02', 'metodo' => 'efectivo'])->assertSessionHas('error');
    }
    expect(Pago::count())->toBe(0);
});

it('un crédito sin fecha usa 30 días por defecto; con fecha usa la indicada', function () {
    $producto = nuevoProducto();
    $cliente = nuevoCliente();

    $this->post('/ventas', datosVenta($cliente, [[$producto, 1]], ['forma_pago' => 'credito', 'metodo_pago' => null]));
    $this->post('/ventas', datosVenta($cliente, [[$producto, 1]], ['forma_pago' => 'credito', 'metodo_pago' => null, 'fecha_vencimiento' => '2026-12-31']));

    [$a, $b] = Venta::orderBy('id')->get()->all();
    expect($a->fecha_vencimiento->toDateString())->toBe('2027-01-01')->and($b->fecha_vencimiento->toDateString())->toBe('2026-12-31');
});

it('al editar a un total menor que lo ya abonado se rechaza', function () {
    $producto = nuevoProducto(['precio' => 100, 'cantidadDisponible' => 50]);
    $cliente = nuevoCliente();
    $this->post('/ventas', datosVenta($cliente, [[$producto, 5]], ['forma_pago' => 'credito', 'abono_inicial' => 400, 'metodo_pago' => 'efectivo']));
    $venta = Venta::firstOrFail();

    $this->put("/ventas/{$venta->id}", datosVenta($cliente, [[$producto, 1]], ['forma_pago' => 'credito', 'metodo_pago' => null]))
        ->assertSessionHasErrors('total');

    expect($venta->fresh()->total)->toBe(500.0)->and($producto->fresh()->cantidadDisponible)->toBe(45);
});

it('exige autenticación', function () {
    auth()->logout();

    $this->post('/ventas', [])->assertRedirect('/login');
});

it('comparte con la pantalla los datos del negocio y del cliente que se imprimen en el PDF de la cotización', function () {
    config(['empresa.nombre' => 'Doña Alicia', 'empresa.telefono' => '2234-5678']);
    $cliente = nuevoCliente(['nombre' => 'Café La Antigua', 'email' => 'compras@cafe.example.com', 'tipo_cliente' => 'restaurante_hotel']);
    ventaDirecta($cliente, [[nuevoProducto(['sku' => 'CHOC-001']), 2, 28]], ['tipo' => 'cotizacion', 'valida_hasta' => '2026-12-17']);

    $this->get('/ventas')->assertInertia(fn ($p) => $p
        ->where('empresa.nombre', 'Doña Alicia')
        ->where('empresa.telefono', '2234-5678')
        ->has('empresa.condiciones')
        ->where('ventas.data.0.cliente.email', 'compras@cafe.example.com')
        ->where('ventas.data.0.cliente.telefono', $cliente->telefono)
        ->where('ventas.data.0.valida_hasta', '2026-12-17')
        ->where('ventas.data.0.productos.0.pivot.precio_unitario', '28.00'));
});
