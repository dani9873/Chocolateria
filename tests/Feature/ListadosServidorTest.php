<?php

use App\Models\Compra;
use App\Models\Gasto;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    Carbon::setTestNow('2026-12-16 12:00:00');
    iniciarSesion();
});

afterEach(fn () => Carbon::setTestNow());

/** Ventas de prueba: $n ventas de $total cada una, un día distinto cada una. */
function variasVentas($cliente, $producto, int $n, float $total = 10): void
{
    for ($i = 0; $i < $n; $i++) {
        ventaDirecta($cliente, [[$producto, 1, $total]], ['fecha' => Carbon::parse('2026-11-01')->addDays($i)->toDateString()]);
    }
}

// ---------------------------------------------------------------- Ventas

it('pagina las ventas de 15 en 15 y devuelve el total de registros', function () {
    variasVentas(nuevoCliente(), nuevoProducto(), 40);

    $this->get('/ventas')->assertInertia(fn (Assert $p) => $p
        ->component('Modules/Ventas')
        ->has('ventas.data', 15)
        ->where('ventas.total', 40)
        ->where('ventas.last_page', 3)
        ->where('ventas.current_page', 1));

    $this->get('/ventas?page=3')->assertInertia(fn (Assert $p) => $p->has('ventas.data', 10)->where('ventas.current_page', 3));
});

it('ordena por fecha descendente por defecto y permite cambiar columna y dirección', function () {
    $cliente = nuevoCliente();
    $producto = nuevoProducto();
    ventaDirecta($cliente, [[$producto, 1, 30]], ['fecha' => '2026-11-01']);
    ventaDirecta($cliente, [[$producto, 1, 10]], ['fecha' => '2026-11-03']);
    ventaDirecta($cliente, [[$producto, 1, 20]], ['fecha' => '2026-11-02']);

    $this->get('/ventas')->assertInertia(fn (Assert $p) => $p->where('ventas.data.0.total', 10)->where('ventas.data.2.total', 30));
    $this->get('/ventas?orden=total&dir=asc')->assertInertia(fn (Assert $p) => $p->where('ventas.data.0.total', 10)->where('ventas.data.1.total', 20)->where('ventas.data.2.total', 30));
    $this->get('/ventas?orden=total&dir=desc')->assertInertia(fn (Assert $p) => $p->where('ventas.data.0.total', 30));
});

it('ordena por nombre de cliente', function () {
    $producto = nuevoProducto();
    ventaDirecta(nuevoCliente(['nombre' => 'Zeta']), [[$producto, 1, 10]]);
    ventaDirecta(nuevoCliente(['nombre' => 'Alfa']), [[$producto, 1, 10]]);

    $this->get('/ventas?orden=cliente&dir=asc')->assertInertia(fn (Assert $p) => $p->where('ventas.data.0.cliente.nombre', 'Alfa'));
});

it('ignora columnas de orden no permitidas en lugar de ejecutarlas', function () {
    variasVentas(nuevoCliente(), nuevoProducto(), 3);

    $this->get('/ventas?orden=' . urlencode('total; DROP TABLE ventas') . '&dir=sideways')
        ->assertOk()->assertInertia(fn (Assert $p) => $p->where('consulta.orden', 'fecha')->where('consulta.dir', 'desc')->has('ventas.data', 3));
});

it('busca por nombre de cliente o de producto y trata % y _ como texto literal', function () {
    $barra = nuevoProducto(['nombre' => 'Barra amarga']);
    $trufa = nuevoProducto(['nombre' => 'Trufa blanca']);
    ventaDirecta(nuevoCliente(['nombre' => 'Hotel Santo Domingo']), [[$barra, 1, 10]]);
    ventaDirecta(nuevoCliente(['nombre' => 'Café Antigua']), [[$trufa, 1, 10]]);

    $this->get('/ventas?search=santo')->assertInertia(fn (Assert $p) => $p->has('ventas.data', 1)->where('ventas.data.0.cliente.nombre', 'Hotel Santo Domingo'));
    $this->get('/ventas?search=trufa')->assertInertia(fn (Assert $p) => $p->has('ventas.data', 1)->where('ventas.data.0.cliente.nombre', 'Café Antigua'));
    $this->get('/ventas?search=' . urlencode('%'))->assertInertia(fn (Assert $p) => $p->has('ventas.data', 0));
    $this->get('/ventas?search=zzz')->assertInertia(fn (Assert $p) => $p->has('ventas.data', 0)->where('ventas.total', 0));
});

