<?php

// Pruebas de las correcciones de la auditoría funcional (integridad de datos, límites, reglas de negocio e indicadores).

use App\Models\Compra;
use App\Models\Conteo;
use App\Models\Cupon;
use App\Models\MateriaPrima;
use App\Models\OrdenCompra;
use App\Models\Pago;
use App\Models\Producto;
use App\Models\Produccion;
use App\Models\Proveedor;
use App\Models\User;
use App\Models\Venta;
use Illuminate\Support\Carbon;

beforeEach(function () {
    Carbon::setTestNow('2026-12-02 15:00:00');
    iniciarSesion();
});

afterEach(fn () => Carbon::setTestNow());

function ordenRecibida(?MateriaPrima $materia = null): OrdenCompra
{
    $materia ??= nuevaMateria(['cantidadDisponible' => 5]);
    $proveedor = Proveedor::create(['nombre' => 'Prov ' . random_int(1, 99999)]);
    test()->post('/ordenes-compra', ['proveedor_id' => $proveedor->id, 'fecha' => '2026-12-01',
        'items' => [['materia_prima_id' => $materia->id, 'cantidad' => 10, 'costo_unitario' => 7]]])->assertSessionHasNoErrors();
    $orden = OrdenCompra::latest('id')->firstOrFail();
    test()->post("/ordenes-compra/{$orden->id}/recibir", ['fecha_recepcion' => '2026-12-02'])->assertSessionHasNoErrors();

    return $orden->fresh();
}

// ---------------------------------------------------------------- 5, 8, 9: borrados protegidos

it('no elimina una materia prima usada en una orden de compra ni en una receta (error claro, no 500)', function () {
    $enOrden = nuevaMateria();
    $enReceta = nuevaMateria();
    $libre = nuevaMateria();
    $proveedor = Proveedor::create(['nombre' => 'P']);
    $orden = OrdenCompra::create(['numero' => 'OC-0001', 'proveedor_id' => $proveedor->id, 'fecha' => '2026-12-01', 'total' => 1]);
    $orden->items()->create(['materia_prima_id' => $enOrden->id, 'cantidad' => 1, 'costo_unitario' => 1]);
    $producto = nuevoProducto([], [[$enReceta, 0.5]]);

    $this->delete("/materiasPrimas/{$enOrden->id}")->assertSessionHas('error');
    $this->delete("/materiasPrimas/{$enReceta->id}")->assertSessionHas('error');
    $this->delete("/materiasPrimas/{$libre->id}")->assertSessionHas('success');

    expect(MateriaPrima::whereKey([$enOrden->id, $enReceta->id])->count())->toBe(2)
        ->and($producto->fresh()->materiasPrimas)->toHaveCount(1); // la receta sigue completa
});

it('no elimina un producto con producción registrada (se perdería el historial de lotes)', function () {
    $producto = nuevoProducto();
    Produccion::create(['producto_id' => $producto->id, 'cantidad' => 5, 'fecha' => '2026-12-01', 'lote' => 'L1']);

    $this->delete("/productos/{$producto->id}")->assertSessionHas('error');

    expect(Producto::count())->toBe(1)->and(Produccion::count())->toBe(1);
});

// ---------------------------------------------------------------- 6, 7: límites numéricos

it('rechaza cantidades, precios y totales enormes en ventas y cotizaciones en lugar de fallar con error 500', function (array $extra) {
    $producto = nuevoProducto(['cantidadDisponible' => 100000]);

    $this->post('/ventas', datosVenta(nuevoCliente(), [[$producto, 1]], $extra))->assertSessionHasErrors();

    expect(Venta::count())->toBe(0);
})->with([
    'cantidad enorme' => [['productos' => [['id' => 1, 'cantidad' => 99999999999]]]],
    'precio enorme' => [['productos' => [['id' => 1, 'cantidad' => 1, 'precio_unitario' => 99999999999]]]],
    'total que no cabe' => [['tipo' => 'cotizacion', 'estado' => null, 'productos' => [['id' => 1, 'cantidad' => 100000, 'precio_unitario' => 9999999]]]],
    'envío enorme' => [['tipo_entrega' => 'domicilio', 'direccion_entrega' => 'x', 'costo_envio' => 99999999999]],
    'descuento enorme' => [['descuento_tipo' => 'monto', 'descuento_valor' => 99999999999]],
    'abono enorme' => [['forma_pago' => 'credito', 'abono_inicial' => 99999999999]],
]);

