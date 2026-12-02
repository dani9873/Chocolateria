<?php

use App\Models\Compra;
use App\Models\Conteo;
use App\Models\OrdenCompra;
use App\Models\Produccion;
use App\Models\Proveedor;
use App\Support\Vencimientos;
use Illuminate\Support\Carbon;

beforeEach(function () {
    Carbon::setTestNow('2026-12-02 10:00:00');
    iniciarSesion();
});

afterEach(fn () => Carbon::setTestNow());

// ---------------------------------------------------------------- Producción

it('registrar una producción descuenta la materia prima de la receta, suma el producto y crea el lote', function () {
    $cacao = nuevaMateria(['cantidadDisponible' => 10, 'costoUnitario' => 60]);
    $azucar = nuevaMateria(['cantidadDisponible' => 5, 'costoUnitario' => 8]);
    $barra = nuevoProducto(['cantidadDisponible' => 2, 'vida_util_dias' => 180], [[$cacao, 0.07], [$azucar, 0.02]]);

    $this->post('/produccion', ['producto_id' => $barra->id, 'cantidad' => 50, 'fecha' => '2026-12-02'])->assertSessionHasNoErrors();

    $produccion = Produccion::firstOrFail();
    expect($barra->fresh()->cantidadDisponible)->toBe(52)
        ->and($cacao->fresh()->cantidadDisponible)->toBe(6.5)   // 10 − 50 × 0.07
        ->and($azucar->fresh()->cantidadDisponible)->toBe(4.0)  // 5 − 50 × 0.02
        ->and($produccion->costo_materia)->toBe(218.0)          // 3.5 × 60 + 1 × 8
        ->and($produccion->lote)->toBe('L261202-' . str_pad((string) $barra->id, 2, '0', STR_PAD_LEFT))
        ->and($produccion->fecha_vencimiento->toDateString())->toBe('2027-05-31'); // +180 días
});

it('no permite producir si falta materia prima o si el producto no tiene receta', function () {
    $cacao = nuevaMateria(['cantidadDisponible' => 1]);
    $conReceta = nuevoProducto([], [[$cacao, 0.5]]);
    $sinReceta = nuevoProducto();

    $this->post('/produccion', ['producto_id' => $conReceta->id, 'cantidad' => 10, 'fecha' => '2026-12-02'])->assertSessionHasErrors('cantidad');
    $this->post('/produccion', ['producto_id' => $sinReceta->id, 'cantidad' => 1, 'fecha' => '2026-12-02'])->assertSessionHasErrors('producto_id');

    expect(Produccion::count())->toBe(0)->and($cacao->fresh()->cantidadDisponible)->toBe(1.0);
});

it('anular una producción devuelve la materia prima, pero no si ya se vendieron unidades del lote', function () {
    $cacao = nuevaMateria(['cantidadDisponible' => 10]);
    $barra = nuevoProducto(['cantidadDisponible' => 0], [[$cacao, 0.1]]);
    $this->post('/produccion', ['producto_id' => $barra->id, 'cantidad' => 20, 'fecha' => '2026-12-02']);
    $produccion = Produccion::firstOrFail();

    $barra->update(['cantidadDisponible' => 5]); // se vendieron 15
    $this->delete("/produccion/{$produccion->id}")->assertSessionHas('error');
    expect(Produccion::count())->toBe(1);

    $barra->update(['cantidadDisponible' => 20]);
    $this->delete("/produccion/{$produccion->id}")->assertSessionHas('success');
    expect(Produccion::count())->toBe(0)
        ->and($barra->fresh()->cantidadDisponible)->toBe(0)
        ->and($cacao->fresh()->cantidadDisponible)->toBe(10.0);
});

