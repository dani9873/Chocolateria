<?php

use App\Models\Compra;
use App\Models\OrdenCompra;
use App\Models\Proveedor;
use Illuminate\Support\Carbon;

beforeEach(function () {
    Carbon::setTestNow('2026-12-16 12:00:00');
    iniciarSesion();
});

afterEach(fn () => Carbon::setTestNow());

function reporte(string $query = 'periodo=anual'): array
{
    return test()->getJson("/api/reportes?{$query}")->assertOk()->json();
}

it('responde con todas las secciones aunque no haya datos', function () {
    $r = reporte();

    foreach (['resumen', 'porProducto', 'porCategoria', 'porUsuario', 'porDiaSemana', 'porHora', 'mejoresClientes', 'clientesPorRecuperar',
        'sinRotacion', 'cuentasPorCobrar', 'cuentasPorPagar', 'gastosPorCategoria', 'metas', 'vencimientos'] as $seccion) {
        expect($r)->toHaveKey($seccion);
    }
    expect($r['resumen']['ventas'])->toEqual(0)->and($r['resumen']['margenOperativo'])->toBeNull()
        ->and($r['porDiaSemana'])->toHaveCount(7)->and($r['porHora'])->toBeEmpty();
});

it('calcula el margen por producto con el costo real (receta + mano de obra)', function () {
    $cacao = nuevaMateria(['costoUnitario' => 60]);
    $barra = nuevoProducto(['nombre' => 'Barra', 'categoria' => 'Barras', 'precio' => 100, 'costo_adicional' => 5], [[$cacao, 0.5]]); // costo 35
    ventaDirecta(nuevoCliente(), [[$barra, 4, 100]]);

    $fila = reporte()['porProducto'][0];

    expect($fila['nombre'])->toBe('Barra')
        ->and($fila['unidades'])->toEqual(4)->and($fila['ingresos'])->toEqual(400)
        ->and($fila['costo'])->toEqual(140)->and($fila['margen'])->toEqual(260)->and($fila['margenPct'])->toEqual(65);
});

it('agrupa las ventas por día de la semana, hora, usuario y categoría', function () {
    $barra = nuevoProducto(['categoria' => 'Barras']);
    $caja = nuevoProducto(['categoria' => 'Regalos']);
    $cliente = nuevoCliente();
    // 2026-12-14 es lunes; 2026-12-16, miércoles.
    ventaDirecta($cliente, [[$barra, 1, 100]], ['fecha' => '2026-12-14', 'created_at' => '2026-12-14 09:30:00']);
    ventaDirecta($cliente, [[$caja, 1, 300]], ['fecha' => '2026-12-16', 'created_at' => '2026-12-16 15:10:00']);
    ventaDirecta($cliente, [[$caja, 1, 50]], ['fecha' => '2026-12-16', 'created_at' => '2026-12-16 15:50:00']);

    $r = reporte();
    $dias = collect($r['porDiaSemana'])->keyBy('nombre');
    $horas = collect($r['porHora'])->keyBy('nombre');
    $categorias = collect($r['porCategoria'])->keyBy('categoria');

    expect($dias['Lunes']['total'])->toEqual(100)->and($dias['Miércoles']['ventas'])->toEqual(2)->and($dias['Miércoles']['total'])->toEqual(350)
        ->and($horas['09:00']['total'])->toEqual(100)->and($horas['15:00']['ventas'])->toEqual(2)->and($horas)->toHaveKey('12:00') // horas sin ventas rellenan el rango
        ->and($categorias['Regalos']['ingresos'])->toEqual(350)->and($categorias['Barras']['unidades'])->toEqual(1)
        ->and($r['porUsuario'])->toHaveCount(1)->and($r['porUsuario'][0]['ventas'])->toEqual(3);
});

it('lista los mejores clientes del período ordenados por lo comprado', function () {
    $producto = nuevoProducto();
    $chico = nuevoCliente(['nombre' => 'Chico']);
    $grande = nuevoCliente(['nombre' => 'Grande']);
    ventaDirecta($chico, [[$producto, 1, 100]]);
    ventaDirecta($grande, [[$producto, 1, 500]]);
    ventaDirecta($grande, [[$producto, 1, 100]]);

    $mejores = reporte()['mejoresClientes'];

    expect($mejores[0]['nombre'])->toBe('Grande')->and($mejores[0]['total'])->toEqual(600)->and($mejores[0]['ventas'])->toEqual(2)
        ->and($mejores[1]['nombre'])->toBe('Chico');
});

it('detecta clientes por recuperar: compraron antes pero llevan más de N días sin comprar', function () {
    $producto = nuevoProducto();
    ventaDirecta(nuevoCliente(['nombre' => 'Fiel']), [[$producto, 1, 10]], ['fecha' => '2026-12-10']);
    ventaDirecta(nuevoCliente(['nombre' => 'Perdido']), [[$producto, 1, 900]], ['fecha' => '2026-08-01']);
    ventaDirecta(nuevoCliente(['nombre' => 'Perdido chico']), [[$producto, 1, 20]], ['fecha' => '2026-09-01']);
    nuevoCliente(['nombre' => 'Nunca compró']);

    $recuperar = reporte('periodo=anual&dias_inactivo=45')['clientesPorRecuperar'];

    expect(collect($recuperar)->pluck('nombre')->all())->toBe(['Perdido', 'Perdido chico']) // por valor histórico
        ->and($recuperar[0]['dias'])->toEqual(137);
});