it('rechaza valores enormes en compras, productos, materias primas, órdenes, cupones y pagos', function () {
    $materia = nuevaMateria();
    $producto = nuevoProducto();
    $proveedor = Proveedor::create(['nombre' => 'P']);
    $compra = ['tipoTransaccion' => 'compra', 'monto' => 1, 'descripcion' => 'x', 'fecha' => '2026-12-02', 'categoria' => 'x', 'usuario_id' => auth()->id(), 'materia_prima_id' => $materia->id, 'cantidad' => 1];

    $this->post('/compras', array_merge($compra, ['monto' => 99999999999]))->assertSessionHasErrors('monto');
    $this->post('/compras', array_merge($compra, ['cantidad' => 99999999999]))->assertSessionHasErrors('cantidad');
    $this->post('/productos', ['nombre' => 'x', 'categoria' => 'x', 'precio' => 99999999999, 'stock_minimo' => 0, 'cantidadDisponible' => 0])->assertSessionHasErrors('precio');
    $this->post('/productos', ['nombre' => 'x', 'categoria' => 'x', 'precio' => 1, 'stock_minimo' => 0, 'cantidadDisponible' => 99999999999])->assertSessionHasErrors('cantidadDisponible');
    $this->post('/materiasPrimas', ['nombre' => 'x', 'cantidadDisponible' => 99999999999, 'unidadMedida' => 'kg', 'costoUnitario' => 1, 'stock_minimo' => 0])->assertSessionHasErrors('cantidadDisponible');
    $this->post('/materias-primas/update-inventory', ['materia_prima_id' => $materia->id, 'cantidad' => 99999999999, 'tipo' => 'incremento'])->assertSessionHasErrors('cantidad');
    $this->post('/ordenes-compra', ['proveedor_id' => $proveedor->id, 'fecha' => '2026-12-02', 'items' => [['materia_prima_id' => $materia->id, 'cantidad' => 9999999, 'costo_unitario' => 9999999]]])->assertSessionHasErrors('items');
    $this->post('/cupones', ['codigo' => 'ENORME', 'tipo' => 'monto', 'valor' => 99999999999])->assertSessionHasErrors('valor');
    $this->post('/cupones', ['codigo' => 'USOS', 'tipo' => 'monto', 'valor' => 5, 'usos_maximos' => 99999999999])->assertSessionHasErrors('usos_maximos');

    expect(Compra::count())->toBe(0)->and(OrdenCompra::count())->toBe(0)->and(Cupon::count())->toBe(0);
});

// ---------------------------------------------------------------- 10, 11: pagos

it('no se puede convertir en cotización una venta con abonos', function () {
    $producto = nuevoProducto();
    $cliente = nuevoCliente();
    $this->post('/ventas', datosVenta($cliente, [[$producto, 1]], ['forma_pago' => 'credito', 'abono_inicial' => 20]));
    $venta = Venta::firstOrFail();

    $this->put("/ventas/{$venta->id}", datosVenta($cliente, [[$producto, 1]], ['tipo' => 'cotizacion', 'estado' => null]))->assertSessionHasErrors('tipo');

    expect($venta->fresh()->tipo)->toBe('venta')->and($venta->pagos()->count())->toBe(1);
});

