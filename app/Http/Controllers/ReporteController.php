<?php

namespace App\Http\Controllers;

use App\Models\Cliente;
use App\Models\Compra;
use App\Models\Gasto;
use App\Models\OrdenCompra;
use App\Models\Producto;
use App\Models\Venta;
use App\Support\Vencimientos;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

/**
 * Reportes detallados: ventas por producto/categoría/usuario/día/hora, clientes, rotación,
 * cuentas por cobrar y pagar, gastos de operación, metas y vencimientos.
 */
class ReporteController extends Controller
{
    private const DIAS = [1 => 'Lunes', 2 => 'Martes', 3 => 'Miércoles', 4 => 'Jueves', 5 => 'Viernes', 6 => 'Sábado', 7 => 'Domingo'];

    public function index()
    {
        return Inertia::render('Modules/Reportes');
    }

    public function datos(Request $request, KPIController $kpi)
    {
        $request->validate([
            'periodo' => 'nullable|in:diario,semanal,mensual,anual,personalizado',
            'fecha_inicio' => 'nullable|date',
            'fecha_fin' => 'nullable|date|after_or_equal:fecha_inicio',
            'dias_inactivo' => 'nullable|integer|min:7|max:730',
            'dias_sin_rotacion' => 'nullable|integer|min:7|max:730',
        ]);

        [$inicio, $fin, $periodo] = $kpi->resolverRango($request);
        $diasInactivo = (int) $request->input('dias_inactivo', 45);
        $diasSinRotacion = (int) $request->input('dias_sin_rotacion', 60);
        $hoy = Carbon::today();

        $ventas = Venta::validas()->with(['usuario:id,name', 'cliente:id,nombre,tipo_cliente'])
            ->whereBetween('fecha', [$inicio->toDateString(), $fin->toDateString()])
            ->get(['id', 'fecha', 'hora', 'total', 'usuario_id', 'cliente_id', 'created_at']);
        $totalVentas = round($ventas->sum('total'), 2);

        $porProducto = $this->porProducto($kpi, $inicio, $fin);
        $costoProductos = round($porProducto->sum('costo'), 2);
        $gastosPeriodo = Gasto::whereBetween('fecha', [$inicio->toDateString(), $fin->toDateString()]);
        $gastosOperacion = round((float) (clone $gastosPeriodo)->sum('monto'), 2);

        return response()->json([
            'rango' => ['periodo' => $periodo, 'inicio' => $inicio->toDateString(), 'fin' => $fin->toDateString()],
            'resumen' => [
                'ventas' => $totalVentas,
                'cantidad' => $ventas->count(),
                'costoProductos' => $costoProductos,
                'margenBruto' => round($totalVentas - $costoProductos, 2),
                'gastosOperacion' => $gastosOperacion,
                'utilidadOperativa' => round($totalVentas - $costoProductos - $gastosOperacion, 2),
                'margenOperativo' => $totalVentas > 0 ? round(($totalVentas - $costoProductos - $gastosOperacion) / $totalVentas * 100, 2) : null,
                'comprasMateriaPrima' => round((float) Compra::where('tipoTransaccion', 'compra')
                    ->whereBetween('fecha', [$inicio->toDateString(), $fin->toDateString()])->sum('monto'), 2),
            ],
            'porProducto' => $porProducto->values(),
            'porCategoria' => $this->porCategoria($porProducto),
            'porUsuario' => $ventas->groupBy(fn ($v) => $v->usuario?->name ?? 'Sin usuario')
                ->map(fn ($g, $n) => ['nombre' => $n, 'ventas' => $g->count(), 'total' => round($g->sum('total'), 2),
                    'ticket' => round($g->avg('total'), 2)])->sortByDesc('total')->values(),
            'porDiaSemana' => collect(self::DIAS)->map(function ($nombre, $n) use ($ventas) {
                $g = $ventas->filter(fn ($v) => $v->fecha->dayOfWeekIso === $n);
                return ['nombre' => $nombre, 'ventas' => $g->count(), 'total' => round($g->sum('total'), 2)];
            })->values(),
            'porHora' => $this->porHora($ventas),
            'mejoresClientes' => $ventas->groupBy('cliente_id')->map(fn ($g) => [
                'nombre' => $g[0]->cliente?->nombre ?? 'N/A',
                'tipo' => $g[0]->cliente?->tipo_cliente,
                'ventas' => $g->count(),
                'total' => round($g->sum('total'), 2),
                'ticket' => round($g->avg('total'), 2),
                'ultima' => $g->max('fecha')->toDateString(),
            ])->sortByDesc('total')->take(10)->values(),
            'clientesPorRecuperar' => $this->clientesPorRecuperar($hoy, $diasInactivo),
            'sinRotacion' => $this->sinRotacion($kpi, $hoy, $diasSinRotacion),
            'cuentasPorCobrar' => $this->cuentasPorCobrar($hoy),
            'cuentasPorPagar' => $this->cuentasPorPagar($hoy),
            'gastosPorCategoria' => $gastosPeriodo->selectRaw('categoria, SUM(monto) as total, COUNT(*) as cantidad')
                ->groupBy('categoria')->orderByDesc('total')->get()
                ->map(fn ($g) => ['categoria' => $g->categoria, 'total' => round((float) $g->total, 2), 'cantidad' => (int) $g->cantidad]),
            'metas' => ['anio' => $fin->year, 'meses' => MetaController::resumenAnio($fin->year)],
            'vencimientos' => Vencimientos::alertas(30),
            'parametros' => ['diasInactivo' => $diasInactivo, 'diasSinRotacion' => $diasSinRotacion],
        ]);
    }