it('las alertas de vencimiento asignan el stock a los lotes más recientes (se vende primero lo antiguo)', function () {
    $barra = nuevoProducto(['cantidadDisponible' => 30]);
    // Lote viejo (ya vencido, 40 u.) y lote nuevo (por vencer en 5 días, 30 u.). Con 30 en stock solo queda el nuevo.
    Produccion::create(['producto_id' => $barra->id, 'cantidad' => 40, 'fecha' => '2026-10-01', 'lote' => 'VIEJO', 'fecha_vencimiento' => '2026-11-01']);
    Produccion::create(['producto_id' => $barra->id, 'cantidad' => 30, 'fecha' => '2026-11-25', 'lote' => 'NUEVO', 'fecha_vencimiento' => '2026-12-07']);

    $alertas = Vencimientos::alertas();

    expect($alertas)->toHaveCount(1)
        ->and($alertas[0]['lote'])->toBe('NUEVO')
        ->and($alertas[0]['estado'])->toBe('por_vencer')
        ->and($alertas[0]['dias'])->toEqual(5)
        ->and($alertas[0]['restante'])->toEqual(30);
});

it('las unidades sin lote se informan aparte y un lote vencido con stock se marca como vencido', function () {
    $a = nuevoProducto(['cantidadDisponible' => 12]);
    $b = nuevoProducto(['cantidadDisponible' => 5]);
    Produccion::create(['producto_id' => $b->id, 'cantidad' => 5, 'fecha' => '2026-10-01', 'lote' => 'L1', 'fecha_vencimiento' => '2026-11-20']);

    $r = Vencimientos::productos();

    expect($r['sinLote'])->toHaveCount(1)->and($r['sinLote'][0]['cantidad'])->toBe(12)
        ->and($r['lotes'][0]['estado'])->toBe('vencido');
});

// ---------------------------------------------------------------- Órdenes de compra

function ordenPedida(float $cantidad = 10, float $costo = 70): OrdenCompra
{
    $materia = nuevaMateria(['cantidadDisponible' => 5, 'costoUnitario' => 60]);
    $proveedor = Proveedor::create(['nombre' => 'Cooperativa', 'dias_credito' => 15]);

    test()->post('/ordenes-compra', [
        'proveedor_id' => $proveedor->id, 'fecha' => '2026-12-01',
        'items' => [
            ['materia_prima_id' => $materia->id, 'cantidad' => $cantidad, 'costo_unitario' => $costo, 'fecha_vencimiento' => '2027-12-01'],
            ['materia_prima_id' => $materia->id, 'cantidad' => 5, 'costo_unitario' => $costo], // repetida: se une
        ],
    ])->assertSessionHasNoErrors();

    return OrdenCompra::with('items')->latest('id')->firstOrFail();
}

it('crea la orden con número correlativo, une materias repetidas y calcula el total', function () {
    $orden = ordenPedida(10, 70);

    expect($orden->numero)->toBe('OC-0001')
        ->and($orden->estado)->toBe('pedida')
        ->and($orden->items)->toHaveCount(1)
        ->and($orden->items->first()->cantidad)->toBe(15.0)
        ->and($orden->total)->toBe(1050.0);

    $segunda = OrdenCompra::siguienteNumero();
    expect($segunda)->toBe('OC-0002');
});

it('recibir una orden suma el inventario, crea la compra con vencimiento y actualiza el último costo; no se recibe dos veces', function () {
    $orden = ordenPedida(10, 70);
    $materia = $orden->items->first()->materiaPrima;

    $this->post("/ordenes-compra/{$orden->id}/recibir", ['fecha_recepcion' => '2026-12-02'])->assertSessionHasNoErrors();

    $compra = Compra::where('orden_compra_id', $orden->id)->firstOrFail();
    expect($materia->fresh()->cantidadDisponible)->toBe(20.0)
        ->and($materia->fresh()->costoUnitario)->toBe(70.0)
        ->and($compra->monto)->toBe(1050.0)
        ->and($compra->proveedor_id)->toBe($orden->proveedor_id)
        ->and($compra->fecha_vencimiento->toDateString())->toBe('2027-12-01')
        ->and($orden->fresh()->estado)->toBe('recibida');

    $this->post("/ordenes-compra/{$orden->id}/recibir", ['fecha_recepcion' => '2026-12-02'])->assertSessionHas('error');
    expect($materia->fresh()->cantidadDisponible)->toBe(20.0);
});