it('reembolsar una venta pagada registra la devolución del dinero y reactivarla la deshace', function () {
    $producto = nuevoProducto(['precio' => 100]);
    $this->post('/ventas', datosVenta(nuevoCliente(), [[$producto, 1]]));
    $venta = Venta::firstOrFail();
    expect($venta->pagado)->toEqual(100.0);

    $this->putJson("/ventas/{$venta->id}/estado", ['estado' => estadoVenta('Reembolsada')->id])->assertOk();
    $venta = $venta->fresh();
    $reembolso = $venta->pagos->firstWhere('es_reembolso', true);
    expect($reembolso->monto)->toEqual(-100.0)->and($venta->pagado)->toEqual(0.0)->and($venta->pagos)->toHaveCount(2);

    // El reembolso no se borra a mano.
    $this->delete("/ventas/{$venta->id}/pagos/{$reembolso->id}")->assertSessionHas('error');
    expect(Pago::count())->toBe(2);

    // Al reactivar la venta, el reembolso desaparece y vuelve el pago original.
    $this->putJson("/ventas/{$venta->id}/estado", ['estado' => estadoVenta('Completada')->id])->assertOk();
    expect($venta->fresh()->pagado)->toEqual(100.0)->and(Pago::where('es_reembolso', true)->count())->toBe(0);
});

it('cancelar una venta no genera reembolso y reembolsar una venta sin pagos tampoco', function () {
    $producto = nuevoProducto(['precio' => 100]);
    $cliente = nuevoCliente();
    $this->post('/ventas', datosVenta($cliente, [[$producto, 1]]));
    $this->post('/ventas', datosVenta($cliente, [[$producto, 1]], ['metodo_pago' => null]));
    [$pagada, $sinPagar] = Venta::orderBy('id')->get()->all();

    $this->putJson("/ventas/{$pagada->id}/estado", ['estado' => estadoVenta('Cancelada')->id]);
    $this->putJson("/ventas/{$sinPagar->id}/estado", ['estado' => estadoVenta('Reembolsada')->id]);

    expect(Pago::where('es_reembolso', true)->count())->toBe(0)->and($pagada->fresh()->pagado)->toEqual(100.0);
});

// ---------------------------------------------------------------- 12, 13: compras de órdenes

it('la compra de una orden recibida no se elimina por separado', function () {
    $orden = ordenRecibida();
    $compra = Compra::where('orden_compra_id', $orden->id)->firstOrFail();

    $this->delete("/compras/{$compra->id}")->assertSessionHas('error');

    expect(Compra::count())->toBe(1)->and($orden->fresh()->estado)->toBe('recibida');
});

it('la compra de una orden no cambia de cantidad, monto ni materia, pero sí de descripción', function () {
    $orden = ordenRecibida();
    $compra = Compra::where('orden_compra_id', $orden->id)->firstOrFail();
    $base = ['tipoTransaccion' => 'compra', 'monto' => $compra->monto, 'descripcion' => $compra->descripcion, 'fecha' => '2026-12-02', 'categoria' => $compra->categoria,
        'usuario_id' => auth()->id(), 'materia_prima_id' => $compra->materia_prima_id, 'cantidad' => $compra->cantidad];

    $this->put("/compras/{$compra->id}", array_merge($base, ['cantidad' => 99]))->assertSessionHasErrors('cantidad');
    $this->put("/compras/{$compra->id}", array_merge($base, ['monto' => 1]))->assertSessionHasErrors('cantidad');
    $this->put("/compras/{$compra->id}", array_merge($base, ['descripcion' => 'Factura 123 recibida']))->assertSessionHasNoErrors();

    expect($compra->fresh()->descripcion)->toBe('Factura 123 recibida')->and($compra->fresh()->cantidad)->toEqual(10.0);
});

// ---------------------------------------------------------------- 14: conteos

it('el ajuste de un conteo registra lo realmente aplicado, no la diferencia completa', function () {
    $materia = nuevaMateria(['cantidadDisponible' => 5, 'costoUnitario' => 10]);
    $this->post('/conteos', ['tipo' => 'materia_prima', 'fecha' => '2026-12-02']);
    $conteo = Conteo::with('items')->firstOrFail();
    $item = $conteo->items->firstWhere('item_id', $materia->id);

    $materia->update(['cantidadDisponible' => 1]);   // se consumieron 4 durante el conteo
    $this->put("/conteos/{$conteo->id}", ['items' => [['id' => $item->id, 'cantidad_contada' => 0]]]); // contó 0: diferencia −5
    $this->post("/conteos/{$conteo->id}/aplicar");

    $ajuste = Compra::where('tipoTransaccion', 'ajuste')->firstOrFail();
    expect($materia->fresh()->cantidadDisponible)->toEqual(0.0)
        ->and($ajuste->cantidad)->toEqual(-1.0)   // lo que realmente se descontó
        ->and($ajuste->monto)->toEqual(10.0);
});