it('detecta productos sin rotación con su dinero parado, e ignora los que no tienen stock', function () {
    $cacao = nuevaMateria(['costoUnitario' => 10]);
    $parado = nuevoProducto(['nombre' => 'Parado', 'cantidadDisponible' => 5], [[$cacao, 2]]); // costo 20 → valor 100
    $activo = nuevoProducto(['nombre' => 'Activo', 'cantidadDisponible' => 5]);
    nuevoProducto(['nombre' => 'Agotado', 'cantidadDisponible' => 0]);
    $cliente = nuevoCliente();
    ventaDirecta($cliente, [[$activo, 1, 10]], ['fecha' => '2026-12-10']);
    ventaDirecta($cliente, [[$parado, 1, 10]], ['fecha' => '2026-08-01']);

    $sinRotacion = reporte('periodo=anual&dias_sin_rotacion=60')['sinRotacion'];

    expect($sinRotacion)->toHaveCount(1)->and($sinRotacion[0]['nombre'])->toBe('Parado')
        ->and($sinRotacion[0]['valor'])->toEqual(100)->and($sinRotacion[0]['dias'])->toEqual(137);
});

it('separa las cuentas por cobrar por antigüedad desde el vencimiento', function () {
    $producto = nuevoProducto();
    $cliente = nuevoCliente(['nombre' => 'Deudor']);
    ventaDirecta($cliente, [[$producto, 1, 100]], ['forma_pago' => 'credito', 'fecha_vencimiento' => '2026-12-30']);   // corriente
    ventaDirecta($cliente, [[$producto, 1, 200]], ['forma_pago' => 'credito', 'fecha_vencimiento' => '2026-12-06']);   // 10 días
    ventaDirecta($cliente, [[$producto, 1, 300]], ['forma_pago' => 'credito', 'fecha_vencimiento' => '2026-10-30']);   // 47 días
    ventaDirecta($cliente, [[$producto, 1, 400]], ['forma_pago' => 'credito', 'fecha_vencimiento' => '2026-08-01'], 'Completada', 150); // 137 días, saldo 250

    $cobrar = reporte()['cuentasPorCobrar'];

    expect($cobrar['filas'])->toHaveCount(1)
        ->and($cobrar['totales'])->toEqual(['total' => 850, 'corriente' => 100, 'd1_30' => 200, 'd31_60' => 300, 'd60mas' => 250]);
});

it('las cuentas por pagar listan las órdenes recibidas sin pagar y marcan las vencidas según el crédito del proveedor', function () {
    $proveedor = Proveedor::create(['nombre' => 'Cooperativa', 'dias_credito' => 15]);
    $materia = nuevaMateria();
    $crear = function (string $recepcion, ?string $pagada, float $total, string $estado = 'recibida') use ($proveedor, $materia) {
        $orden = OrdenCompra::create(['numero' => 'OC-' . random_int(1000, 9999), 'proveedor_id' => $proveedor->id, 'fecha' => $recepcion, 'estado' => $estado,
            'fecha_recepcion' => $estado === 'recibida' ? $recepcion : null, 'pagada_at' => $pagada, 'total' => $total]);
        $orden->items()->create(['materia_prima_id' => $materia->id, 'cantidad' => 1, 'costo_unitario' => $total]);
    };
    $crear('2026-11-01', null, 500);                  // vencida (15 días)
    $crear('2026-11-05', '2026-11-20', 999);          // pagada: no cuenta
    $crear('2026-12-10', null, 300, 'recibida');      // en plazo hasta el 25
    $crear('2026-12-10', null, 777, 'pedida');        // aún no recibida: no se debe

    $pagar = reporte()['cuentasPorPagar'];

    expect($pagar['total'])->toEqual(800)->and($pagar['filas'])->toHaveCount(1)
        ->and($pagar['filas'][0]['ordenes'])->toEqual(2)->and($pagar['filas'][0]['vencida'])->toBeTrue()
        ->and($pagar['filas'][0]['vence'])->toBe('2026-11-16');
});

it('valida los parámetros del reporte', function () {
    $this->getJson('/api/reportes?periodo=raro')->assertStatus(422);
    $this->getJson('/api/reportes?dias_inactivo=1')->assertStatus(422);
    $this->getJson('/api/reportes?fecha_inicio=2026-12-31&fecha_fin=2026-12-01')->assertStatus(422);
});

it('un invitado no puede ver reportes ni KPIs', function () {
    auth()->logout();

    $this->getJson('/api/reportes')->assertUnauthorized();
    $this->getJson('/api/kpi-data')->assertUnauthorized();
});