it('solo se cancela una orden pedida, solo se elimina si no fue recibida y el pago se registra una vez', function () {
    $orden = ordenPedida();
    $this->post("/ordenes-compra/{$orden->id}/recibir", ['fecha_recepcion' => '2026-12-02']);

    $this->post("/ordenes-compra/{$orden->id}/cancelar")->assertSessionHas('error');
    $this->delete("/ordenes-compra/{$orden->id}")->assertSessionHas('error');
    expect(OrdenCompra::count())->toBe(1);

    $this->post("/ordenes-compra/{$orden->id}/pagar", ['pagada_at' => '2026-12-03', 'metodo_pago' => 'transferencia'])->assertSessionHasNoErrors();
    expect($orden->fresh()->pagada_at->toDateString())->toBe('2026-12-03');
    $this->post("/ordenes-compra/{$orden->id}/pagar", ['pagada_at' => '2026-12-04', 'metodo_pago' => 'efectivo'])->assertSessionHas('error');
    expect($orden->fresh()->metodo_pago)->toBe('transferencia');
});

it('una orden pedida puede cancelarse y eliminarse sin tocar el inventario', function () {
    $orden = ordenPedida();
    $materia = $orden->items->first()->materiaPrima;

    $this->post("/ordenes-compra/{$orden->id}/cancelar");
    expect($orden->fresh()->estado)->toBe('cancelada');
    $this->delete("/ordenes-compra/{$orden->id}");

    expect(OrdenCompra::count())->toBe(0)->and($materia->fresh()->cantidadDisponible)->toBe(5.0);
});

// ---------------------------------------------------------------- Compras directas

it('una compra suma al inventario y al eliminarla lo resta; no deja el inventario en negativo', function () {
    $materia = nuevaMateria(['cantidadDisponible' => 5]);
    $datos = ['tipoTransaccion' => 'compra', 'monto' => 100, 'descripcion' => 'Factura 1', 'fecha' => '2026-12-02',
        'categoria' => 'Materia prima', 'usuario_id' => auth()->id(), 'materia_prima_id' => $materia->id, 'cantidad' => 10];

    $this->post('/compras', $datos)->assertSessionHasNoErrors();
    expect($materia->fresh()->cantidadDisponible)->toBe(15.0);

    $materia->update(['cantidadDisponible' => 4]); // se consumió casi todo
    $this->delete('/compras/' . Compra::firstOrFail()->id)->assertSessionHas('error');
    expect(Compra::count())->toBe(1)->and($materia->fresh()->cantidadDisponible)->toBe(4.0);
});

it('una compra con cantidad cero o negativa se rechaza, pero un ajuste negativo (merma) se acepta', function () {
    $materia = nuevaMateria(['cantidadDisponible' => 5]);
    $base = ['monto' => 10, 'descripcion' => 'x', 'fecha' => '2026-12-02', 'categoria' => 'Inventario',
        'usuario_id' => auth()->id(), 'materia_prima_id' => $materia->id];

    $this->post('/compras', $base + ['tipoTransaccion' => 'compra', 'cantidad' => 0])->assertSessionHasErrors('cantidad');
    $this->post('/compras', $base + ['tipoTransaccion' => 'compra', 'cantidad' => -3])->assertSessionHasErrors('cantidad');
    $this->post('/compras', $base + ['tipoTransaccion' => 'ajuste', 'cantidad' => -2])->assertSessionHasNoErrors();

    expect($materia->fresh()->cantidadDisponible)->toBe(3.0);
});