it('filtra por cliente, estado, tipo y rango de fechas, y los filtros se combinan', function () {
    $producto = nuevoProducto();
    $a = nuevoCliente();
    $b = nuevoCliente();
    ventaDirecta($a, [[$producto, 1, 10]], ['fecha' => '2026-11-01'], 'Completada');
    ventaDirecta($a, [[$producto, 1, 10]], ['fecha' => '2026-12-01'], 'Pendiente');
    ventaDirecta($b, [[$producto, 1, 10]], ['fecha' => '2026-12-02'], 'Pendiente');
    ventaDirecta($b, [[$producto, 1, 10]], ['fecha' => '2026-12-03'], 'Pendiente', 0);
    ventaDirecta($b, [[$producto, 1, 99]], ['tipo' => 'cotizacion', 'fecha' => '2026-12-04']);

    $this->get("/ventas?cliente_id={$a->id}")->assertInertia(fn (Assert $p) => $p->where('ventas.total', 2));
    $this->get('/ventas?estado_id=' . estadoVenta('Pendiente')->id)->assertInertia(fn (Assert $p) => $p->where('ventas.total', 3));
    $this->get('/ventas?tipo=cotizacion')->assertInertia(fn (Assert $p) => $p->where('ventas.total', 1));
    $this->get('/ventas?desde=2026-12-01&hasta=2026-12-02')->assertInertia(fn (Assert $p) => $p->where('ventas.total', 2));
    $this->get("/ventas?cliente_id={$b->id}&estado_id=" . estadoVenta('Pendiente')->id . '&desde=2026-12-03')->assertInertia(fn (Assert $p) => $p->where('ventas.total', 1));
    $this->get('/ventas?tipo=inventado&desde=basura')->assertInertia(fn (Assert $p) => $p->where('ventas.total', 5)); // parámetros inválidos se descartan
});

it('filtra por estado de pago con las mismas reglas que la pantalla', function () {
    $cliente = nuevoCliente();
    $producto = nuevoProducto();
    ventaDirecta($cliente, [[$producto, 1, 100]], [], 'Completada', 100);                                                   // Pagada
    ventaDirecta($cliente, [[$producto, 1, 100]], ['forma_pago' => 'credito', 'fecha_vencimiento' => '2026-12-30'], 'Completada', 40); // Parcial
    ventaDirecta($cliente, [[$producto, 1, 100]], ['forma_pago' => 'credito', 'fecha_vencimiento' => '2026-12-30']);        // Sin pagar
    ventaDirecta($cliente, [[$producto, 1, 100]], ['forma_pago' => 'credito', 'fecha_vencimiento' => '2026-12-01'], 'Completada', 10);  // Vencida (aunque tenga abono)
    ventaDirecta($cliente, [[$producto, 1, 100]], [], 'Cancelada');                                                         // anulada: sin estado de pago
    ventaDirecta($cliente, [[$producto, 1, 100]], ['tipo' => 'cotizacion']);                                                // cotización: sin estado de pago

    foreach (['Pagada' => 1, 'Parcial' => 1, 'Sin pagar' => 1, 'Vencida' => 1] as $estado => $esperadas) {
        $this->get('/ventas?pago=' . urlencode($estado))->assertInertia(fn (Assert $p) => $p->where('ventas.total', $esperadas));
    }
});

it('el resumen calcula la cartera sobre todas las ventas y el total solo sobre lo filtrado', function () {
    $producto = nuevoProducto();
    $a = nuevoCliente();
    $b = nuevoCliente();
    ventaDirecta($a, [[$producto, 1, 100]], ['forma_pago' => 'credito', 'fecha_vencimiento' => '2026-12-30'], 'Completada', 40); // saldo 60
    ventaDirecta($b, [[$producto, 1, 200]], ['forma_pago' => 'credito', 'fecha_vencimiento' => '2026-12-01']);                    // saldo 200 vencido
    ventaDirecta($b, [[$producto, 1, 500]], [], 'Cancelada');                                                                     // no cuenta
    ventaDirecta($b, [[$producto, 1, 300]], ['tipo' => 'cotizacion', 'valida_hasta' => '2026-12-31']);                            // cotización abierta
    ventaDirecta($b, [[$producto, 1, 50]], ['tipo' => 'encargo', 'fecha_entrega' => '2026-12-20'], 'Pendiente', 50);               // encargo por entregar

    $this->get("/ventas?cliente_id={$a->id}")->assertInertia(fn (Assert $p) => $p
        ->where('resumen.porCobrar', 260)->where('resumen.vencido', 200)->where('resumen.cantidad', 2)
        ->where('resumen.cotizaciones', 1)->where('resumen.encargos', 1)
        ->where('resumen.totalFiltrado', 100));   // solo lo del cliente A

    $this->get('/ventas')->assertInertia(fn (Assert $p) => $p->where('resumen.totalFiltrado', 350)); // 100 + 200 + 50 (sin anulada ni cotización)
});