// ---------------------------------------------------------------- 15: existencias

it('las existencias solo se fijan al crear; al editar se ignoran y el cambio debe hacerse con ajuste o conteo', function () {
    $producto = nuevoProducto(['cantidadDisponible' => 10]);
    $materia = nuevaMateria(['cantidadDisponible' => 10]);

    $this->post("/productos/{$producto->id}", ['_method' => 'put', 'nombre' => 'Renombrado', 'categoria' => 'x', 'precio' => 5, 'stock_minimo' => 1, 'cantidadDisponible' => 999]);
    $this->put("/materiasPrimas/{$materia->id}", ['nombre' => 'Renombrada', 'cantidadDisponible' => 999, 'unidadMedida' => 'kg', 'costoUnitario' => 1, 'stock_minimo' => 0]);

    expect($producto->fresh()->nombre)->toBe('Renombrado')->and($producto->fresh()->cantidadDisponible)->toBe(10)
        ->and($materia->fresh()->nombre)->toBe('Renombrada')->and($materia->fresh()->cantidadDisponible)->toEqual(10.0);

    $this->post('/materiasPrimas', ['nombre' => 'Nueva', 'cantidadDisponible' => 7, 'unidadMedida' => 'kg', 'costoUnitario' => 1, 'stock_minimo' => 0]);
    expect(MateriaPrima::where('nombre', 'Nueva')->value('cantidadDisponible'))->toEqual(7.0);
});

// ---------------------------------------------------------------- 16, 17: conversión de cotizaciones

it('al convertir una cotización se vuelve a validar el cupón', function () {
    $producto = nuevoProducto(['precio' => 100]);
    $cliente = nuevoCliente();
    $cupon = Cupon::create(['codigo' => 'UNICO', 'tipo' => 'monto', 'valor' => 5, 'usos_maximos' => 1]);
    $this->post('/ventas', datosVenta($cliente, [[$producto, 1]], ['tipo' => 'cotizacion', 'estado' => null, 'cupon' => 'UNICO']))->assertSessionHasNoErrors();
    $this->post('/ventas', datosVenta($cliente, [[$producto, 1]], ['cupon' => 'UNICO']))->assertSessionHasNoErrors();   // otra venta consume el único uso
    $cotizacion = Venta::where('tipo', 'cotizacion')->firstOrFail();

    $this->post("/ventas/{$cotizacion->id}/convertir", ['tipo' => 'venta'])->assertSessionHasErrors('cupon');

    expect($cotizacion->fresh()->tipo)->toBe('cotizacion')->and($cupon->usos())->toBe(1);
});

it('una cotización vencida solo se convierte si se confirma de forma explícita', function () {
    $producto = nuevoProducto(['cantidadDisponible' => 10]);
    $this->post('/ventas', datosVenta(nuevoCliente(), [[$producto, 1]], ['tipo' => 'cotizacion', 'estado' => null, 'valida_hasta' => '2026-12-10']));
    $cotizacion = Venta::firstOrFail();
    $cotizacion->update(['valida_hasta' => '2026-11-20']); // ya venció

    $this->post("/ventas/{$cotizacion->id}/convertir", ['tipo' => 'venta'])->assertSessionHasErrors('valida_hasta');
    expect($cotizacion->fresh()->tipo)->toBe('cotizacion')->and($producto->fresh()->cantidadDisponible)->toBe(10);

    $this->post("/ventas/{$cotizacion->id}/convertir", ['tipo' => 'venta', 'forzar' => true])->assertSessionHasNoErrors();
    expect($cotizacion->fresh()->tipo)->toBe('venta')->and($producto->fresh()->cantidadDisponible)->toBe(9);
});

