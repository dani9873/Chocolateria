<?php

use App\Models\Gasto;
use App\Models\Meta;
use App\Models\Produccion;
use Illuminate\Support\Carbon;

beforeEach(function () {
    // Miércoles 16 de diciembre de 2026 al mediodía.
    Carbon::setTestNow('2026-12-16 12:00:00');
    iniciarSesion();
});

afterEach(fn () => Carbon::setTestNow());

function kpi(string $query = 'periodo=mensual'): array
{
    return test()->getJson("/api/kpi-data?{$query}")->assertOk()->json();
}

it('sin ventas los indicadores que no se pueden calcular son null, no cero', function () {
    $r = kpi();

    expect($r['resumen']['hayVentasRegistradas'])->toBeFalse()
        ->and($r['ventas']['total'])->toEqual(0)
        ->and($r['ventas']['cantidad'])->toEqual(0)
        ->and($r['ventas']['crecimiento'])->toBeNull()
        ->and($r['ventas']['ticketPromedio'])->toBeNull()
        ->and($r['clientes']['retencion'])->toBeNull()
        ->and($r['clientes']['frecuenciaCompraDias'])->toBeNull()
        ->and($r['inventario']['rotacion'])->toBeNull()
        ->and($r['finanzas']['margen'])->toBeNull()
        ->and($r['eficiencia']['ventasPorUsuario'])->toBeNull()
        ->and($r['productosMasVendidos'])->toBeEmpty();
});

it('solo cuentan las ventas válidas: se excluyen canceladas, reembolsadas y cotizaciones', function () {
    $cliente = nuevoCliente();
    $producto = nuevoProducto();
    ventaDirecta($cliente, [[$producto, 2, 100]]);                                   // 200 ✓
    ventaDirecta($cliente, [[$producto, 1, 50]], [], 'Pendiente');                   //  50 ✓
    ventaDirecta($cliente, [[$producto, 9, 100]], [], 'Cancelada');                  // ✗
    ventaDirecta($cliente, [[$producto, 9, 100]], [], 'Reembolsada');                // ✗
    ventaDirecta($cliente, [[$producto, 9, 100]], ['tipo' => 'cotizacion']);         // ✗

    $r = kpi();

    expect($r['ventas']['total'])->toEqual(250.0)
        ->and($r['ventas']['cantidad'])->toEqual(2)
        ->and($r['ventas']['ticketPromedio'])->toEqual(125.0)
        ->and($r['resumen']['hayVentasRegistradas'])->toBeTrue();
    // El gráfico de estados no cuenta cotizaciones.
    expect(collect($r['estadosVentas'])->sum('cantidad'))->toEqual(4);
});

it('compara el mes con el mismo tramo del mes anterior y devuelve null si no hay base', function () {
    $cliente = nuevoCliente();
    $producto = nuevoProducto();
    ventaDirecta($cliente, [[$producto, 1, 300]], ['fecha' => '2026-12-10']);

    expect(kpi()['ventas']['crecimiento'])->toBeNull(); // nada en noviembre

    ventaDirecta($cliente, [[$producto, 1, 200]], ['fecha' => '2026-11-10']);      // dentro del tramo 1–16 nov
    ventaDirecta($cliente, [[$producto, 1, 999]], ['fecha' => '2026-11-25']);      // fuera del tramo: no cuenta

    $r = kpi();
    expect($r['ventas']['totalAnterior'])->toEqual(200.0)->and($r['ventas']['crecimiento'])->toEqual(50.0);
});

it('un rango personalizado tiene prioridad sobre el período', function () {
    $cliente = nuevoCliente();
    $producto = nuevoProducto();
    ventaDirecta($cliente, [[$producto, 1, 100]], ['fecha' => '2026-03-05']);
    ventaDirecta($cliente, [[$producto, 1, 40]], ['fecha' => '2026-12-05']);

    $r = kpi('periodo=mensual&fecha_inicio=2026-03-01&fecha_fin=2026-03-31');

    expect($r['ventas']['total'])->toEqual(100.0)->and($r['rango']['periodo'])->toEqual('personalizado');
    $this->getJson('/api/kpi-data?fecha_inicio=2026-03-31&fecha_fin=2026-03-01')->assertStatus(422);
});

it('los productos más vendidos usan el precio guardado en cada línea, no el actual', function () {
    $cliente = nuevoCliente();
    $producto = nuevoProducto(['precio' => 10]);
    ventaDirecta($cliente, [[$producto, 3, 40]]);   // se vendió a 40
    $producto->update(['precio' => 1]);              // hoy cuesta 1

    $top = kpi()['productosMasVendidos'][0];

    expect($top['cantidad'])->toEqual(3)->and($top['ingresos'])->toEqual(120.0);
});

it('calcula el costo de materia prima con la receta y la utilidad operativa con gastos y mano de obra', function () {
    $cacao = nuevaMateria(['costoUnitario' => 60]);
    $barra = nuevoProducto(['precio' => 100, 'costo_adicional' => 3], [[$cacao, 0.5]]); // receta: Q30 + Q3 de mano de obra
    ventaDirecta(nuevoCliente(), [[$barra, 10, 100]]);                                      // ventas Q1,000
    Gasto::create(['fecha' => '2026-12-01', 'categoria' => 'Alquiler', 'descripcion' => 'Local', 'monto' => 400]);
    Gasto::create(['fecha' => '2026-11-01', 'categoria' => 'Alquiler', 'descripcion' => 'Fuera del período', 'monto' => 9999]);

    $f = kpi()['finanzas'];

    expect($f['costoMateriaPrima'])->toEqual(300.0)      // 10 × 0.5 × 60
        ->and($f['ingresosNetos'])->toEqual(700.0)
        ->and($f['costoAdicional'])->toEqual(30.0)       // 10 × 3
        ->and($f['gastosOperacion'])->toEqual(400.0)
        ->and($f['utilidadOperativa'])->toEqual(270.0)   // 1000 − 300 − 30 − 400
        ->and($f['margen'])->toEqual(70.0)
        ->and($f['margenOperativo'])->toEqual(27.0);
});