it('exportar devuelve todas las filas filtradas, no solo la página', function () {
    $cliente = nuevoCliente(['nombre' => 'Mayorista']);
    variasVentas($cliente, nuevoProducto(), 40);
    ventaDirecta(nuevoCliente(['nombre' => 'Otro']), [[nuevoProducto(), 1, 5]]);

    $this->getJson('/ventas/exportar')->assertOk()->assertJsonCount(41);
    $this->getJson('/ventas/exportar?search=mayorista&orden=total&dir=asc')->assertOk()->assertJsonCount(40)
        ->assertJsonPath('0.cliente.nombre', 'Mayorista');
});

it('al guardar una venta se vuelve a la misma página con sus filtros', function () {
    $cliente = nuevoCliente();
    $producto = nuevoProducto();

    $this->from('/ventas?search=algo&page=2')->post('/ventas', datosVenta($cliente, [[$producto, 1]]))
        ->assertRedirect('/ventas?search=algo&page=2');
});

// ---------------------------------------------------------------- Clientes

it('pagina y busca clientes, y calcula total comprado y saldo pendiente por cliente', function () {
    $producto = nuevoProducto();
    for ($i = 1; $i <= 20; $i++) {
        nuevoCliente(['nombre' => sprintf('Cliente %02d', $i)]);
    }
    $deudor = nuevoCliente(['nombre' => 'Deudor Especial', 'tipo_cliente' => 'empresa', 'preferencias' => 'sin lactosa']);
    ventaDirecta($deudor, [[$producto, 1, 100]], ['forma_pago' => 'credito'], 'Completada', 30);
    ventaDirecta($deudor, [[$producto, 1, 900]], [], 'Cancelada');                      // no suma
    ventaDirecta($deudor, [[$producto, 1, 700]], ['tipo' => 'cotizacion']);             // no suma

    $this->get('/clientes')->assertInertia(fn (Assert $p) => $p->component('Modules/Clientes')->has('clientes.data', 15)->where('clientes.total', 21));
    $this->get('/clientes?search=lactosa')->assertInertia(fn (Assert $p) => $p
        ->has('clientes.data', 1)
        ->where('clientes.data.0.nombre', 'Deudor Especial')
        ->where('clientes.data.0.total_comprado', fn ($v) => (float) $v === 100.0)
        ->where('clientes.data.0.saldo_pendiente', fn ($v) => (float) $v === 70.0)
        ->where('clientes.data.0.ventas_count', 2)); // la cotización no cuenta como venta
    $this->get('/clientes?tipo_cliente=empresa')->assertInertia(fn (Assert $p) => $p->where('clientes.total', 1));
    $this->get('/clientes?solo_saldo=1')->assertInertia(fn (Assert $p) => $p->where('clientes.total', 1)->where('saldoTotal', 70));
});

it('ordena clientes por total comprado y por próximo cumpleaños', function () {
    $producto = nuevoProducto();
    $chico = nuevoCliente(['nombre' => 'Chico', 'fecha_nacimiento' => '1990-12-20']);   // en 4 días
    $grande = nuevoCliente(['nombre' => 'Grande', 'fecha_nacimiento' => '1990-12-10']); // ya pasó: dentro de 359 días
    $sin = nuevoCliente(['nombre' => 'SinFecha']);
    ventaDirecta($chico, [[$producto, 1, 10]]);
    ventaDirecta($grande, [[$producto, 1, 500]]);

    $this->get('/clientes?orden=total_comprado&dir=desc')->assertInertia(fn (Assert $p) => $p->where('clientes.data.0.nombre', 'Grande'));
    $this->get('/clientes?orden=cumple&dir=asc')->assertInertia(fn (Assert $p) => $p
        ->where('clientes.data.0.nombre', 'Chico')->where('clientes.data.1.nombre', 'Grande')->where('clientes.data.2.nombre', 'SinFecha'));
});