// ---------------------------------------------------------------- 18: órdenes pagadas

it('una orden pagada no se cancela ni se edita', function () {
    $materia = nuevaMateria();
    $proveedor = Proveedor::create(['nombre' => 'P']);
    $datos = ['proveedor_id' => $proveedor->id, 'fecha' => '2026-12-02', 'items' => [['materia_prima_id' => $materia->id, 'cantidad' => 1, 'costo_unitario' => 10]]];
    $this->post('/ordenes-compra', $datos);
    $orden = OrdenCompra::firstOrFail();
    $this->post("/ordenes-compra/{$orden->id}/pagar", ['pagada_at' => '2026-12-02', 'metodo_pago' => 'efectivo']);

    $this->post("/ordenes-compra/{$orden->id}/cancelar")->assertSessionHas('error');
    $datos['items'][0]['cantidad'] = 50;
    $this->put("/ordenes-compra/{$orden->id}", $datos)->assertSessionHas('error');

    expect($orden->fresh()->estado)->toBe('pedida')->and($orden->fresh()->total)->toEqual(10.0);
});

// ---------------------------------------------------------------- 19: fechas

it('rechaza fechas futuras en hechos ya ocurridos y fechas absurdas', function () {
    $producto = nuevoProducto();
    $materia = nuevaMateria(['costoUnitario' => 1]);
    $cliente = nuevoCliente();

    $this->post('/ventas', datosVenta($cliente, [[$producto, 1]], ['fecha' => '2030-01-01']))->assertSessionHasErrors('fecha');
    $this->post('/ventas', datosVenta($cliente, [[$producto, 1]], ['fecha' => '1999-12-31']))->assertSessionHasErrors('fecha');
    $this->post('/gastos', ['fecha' => '9999-12-31', 'categoria' => 'x', 'descripcion' => 'x', 'monto' => 1])->assertSessionHasErrors('fecha');
    $this->post('/gastos', ['fecha' => '2026-12-03', 'categoria' => 'x', 'descripcion' => 'x', 'monto' => 1])->assertSessionHasErrors('fecha'); // mañana
    $this->post('/gastos', ['fecha' => '2026-12-02', 'categoria' => 'x', 'descripcion' => 'x', 'monto' => 1])->assertSessionHasNoErrors();      // hoy
    $this->post('/produccion', ['producto_id' => $producto->id, 'cantidad' => 1, 'fecha' => '2030-01-01'])->assertSessionHasErrors('fecha');
    $this->post('/compras', ['tipoTransaccion' => 'compra', 'monto' => 1, 'descripcion' => 'x', 'fecha' => '2026-12-02', 'categoria' => 'x', 'usuario_id' => auth()->id(),
        'materia_prima_id' => $materia->id, 'cantidad' => 1, 'fecha_vencimiento' => '2099-01-01'])->assertSessionHasErrors('fecha_vencimiento');
    $this->post('/ventas', datosVenta($cliente, [[$producto, 1]], ['tipo' => 'encargo', 'fecha_entrega' => '2040-01-01']))->assertSessionHasErrors('fecha_entrega');

    expect(Venta::count())->toBe(0);
});

// ---------------------------------------------------------------- 20, 21, 22, 23: indicadores

it('los pedidos por entregar no cuentan los encargos ya completados', function () {
    $cliente = nuevoCliente();
    $producto = nuevoProducto();
    ventaDirecta($cliente, [[$producto, 1, 10]], ['tipo' => 'encargo', 'fecha_entrega' => '2026-12-20'], 'Completada');
    ventaDirecta($cliente, [[$producto, 1, 10]], ['tipo' => 'encargo', 'fecha_entrega' => '2026-12-20'], 'Procesando');

    $this->get('/ventas')->assertInertia(fn ($p) => $p->where('resumen.encargos', 1));
});

