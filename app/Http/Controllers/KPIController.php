<?php

namespace App\Http\Controllers;

use App\Models\Cliente;
use App\Models\Compra;
use App\Models\MateriaPrima;
use App\Models\Producto;
use App\Models\Gasto;
use App\Models\Venta;
use App\Support\Vencimientos;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * KPIs del dashboard.
 *
 * Convención: cuando un indicador no se puede calcular (por ejemplo, un porcentaje sin base
 * de comparación) se devuelve null, y el dashboard lo muestra como "Sin datos" en lugar de un 0
 * o un 100% engañoso. Las ventas canceladas o reembolsadas nunca cuentan como ingreso.
 */
class KPIController extends Controller
{
    /**
     * Costo de materia prima de UNA unidad vendida: el guardado en la línea al vender (para que un alza posterior
     * de insumos no cambie el margen de meses pasados) y, si la línea no lo tiene, el costo actual de la receta.
     */
    public const COSTO_MATERIA_SQL = 'COALESCE(venta_producto.costo_materia, (SELECT SUM(pm.cantidad_por_unidad * mp.costoUnitario)
        FROM producto_materia_prima pm JOIN materia_primas mp ON mp.id = pm.idmateriaPrima
        WHERE pm.idProducto = venta_producto.idProducto), 0)';

    /** Mano de obra y gastos de UNA unidad vendida (guardados en la línea, o el valor actual del producto). */
    public const COSTO_ADICIONAL_SQL = 'COALESCE(venta_producto.costo_adicional, productos.costo_adicional, 0)';

    public function getKPIData(Request $request)
    {
        $request->validate([
            'periodo' => 'nullable|in:diario,semanal,mensual,anual,personalizado',
            'fecha_inicio' => 'nullable|date',
            'fecha_fin' => 'nullable|date|after_or_equal:fecha_inicio',
        ], [
            'fecha_fin.after_or_equal' => 'La fecha fin debe ser igual o posterior a la fecha inicio.',
        ]);

        [$inicio, $fin, $periodo] = $this->resolverRango($request);
        $dias = (int) $inicio->diffInDays($fin) + 1;
        [$inicioAnterior, $finAnterior] = $this->rangoAnterior($inicio, $fin, $periodo, $dias);

        $ventasPeriodo = $this->ventasValidas($inicio, $fin)->get(['id', 'fecha', 'total', 'cliente_id', 'usuario_id']);
        $totalVentas = round($ventasPeriodo->sum('total'), 2);
        $cantidadVentas = $ventasPeriodo->count();
        $totalAnterior = round($this->ventasValidas($inicioAnterior, $finAnterior)->sum('total'), 2);

        $costoMateriaPrima = $this->costoMateriaPrima($inicio, $fin);
        $clientes = $this->kpisClientes($ventasPeriodo, $inicio, $fin, $dias);

        // Mano de obra y gastos por unidad de lo vendido, y gastos de operación (alquiler, sueldos, luz...).
        $costoAdicional = round((float) $this->lineasVendidas($inicio, $fin)
            ->sum(DB::raw('venta_producto.cantidad * ' . self::COSTO_ADICIONAL_SQL)), 2);
        $gastosOperacion = round((float) Gasto::whereBetween('fecha', [$inicio->toDateString(), $fin->toDateString()])->sum('monto'), 2);
        $utilidadOperativa = round($totalVentas - $costoMateriaPrima['costo'] - $costoAdicional - $gastosOperacion, 2);

        return response()->json([
            'rango' => [
                'periodo' => $periodo,
                'inicio' => $inicio->toDateString(),
                'fin' => $fin->toDateString(),
                'dias' => $dias,
                'inicioAnterior' => $inicioAnterior->toDateString(),
                'finAnterior' => $finAnterior->toDateString(),
            ],
            'resumen' => [
                'hayVentasRegistradas' => Venta::exists(),
                'totalClientes' => Cliente::count(),
                'totalProductos' => Producto::count(),
            ],
            'ventas' => [
                'total' => $totalVentas,
                'cantidad' => $cantidadVentas,
                'totalAnterior' => $totalAnterior,
                'crecimiento' => $totalAnterior > 0
                    ? round(($totalVentas - $totalAnterior) / $totalAnterior * 100, 2)
                    : null,
                'ticketPromedio' => $cantidadVentas > 0 ? round($totalVentas / $cantidadVentas, 2) : null,
            ],
            'productosMasVendidos' => $this->productosMasVendidos($inicio, $fin),
            'estadosVentas' => $this->distribucionEstados($inicio, $fin),
            'clientes' => $clientes,
            'inventario' => $this->kpisInventario($costoMateriaPrima['costo'] + $costoAdicional),
            'finanzas' => [
                'cuentasPorCobrar' => $this->cuentasPorCobrar(),
                'costoAdicional' => $costoAdicional,
                'gastosOperacion' => $gastosOperacion,
                'utilidadOperativa' => $utilidadOperativa,
                'margenOperativo' => $totalVentas > 0 ? round($utilidadOperativa / $totalVentas * 100, 2) : null,
                'ingresosBrutos' => $totalVentas,
                'costoMateriaPrima' => $costoMateriaPrima['costo'],
                'productosSinReceta' => $costoMateriaPrima['productosSinReceta'],
                'ingresosNetos' => round($totalVentas - $costoMateriaPrima['costo'], 2),
                'margen' => $totalVentas > 0
                    ? round(($totalVentas - $costoMateriaPrima['costo']) / $totalVentas * 100, 2)
                    : null,
                'gastosMateriaPrima' => round(
                    Compra::where('tipoTransaccion', 'compra')
                        ->whereBetween('fecha', [$inicio, $fin])
                        ->sum('monto'),
                    2
                ),
            ],
            'meta' => \App\Http\Controllers\MetaController::avanceMesActual(),
            'eficiencia' => [
                'tiempoProcesamientoHoras' => $this->tiempoProcesamientoVentas($inicio, $fin),
                'tiempoReposicionDias' => $this->tiempoReposicion($inicio, $fin),
                'ventasPorUsuario' => $cantidadVentas > 0
                    ? round($cantidadVentas / $ventasPeriodo->pluck('usuario_id')->unique()->count(), 2)
                    : null,
            ],
            'serie' => $this->serieVentas($ventasPeriodo, $inicio, $fin, $dias),
        ]);
    }

    /**
     * Fechas explícitas tienen prioridad; si no, el rango sale del período elegido.
     */
    public function resolverRango(Request $request): array
    {
        $hoy = Carbon::now();

        if ($request->filled('fecha_inicio') && $request->filled('fecha_fin')) {
            return [
                Carbon::parse($request->fecha_inicio)->startOfDay(),
                Carbon::parse($request->fecha_fin)->endOfDay(),
                'personalizado',
            ];
        }

        $periodo = $request->input('periodo', 'mensual');
        $inicio = match ($periodo) {
            'diario' => $hoy->copy()->startOfDay(),
            'semanal' => $hoy->copy()->subDays(6)->startOfDay(),
            'anual' => $hoy->copy()->startOfYear(),
            default => $hoy->copy()->startOfMonth(),
        };

        return [$inicio, $hoy->copy()->endOfDay(), $periodo === 'personalizado' ? 'mensual' : $periodo];
    }

    /**
     * Período de comparación. "Este mes" y "Este año" se comparan contra el mismo tramo
     * del mes/año anterior (1–15 nov vs. 1–15 dic); los demás, contra los días inmediatamente previos.
     */
    private function rangoAnterior(Carbon $inicio, Carbon $fin, string $periodo, int $dias): array
    {
        if ($periodo === 'mensual') {
            return [$inicio->copy()->subMonthNoOverflow(), $fin->copy()->subMonthNoOverflow()];
        }
        if ($periodo === 'anual') {
            return [$inicio->copy()->subYearNoOverflow(), $fin->copy()->subYearNoOverflow()];
        }

        $finAnterior = $inicio->copy()->subDay()->endOfDay();
        return [$finAnterior->copy()->subDays($dias - 1)->startOfDay(), $finAnterior];
    }

    private function ventasValidas(Carbon $inicio, Carbon $fin)
    {
        return Venta::validas()->whereBetween('fecha', [$inicio->toDateString(), $fin->toDateString()]);
    }

    /**
     * Subconsulta reutilizable con los ids de ventas canceladas/reembolsadas.
     */
    private function idsVentasAnuladas()
    {
        return DB::table('estado_venta_venta')
            ->join('estados_ventas', 'estados_ventas.id', '=', 'estado_venta_venta.estado_venta_id')
            ->whereIn('estados_ventas.nombre', Venta::ESTADOS_ANULADOS)
            ->select('estado_venta_venta.idventa');
    }

    public function lineasVendidas(Carbon $inicio, Carbon $fin)
    {
        return DB::table('venta_producto')
            ->join('ventas', 'ventas.id', '=', 'venta_producto.idventa')
            ->join('productos', 'productos.id', '=', 'venta_producto.idProducto')
            ->whereBetween('ventas.fecha', [$inicio->toDateString(), $fin->toDateString()])
            ->where('ventas.tipo', '!=', 'cotizacion')
            ->whereNotIn('ventas.id', $this->idsVentasAnuladas());
    }

    private function productosMasVendidos(Carbon $inicio, Carbon $fin)
    {
        return $this->lineasVendidas($inicio, $fin)
            ->groupBy('productos.id', 'productos.nombre')
            ->select(
                'productos.nombre',
                DB::raw('SUM(venta_producto.cantidad) as cantidad'),
                DB::raw('SUM(venta_producto.cantidad * COALESCE(venta_producto.precio_unitario, productos.precio) * (1 - venta_producto.descuento_porcentaje / 100)) as ingresos')
            )
            ->orderByDesc('cantidad')
            ->limit(5)
            ->get()
            ->map(fn ($p) => [
                'nombre' => $p->nombre,
                'cantidad' => (int) $p->cantidad,
                'ingresos' => round((float) $p->ingresos, 2),
            ]);
    }

    private function distribucionEstados(Carbon $inicio, Carbon $fin)
    {
        return Venta::with('estados:id,nombre')
            ->where('tipo', '!=', 'cotizacion')
            ->whereBetween('fecha', [$inicio->toDateString(), $fin->toDateString()])
            ->get(['id'])
            ->groupBy(fn ($v) => optional($v->estados->first())->nombre ?? 'Sin estado')
            ->map(fn ($grupo, $nombre) => ['nombre' => $nombre, 'cantidad' => $grupo->count()])
            ->values();
    }

    private function kpisClientes($ventasPeriodo, Carbon $inicio, Carbon $fin, int $dias): array
    {
        $totalClientes = Cliente::count();
        $idsActivos = $ventasPeriodo->pluck('cliente_id')->unique();
        $activos = $idsActivos->count();

        $idsAnteriores = Venta::validas()
            ->where('fecha', '<', $inicio->toDateString())
            ->distinct()
            ->pluck('cliente_id');

        return [
            'total' => $totalClientes,
            'activos' => $activos,
            'inactivos' => max(0, $totalClientes - $activos),
            'nuevos' => Cliente::whereBetween('created_at', [$inicio, $fin])->count(),
            // Cada cuántos días compra, en promedio, un cliente activo.
            'frecuenciaCompraDias' => $activos > 0
                ? round($dias / ($ventasPeriodo->count() / $activos), 1)
                : null,
            // De los clientes que ya habían comprado antes, qué % volvió a comprar en el período.
            'retencion' => $idsAnteriores->count() > 0
                ? round($idsAnteriores->intersect($idsActivos)->count() / $idsAnteriores->count() * 100, 2)
                : null,
        ];
    }

    private function kpisInventario(float $costoVendido): array
    {
        // El inventario se valora a COSTO: productos terminados (receta + mano de obra) y materias primas.
        $valorProductos = (float) Producto::with('materiasPrimas')->get()
            ->sum(fn ($p) => $p->cantidadDisponible * ($p->costoReceta() + $p->costo_adicional));
        $valorMaterias = (float) MateriaPrima::sum(DB::raw('cantidadDisponible * costoUnitario'));
        $valorInventario = $valorProductos + $valorMaterias;
        $unidadesEnStock = (int) Producto::sum('cantidadDisponible');

        $hace30 = Carbon::now()->subDays(29)->startOfDay();
        $unidadesVendidas30 = (int) $this->lineasVendidas($hace30, Carbon::now()->endOfDay())
            ->sum('venta_producto.cantidad');

        $productosStockBajo = Producto::whereColumn('cantidadDisponible', '<=', 'stock_minimo')
            ->orderBy('cantidadDisponible')
            ->get(['id', 'nombre', 'cantidadDisponible', 'stock_minimo']);

        $materiasStockBajo = MateriaPrima::where('stock_minimo', '>', 0)
            ->whereColumn('cantidadDisponible', '<=', 'stock_minimo')
            ->orderBy('cantidadDisponible')
            ->get(['id', 'nombre', 'cantidadDisponible', 'stock_minimo', 'unidadMedida']);

        return [
            'valorInventario' => round($valorInventario, 2),
            'valorProductos' => round($valorProductos, 2),
            'valorMaterias' => round($valorMaterias, 2),
            'unidadesEnStock' => $unidadesEnStock,
            // Rotación: costo de lo vendido en el período ÷ valor del inventario a costo.
            'rotacion' => $valorInventario > 0 ? round($costoVendido / $valorInventario, 2) : null,
            // Con el ritmo de venta de los últimos 30 días, cuántos días alcanza el stock.
            'diasInventarioRestante' => $unidadesVendidas30 > 0
                ? (int) floor($unidadesEnStock / ($unidadesVendidas30 / 30))
                : null,
            'alertasStockBajo' => $productosStockBajo->count() + $materiasStockBajo->count(),
            'alertasVencimiento' => Vencimientos::alertas(),
            'productosStockBajo' => $productosStockBajo,
            'materiasStockBajo' => $materiasStockBajo,
        ];
    }

    /**
     * Costo de materia prima de lo vendido, según la receta de cada producto.
     */
    private function costoMateriaPrima(Carbon $inicio, Carbon $fin): array
    {
        $costo = (float) $this->lineasVendidas($inicio, $fin)
            ->sum(DB::raw('venta_producto.cantidad * ' . self::COSTO_MATERIA_SQL));

        // Productos vendidos sin receta: su costo cuenta como 0 y el margen sale inflado.
        $sinReceta = $this->lineasVendidas($inicio, $fin)
            ->whereNotExists(function ($q) {
                $q->select(DB::raw(1))
                    ->from('producto_materia_prima')
                    ->whereColumn('producto_materia_prima.idProducto', 'productos.id');
            })
            ->distinct()
            ->pluck('productos.nombre');

        return ['costo' => round($costo, 2), 'productosSinReceta' => $sinReceta];
    }

    /**
     * Saldo pendiente de todas las ventas válidas (a la fecha de hoy) y cuánto de eso ya venció.
     */
    private function cuentasPorCobrar(): array
    {
        $hoy = Carbon::today()->toDateString();
        $pendientes = Venta::validas()
            ->withSum('pagos as pagado_suma', 'monto')
            ->get(['id', 'total', 'fecha_vencimiento'])
            ->map(fn ($v) => ['saldo' => round($v->total - (float) $v->pagado_suma, 2), 'vence' => $v->fecha_vencimiento?->toDateString()])
            ->filter(fn ($v) => $v['saldo'] > 0.004);

        return [
            'total' => round($pendientes->sum('saldo'), 2),
            'vencido' => round($pendientes->filter(fn ($v) => $v['vence'] && $v['vence'] < $hoy)->sum('saldo'), 2),
            'ventas' => $pendientes->count(),
        ];
    }

    private function tiempoProcesamientoVentas(Carbon $inicio, Carbon $fin): ?float
    {
        $horas = DB::table('estado_venta_venta')
            ->join('ventas', 'ventas.id', '=', 'estado_venta_venta.idventa')
            ->join('estados_ventas', 'estados_ventas.id', '=', 'estado_venta_venta.estado_venta_id')
            ->where('estados_ventas.nombre', 'Completada')
            ->whereBetween('ventas.fecha', [$inicio->toDateString(), $fin->toDateString()])
            ->avg(DB::raw('TIMESTAMPDIFF(MINUTE, ventas.created_at, estado_venta_venta.created_at) / 60'));

        return $horas === null ? null : round((float) $horas, 2);
    }

    /**
     * Días promedio entre compras consecutivas de una misma materia prima.
     */
    private function tiempoReposicion(Carbon $inicio, Carbon $fin): ?float
    {
        $intervalos = Compra::where('tipoTransaccion', 'compra')
            ->whereBetween('fecha', [$inicio, $fin])
            ->orderBy('fecha')
            ->get(['materia_prima_id', 'fecha'])
            ->groupBy('materia_prima_id')
            ->flatMap(function ($compras) {
                $fechas = $compras->pluck('fecha')->values();
                return $fechas->slice(1)->map(fn ($f, $i) => $fechas[$i - 1]->diffInDays($f));
            });

        return $intervalos->isEmpty() ? null : round($intervalos->avg(), 1);
    }

    /**
     * Serie para el gráfico: por día en rangos cortos, por mes en rangos largos.
     * Incluye los días/meses sin ventas con 0 para que la línea no salte huecos.
     */
    private function serieVentas($ventasPeriodo, Carbon $inicio, Carbon $fin, int $dias): array
    {
        $porDia = $dias <= 62;
        $formato = $porDia ? 'Y-m-d' : 'Y-m';

        $agrupado = $ventasPeriodo->groupBy(fn ($v) => $v->fecha->format($formato));

        $puntos = [];
        $cursor = $inicio->copy()->startOfDay();
        if (! $porDia) {
            $cursor->startOfMonth();
        }

        while ($cursor <= $fin) {
            $clave = $cursor->format($formato);
            $grupo = $agrupado->get($clave, collect());
            $puntos[] = [
                'clave' => $clave,
                'etiqueta' => $porDia
                    ? $cursor->locale('es')->translatedFormat('d M')
                    : ucfirst($cursor->locale('es')->translatedFormat('M Y')),
                'total' => round($grupo->sum('total'), 2),
                'cantidad' => $grupo->count(),
            ];
            $porDia ? $cursor->addDay() : $cursor->addMonth();
        }

        return ['granularidad' => $porDia ? 'dia' : 'mes', 'puntos' => $puntos];
    }
}