it('la lista de cumpleaños próximos no depende de la página ni de los filtros', function () {
    nuevoCliente(['nombre' => 'Pronto', 'fecha_nacimiento' => '1990-12-20']);
    nuevoCliente(['nombre' => 'Lejos', 'fecha_nacimiento' => '1990-06-01']);

    $this->get('/clientes?search=lejos')->assertInertia(fn (Assert $p) => $p
        ->has('cumpleaneros', 1)->where('cumpleaneros.0.nombre', 'Pronto')->where('cumpleaneros.0.dias', 4));
});

it('exportar clientes devuelve todas las filas con sus totales', function () {
    for ($i = 0; $i < 25; $i++) {
        nuevoCliente();
    }

    $this->getJson('/clientes/exportar')->assertOk()->assertJsonCount(25)->assertJsonStructure([['nombre', 'total_comprado', 'saldo_pendiente']]);
});

// ---------------------------------------------------------------- Compras y gastos

it('pagina y filtra compras, y el resumen excluye los ajustes y agrupa por mes', function () {
    $cacao = nuevaMateria(['nombre' => 'Cacao']);
    $azucar = nuevaMateria(['nombre' => 'Azúcar']);
    $crear = fn ($mp, $tipo, $monto, $fecha) => Compra::create(['tipoTransaccion' => $tipo, 'monto' => $monto, 'descripcion' => 'x', 'fecha' => $fecha,
        'categoria' => 'Materia prima', 'usuario_id' => auth()->id(), 'materia_prima_id' => $mp->id, 'cantidad' => $tipo === 'ajuste' ? -1 : 1]);
    $crear($cacao, 'compra', 100, '2026-10-05');
    $crear($cacao, 'compra', 200, '2026-10-20');
    $crear($azucar, 'compra', 50, '2026-11-02');
    $crear($azucar, 'ajuste', 999, '2026-11-03');
    for ($i = 0; $i < 20; $i++) $crear($azucar, 'compra', 1, '2026-12-01');

    $this->get('/compras')->assertInertia(fn (Assert $p) => $p->component('Modules/Compras')->has('compras.data', 15)->where('compras.total', 24));
    $this->get('/compras?search=cacao')->assertInertia(fn (Assert $p) => $p->where('compras.total', 2)->where('resumen.total', 300));
    $this->get('/compras?tipoTransaccion=ajuste')->assertInertia(fn (Assert $p) => $p->where('compras.total', 1)->where('resumen.total', 0));
    $this->get('/compras?desde=2026-10-01&hasta=2026-11-30')->assertInertia(fn (Assert $p) => $p
        ->where('resumen.total', 350)
        ->where('resumen.porMes', [['periodo' => '2026-10', 'total' => 300], ['periodo' => '2026-11', 'total' => 50]]));
    $this->get('/compras?orden=materia&dir=asc')->assertInertia(fn (Assert $p) => $p->where('compras.data.0.materia_prima.nombre', 'Azúcar'));
    $this->getJson('/compras/exportar?search=cacao')->assertOk()->assertJsonCount(2);
});

it('pagina y filtra gastos y devuelve el total de lo filtrado', function () {
    foreach (range(1, 20) as $i) {
        Gasto::create(['fecha' => '2026-11-' . str_pad((string) $i, 2, '0', STR_PAD_LEFT), 'categoria' => 'Alquiler', 'descripcion' => "Alquiler {$i}", 'monto' => 100]);
    }
    Gasto::create(['fecha' => '2026-12-01', 'categoria' => 'Sueldos', 'descripcion' => 'Auxiliar', 'monto' => 2200]);

    $this->get('/gastos')->assertInertia(fn (Assert $p) => $p->component('Modules/Gastos')->has('gastos.data', 15)->where('gastos.total', 21)->where('total', 4200));
    $this->get('/gastos?categoria=Sueldos')->assertInertia(fn (Assert $p) => $p->where('gastos.total', 1)->where('total', 2200));
    $this->get('/gastos?search=alquiler 1&orden=monto&dir=asc')->assertInertia(fn (Assert $p) => $p->where('gastos.total', 11));
    $this->getJson('/gastos/exportar')->assertOk()->assertJsonCount(21);
});

it('los listados exigen sesión', function () {
    auth()->logout();

    foreach (['/ventas', '/clientes', '/compras', '/gastos', '/ventas/exportar'] as $ruta) {
        $this->get($ruta)->assertRedirect('/login');
    }
});