it('avisa de los productos vendidos sin receta, cuyo costo cuenta como cero', function () {
    $sinReceta = nuevoProducto(['nombre' => 'Sin receta']);
    ventaDirecta(nuevoCliente(), [[$sinReceta, 1, 50]]);

    expect(kpi()['finanzas']['productosSinReceta'])->toEqual(['Sin receta']);
});

it('las cuentas por cobrar suman el saldo de las ventas válidas y separan lo vencido', function () {
    $cliente = nuevoCliente();
    $producto = nuevoProducto();
    ventaDirecta($cliente, [[$producto, 1, 100]], ['forma_pago' => 'credito', 'fecha_vencimiento' => '2026-12-30'], 'Completada', 40); // saldo 60, en plazo
    ventaDirecta($cliente, [[$producto, 1, 200]], ['forma_pago' => 'credito', 'fecha_vencimiento' => '2026-12-01']);                    // saldo 200, vencido
    ventaDirecta($cliente, [[$producto, 1, 80]], [], 'Completada', 80);                                                                // pagada
    ventaDirecta($cliente, [[$producto, 1, 500]], [], 'Cancelada');                                                                    // anulada: no cuenta
    ventaDirecta($cliente, [[$producto, 1, 700]], ['tipo' => 'cotizacion']);                                                           // cotización: no cuenta

    expect(kpi()['finanzas']['cuentasPorCobrar'])->toEqual(['total' => 260.0, 'vencido' => 200.0, 'ventas' => 2]);
});

it('mide clientes activos, nuevos y retención', function () {
    $producto = nuevoProducto();
    $antiguo = nuevoCliente();
    $antiguo->forceFill(['created_at' => '2026-06-01'])->save();
    $otro = nuevoCliente();
    $otro->forceFill(['created_at' => '2026-06-01'])->save();
    $nuevo = nuevoCliente(); // creado hoy (en el mes)

    ventaDirecta($antiguo, [[$producto, 1, 10]], ['fecha' => '2026-10-10']);   // ya había comprado antes
    ventaDirecta($otro, [[$producto, 1, 10]], ['fecha' => '2026-10-11']);      // ya había comprado antes y no volvió
    ventaDirecta($antiguo, [[$producto, 1, 10]], ['fecha' => '2026-12-05']);   // vuelve a comprar este mes
    ventaDirecta($nuevo, [[$producto, 1, 10]], ['fecha' => '2026-12-06']);

    $c = kpi()['clientes'];

    expect($c['total'])->toEqual(3)->and($c['activos'])->toEqual(2)->and($c['inactivos'])->toEqual(1)
        ->and($c['nuevos'])->toEqual(1)
        ->and($c['retencion'])->toEqual(50.0); // de 2 que ya habían comprado, 1 volvió
});

it('el inventario se valora a costo (productos con receta y mano de obra, más materias primas) y avisa de stock bajo y vencimientos', function () {
    $mp = nuevaMateria(['cantidadDisponible' => 1, 'stock_minimo' => 5, 'costoUnitario' => 10]);                    // Q10
    $insumo = nuevaMateria(['cantidadDisponible' => 0, 'costoUnitario' => 4]);
    $bajo = nuevoProducto(['precio' => 10, 'costo_adicional' => 1, 'cantidadDisponible' => 2, 'stock_minimo' => 5], [[$insumo, 0.5]]); // costo 3 × 2 = Q6
    nuevoProducto(['precio' => 20, 'costo_adicional' => 2, 'cantidadDisponible' => 10, 'stock_minimo' => 1]);       // costo 2 × 10 = Q20
    Produccion::create(['producto_id' => $bajo->id, 'cantidad' => 2, 'fecha' => '2026-12-01', 'lote' => 'L1', 'fecha_vencimiento' => '2026-12-20']);

    $i = kpi()['inventario'];

    expect($i['valorProductos'])->toEqual(26.0)
        ->and($i['valorMaterias'])->toEqual(10.0)
        ->and($i['valorInventario'])->toEqual(36.0)
        ->and($i['unidadesEnStock'])->toEqual(12)
        ->and($i['alertasStockBajo'])->toEqual(2)            // el producto y la materia prima
        ->and($i['alertasVencimiento'])->toHaveCount(1)
        ->and($i['alertasVencimiento'][0]['dias'])->toEqual(4);
});

it('mide el avance de la meta del mes con la proyección al ritmo actual', function () {
    $producto = nuevoProducto();
    ventaDirecta(nuevoCliente(), [[$producto, 1, 800]], ['fecha' => '2026-12-05']);
    ventaDirecta(nuevoCliente(), [[$producto, 1, 5000]], ['fecha' => '2026-11-05']); // otro mes

    expect(kpi()['meta'])->toBeNull();

    Meta::create(['anio' => 2026, 'mes' => 12, 'monto' => 2000]);
    $meta = kpi()['meta'];

    expect($meta['real'])->toEqual(800.0)
        ->and($meta['porcentaje'])->toEqual(40.0)
        ->and($meta['faltante'])->toEqual(1200.0)
        ->and($meta['diasRestantes'])->toEqual(15)
        ->and($meta['proyeccion'])->toEqual(1550.0); // 800 / 16 días × 31
});