    /** Unidades, ingresos de línea, costo real (receta + mano de obra) y margen de cada producto vendido. */
    private function porProducto(KPIController $kpi, Carbon $inicio, Carbon $fin)
    {
        return $kpi->lineasVendidas($inicio, $fin)
            ->groupBy('productos.id', 'productos.nombre', 'productos.categoria')
            ->select(
                'productos.id', 'productos.nombre', 'productos.categoria',
                DB::raw('SUM(venta_producto.cantidad) as unidades'),
                DB::raw('SUM(venta_producto.cantidad * COALESCE(venta_producto.precio_unitario, productos.precio) * (1 - venta_producto.descuento_porcentaje / 100)) as ingresos'),
                // Costo real al momento de cada venta (receta + mano de obra guardados en la línea).
                DB::raw('SUM(venta_producto.cantidad * (' . KPIController::COSTO_MATERIA_SQL . ' + ' . KPIController::COSTO_ADICIONAL_SQL . ')) as costo')
            )->get()->map(function ($r) {
                $ingresos = round((float) $r->ingresos, 2);
                $costo = round((float) $r->costo, 2);
                return [
                    'nombre' => $r->nombre, 'categoria' => $r->categoria, 'unidades' => (int) $r->unidades,
                    'ingresos' => $ingresos, 'costo' => $costo, 'margen' => round($ingresos - $costo, 2),
                    'margenPct' => $ingresos > 0 ? round(($ingresos - $costo) / $ingresos * 100, 1) : null,
                ];
            })->sortByDesc('ingresos');
    }

    private function porCategoria($porProducto)
    {
        return $porProducto->groupBy('categoria')->map(function ($g, $cat) {
            $ingresos = round($g->sum('ingresos'), 2);
            $costo = round($g->sum('costo'), 2);
            return [
                'categoria' => $cat, 'unidades' => $g->sum('unidades'), 'ingresos' => $ingresos, 'costo' => $costo,
                'margen' => round($ingresos - $costo, 2),
                'margenPct' => $ingresos > 0 ? round(($ingresos - $costo) / $ingresos * 100, 1) : null,
            ];
        })->sortByDesc('ingresos')->values();
    }

    private function porHora($ventas)
    {
        if ($ventas->isEmpty()) return [];
        // Hora real de la venta; las ventas antiguas sin hora usan la del registro.
        $porHora = $ventas->groupBy(fn ($v) => $v->hora ? (int) substr($v->hora, 0, 2) : $v->created_at->hour);
        return collect(range($porHora->keys()->min(), $porHora->keys()->max()))->map(fn ($h) => [
            'nombre' => sprintf('%02d:00', $h),
            'ventas' => $porHora->get($h, collect())->count(),
            'total' => round($porHora->get($h, collect())->sum('total'), 2),
        ])->values();
    }

    /** Clientes que ya compraron pero llevan más de N días sin hacerlo, los de mayor valor primero. */
    private function clientesPorRecuperar(Carbon $hoy, int $dias)
    {
        $limite = $hoy->copy()->subDays($dias)->toDateString();
        $filas = Venta::validas()->selectRaw('cliente_id, MAX(fecha) as ultima, COUNT(*) as n, SUM(total) as total')
            ->groupBy('cliente_id')->havingRaw('MAX(fecha) < ?', [$limite])->get();
        $clientes = Cliente::whereIn('id', $filas->pluck('cliente_id'))->get()->keyBy('id');

        return $filas->map(fn ($f) => [
            'nombre' => $clientes[$f->cliente_id]->nombre,
            'telefono' => $clientes[$f->cliente_id]->telefono,
            'tipo' => $clientes[$f->cliente_id]->tipo_cliente,
            'preferencias' => $clientes[$f->cliente_id]->preferencias,
            'ultima' => $f->ultima,
            'dias' => (int) Carbon::parse($f->ultima)->diffInDays($hoy),
            'ventas' => (int) $f->n,
            'total' => round((float) $f->total, 2),
        ])->sortByDesc('total')->values();
    }