it('el costo de lo vendido es el de cuando se vendió: un alza posterior de insumos no cambia el margen', function () {
    $cacao = nuevaMateria(['costoUnitario' => 60]);
    $barra = nuevoProducto(['precio' => 100, 'costo_adicional' => 3, 'cantidadDisponible' => 50], [[$cacao, 0.5]]);   // costo 30 + 3

    $this->post('/ventas', datosVenta(nuevoCliente(), [[$barra, 10]]))->assertSessionHasNoErrors();
    $linea = Venta::firstOrFail()->productos->first()->pivot;
    expect((float) $linea->costo_materia)->toBe(30.0)->and((float) $linea->costo_adicional)->toBe(3.0);

    $cacao->update(['costoUnitario' => 200]);   // el cacao sube mucho
    $finanzas = $this->getJson('/api/kpi-data?periodo=mensual')->json('finanzas');
    $reporte = $this->getJson('/api/reportes?periodo=mensual')->json('porProducto.0');

    expect($finanzas['costoMateriaPrima'])->toEqual(300)     // 10 × 30, no 10 × 100
        ->and($finanzas['costoAdicional'])->toEqual(30)
        ->and($reporte['costo'])->toEqual(330);

    // Una venta nueva ya usa el costo actual.
    $this->post('/ventas', datosVenta(nuevoCliente(), [[$barra, 1]]));
    expect($this->getJson('/api/kpi-data?periodo=mensual')->json('finanzas.costoMateriaPrima'))->toEqual(400); // 300 + 1 × 100
});

it('al convertir una cotización el costo se actualiza al de ese día', function () {
    $cacao = nuevaMateria(['costoUnitario' => 60]);
    $barra = nuevoProducto(['precio' => 100, 'cantidadDisponible' => 50], [[$cacao, 1]]);
    $this->post('/ventas', datosVenta(nuevoCliente(), [[$barra, 1]], ['tipo' => 'cotizacion', 'estado' => null]));
    $cacao->update(['costoUnitario' => 80]);

    $this->post('/ventas/' . Venta::firstOrFail()->id . '/convertir', ['tipo' => 'venta']);

    expect((float) Venta::firstOrFail()->productos->first()->pivot->costo_materia)->toBe(80.0);
});

it('la hora del reporte es la hora real de la venta, no la hora en que se anotó', function () {
    $producto = nuevoProducto();
    $cliente = nuevoCliente();

    // Son las 15:00 (hora del sistema) pero la venta ocurrió a las 09:30 de ayer.
    $this->post('/ventas', datosVenta($cliente, [[$producto, 1]], ['fecha' => '2026-12-01', 'hora' => '09:30']))->assertSessionHasNoErrors();
    // Sin hora indicada se usa la hora actual.
    $this->post('/ventas', datosVenta($cliente, [[$producto, 1]]))->assertSessionHasNoErrors();

    $horas = collect($this->getJson('/api/reportes?periodo=anual')->json('porHora'))->keyBy('nombre');
    expect(Venta::orderBy('id')->first()->hora)->toStartWith('09:30')
        ->and(Venta::orderBy('id')->get()->last()->hora)->toStartWith('15:00')
        ->and($horas['09:00']['ventas'])->toEqual(1)
        ->and($horas['15:00']['ventas'])->toEqual(1);

    $this->post('/ventas', datosVenta($cliente, [[$producto, 1]], ['hora' => '25:99']))->assertSessionHasErrors('hora');
});

// ---------------------------------------------------------------- 25: recuperación de contraseña

it('el comando restablece la contraseña de un usuario sin necesitar correo', function () {
    $usuario = User::factory()->create(['email' => 'recuperar@example.com']);

    $this->artisan('usuarios:restablecer-contrasena', ['email' => 'recuperar@example.com'])
        ->expectsQuestion('Nueva contraseña', 'NuevaClave.2026')
        ->expectsQuestion('Repite la contraseña', 'NuevaClave.2026')
        ->expectsOutputToContain('actualizada')
        ->assertSuccessful();

    expect(Hash::check('NuevaClave.2026', $usuario->fresh()->password))->toBeTrue();

    $this->artisan('usuarios:restablecer-contrasena', ['email' => 'noexiste@example.com'])->assertFailed();
});