it('el historial de precios agrupa por proveedor y ordena del más barato al más caro', function () {
    $materia = nuevaMateria();
    $barato = Proveedor::create(['nombre' => 'Barato']);
    $caro = Proveedor::create(['nombre' => 'Caro']);
    foreach ([[$caro, '2026-01-10', 10, 100], [$barato, '2026-02-10', 10, 80], [$barato, '2026-03-10', 10, 90]] as [$p, $fecha, $cant, $monto]) {
        Compra::create(['tipoTransaccion' => 'compra', 'monto' => $monto, 'descripcion' => 'x', 'fecha' => $fecha, 'categoria' => 'Materia prima',
            'usuario_id' => auth()->id(), 'materia_prima_id' => $materia->id, 'cantidad' => $cant, 'proveedor_id' => $p->id]);
    }

    $r = $this->getJson("/materiasPrimas/{$materia->id}/precios")->assertOk()->json();

    expect($r['historial'])->toHaveCount(3)
        ->and($r['proveedores'][0])->toMatchArray(['proveedor' => 'Barato', 'compras' => 2, 'ultimo' => 9, 'promedio' => 8.5, 'minimo' => 8, 'maximo' => 9])
        ->and($r['proveedores'][1]['proveedor'])->toBe('Caro');
});

// ---------------------------------------------------------------- Conteo físico

it('aplicar un conteo de productos ajusta el stock sumando la diferencia, sin pisar ventas hechas durante el conteo', function () {
    $barra = nuevoProducto(['cantidadDisponible' => 20]);
    $this->post('/conteos', ['tipo' => 'producto', 'fecha' => '2026-12-02'])->assertSessionHasNoErrors();
    $conteo = Conteo::with('items')->firstOrFail();
    $item = $conteo->items->firstWhere('item_id', $barra->id);
    expect($item->cantidad_sistema)->toBe(20.0);

    $barra->update(['cantidadDisponible' => 17]);             // se vendieron 3 mientras se contaba
    $this->put("/conteos/{$conteo->id}", ['items' => [['id' => $item->id, 'cantidad_contada' => 18]]]); // faltan 2 respecto al sistema
    $this->post("/conteos/{$conteo->id}/aplicar")->assertSessionHasNoErrors();

    expect($barra->fresh()->cantidadDisponible)->toBe(15)   // 17 − 2
        ->and($conteo->fresh()->estado)->toBe('aplicado');

    $this->post("/conteos/{$conteo->id}/aplicar")->assertSessionHas('error');
    $this->delete("/conteos/{$conteo->id}")->assertSessionHas('error'); // un conteo aplicado es historial
    expect($barra->fresh()->cantidadDisponible)->toBe(15);
});

it('aplicar un conteo de materias primas deja un ajuste en Compras', function () {
    $materia = nuevaMateria(['cantidadDisponible' => 10, 'costoUnitario' => 50]);
    $this->post('/conteos', ['tipo' => 'materia_prima', 'fecha' => '2026-12-02']);
    $conteo = Conteo::with('items')->firstOrFail();
    $item = $conteo->items->firstWhere('item_id', $materia->id);

    $this->put("/conteos/{$conteo->id}", ['items' => [['id' => $item->id, 'cantidad_contada' => 8.5]]]);
    $this->post("/conteos/{$conteo->id}/aplicar");

    $ajuste = Compra::where('tipoTransaccion', 'ajuste')->firstOrFail();
    expect($materia->fresh()->cantidadDisponible)->toBe(8.5)
        ->and($ajuste->cantidad)->toBe(-1.5)
        ->and($ajuste->monto)->toBe(75.0)
        ->and($ajuste->descripcion)->toBe("Conteo físico #{$conteo->id}");
});

it('los artículos sin contar no se tocan al aplicar un conteo', function () {
    $contado = nuevoProducto(['cantidadDisponible' => 10]);
    $sinContar = nuevoProducto(['cantidadDisponible' => 10]);
    $this->post('/conteos', ['tipo' => 'producto', 'fecha' => '2026-12-02']);
    $conteo = Conteo::with('items')->firstOrFail();

    $this->put("/conteos/{$conteo->id}", ['items' => [['id' => $conteo->items->firstWhere('item_id', $contado->id)->id, 'cantidad_contada' => 4]]]);
    $this->post("/conteos/{$conteo->id}/aplicar");

    expect($contado->fresh()->cantidadDisponible)->toBe(4)->and($sinContar->fresh()->cantidadDisponible)->toBe(10);
});