    /** Productos con existencias que no se han vendido en los últimos N días (dinero parado). */
    private function sinRotacion(KPIController $kpi, Carbon $hoy, int $dias)
    {
        $vendidos = $kpi->lineasVendidas($hoy->copy()->subDays($dias)->startOfDay(), $hoy->copy()->endOfDay())
            ->distinct()->pluck('productos.id');
        $ultimas = $kpi->lineasVendidas(Carbon::create(2000, 1, 1), $hoy->copy()->endOfDay())
            ->groupBy('productos.id')->select('productos.id', DB::raw('MAX(ventas.fecha) as ultima'))->pluck('ultima', 'id');

        return Producto::with('materiasPrimas')->where('cantidadDisponible', '>', 0)->whereNotIn('id', $vendidos)->get()
            ->map(fn ($p) => [
                'nombre' => $p->nombre, 'categoria' => $p->categoria, 'stock' => $p->cantidadDisponible,
                'valor' => round($p->cantidadDisponible * ($p->costoReceta() + $p->costo_adicional), 2),
                'ultima' => $ultimas[$p->id] ?? null,
                'dias' => isset($ultimas[$p->id]) ? (int) Carbon::parse($ultimas[$p->id])->diffInDays($hoy) : null,
            ])->sortByDesc('valor')->values();
    }

    /** Saldos por cliente, por antigüedad desde el vencimiento (o desde la fecha si es sin vencimiento). */
    private function cuentasPorCobrar(Carbon $hoy)
    {
        $porCliente = Venta::validas()->with('cliente:id,nombre,telefono')->withSum('pagos as pagado_suma', 'monto')
            ->get(['id', 'fecha', 'total', 'cliente_id', 'fecha_vencimiento'])
            ->map(function ($v) use ($hoy) {
                $saldo = round($v->total - (float) $v->pagado_suma, 2);
                $vence = $v->fecha_vencimiento ?? $v->fecha;
                $atraso = (int) $vence->diffInDays($hoy, false);
                return ['cliente' => $v->cliente, 'saldo' => $saldo, 'atraso' => $atraso];
            })->filter(fn ($v) => $v['saldo'] > 0.004)->groupBy(fn ($v) => $v['cliente']->id);

        $filas = $porCliente->map(function ($g) {
            $bucket = fn ($min, $max) => round($g->filter(fn ($v) => $v['atraso'] >= $min && $v['atraso'] <= $max)->sum('saldo'), 2);
            return [
                'cliente' => $g[0]['cliente']->nombre, 'telefono' => $g[0]['cliente']->telefono,
                'ventas' => $g->count(), 'total' => round($g->sum('saldo'), 2),
                'corriente' => $bucket(PHP_INT_MIN, 0), 'd1_30' => $bucket(1, 30), 'd31_60' => $bucket(31, 60), 'd60mas' => $bucket(61, PHP_INT_MAX),
            ];
        })->sortByDesc('total')->values();

        return [
            'filas' => $filas,
            'totales' => ['total' => round($filas->sum('total'), 2), 'corriente' => round($filas->sum('corriente'), 2), 'd1_30' => round($filas->sum('d1_30'), 2),
                'd31_60' => round($filas->sum('d31_60'), 2), 'd60mas' => round($filas->sum('d60mas'), 2)],
        ];
    }

    /** Lo que se debe a proveedores: órdenes recibidas sin pagar. */
    private function cuentasPorPagar(Carbon $hoy)
    {
        $filas = OrdenCompra::with('proveedor:id,nombre,dias_credito')->where('estado', 'recibida')->whereNull('pagada_at')->get()
            ->groupBy('proveedor_id')->map(function ($g) use ($hoy) {
                $vence = $g->map(fn ($o) => $o->fecha_recepcion->copy()->addDays($g[0]->proveedor->dias_credito))->min();
                return [
                    'proveedor' => $g[0]->proveedor->nombre, 'ordenes' => $g->count(), 'total' => round($g->sum('total'), 2),
                    'vence' => $vence->toDateString(), 'vencida' => $vence->lt($hoy),
                ];
            })->sortByDesc('total')->values();

        return ['filas' => $filas, 'total' => round($filas->sum('total'), 2)];
    }
}
