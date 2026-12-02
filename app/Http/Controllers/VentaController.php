<?php

namespace App\Http\Controllers;

use App\Models\Venta;
use App\Models\Cliente;
use App\Models\Cupon;
use App\Models\Pago;
use App\Models\Producto;
use App\Models\EstadoVenta;
use App\Support\CalculoVenta;
use App\Rules\FechaRazonable;
use App\Support\Consulta;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class VentaController extends Controller
{
    private const RELACIONES = [
        'cliente:id,nombre,telefono,email,tipo_cliente', 'productos:id,nombre,sku,precio', 'estados:id,nombre',
        'usuario:id,name', 'pagos.usuario:id,name', 'cupon:id,codigo',
    ];

    /** Saldo de una venta en SQL: total menos lo abonado. */
    private const PAGADO_SQL = '(SELECT COALESCE(SUM(pagos.monto), 0) FROM pagos WHERE pagos.venta_id = ventas.id)';
    private const ORDENABLES = ['fecha', 'tipo', 'cliente', 'total', 'pago', 'estado'];

    public function index(Request $request)
    {
        $consulta = $this->consulta($request);

        $ventas = $this->consultar($consulta)->paginate(Consulta::POR_PAGINA)->withQueryString();

        $cupones = Cupon::where('activo', true)->orderBy('codigo')->get()
            ->map(fn (Cupon $c) => $c->toArray() + ['usos' => $c->usos()]);

        return Inertia::render('Modules/Ventas', [
            'ventas' => $ventas,
            'consulta' => $consulta,
            'resumen' => $this->resumen($consulta),
            'clientes' => Cliente::orderBy('nombre')->get(['id', 'nombre', 'tipo_cliente', 'descuento_habitual', 'dias_credito']),
            'productos' => Producto::orderBy('nombre')->get(['id', 'nombre', 'precio', 'cantidadDisponible']),
            'estados' => EstadoVenta::orderBy('id')->get(['id', 'nombre']),
            'estadosAnulados' => Venta::ESTADOS_ANULADOS,
            'cupones' => $cupones,
            'metodosPago' => Pago::METODOS,
            'ventasPorMes' => $this->ventasUltimos12Meses(),
        ]);
    }

    /** Todas las filas que cumplen los filtros (sin paginar) para exportar a Excel o PDF. */
    public function exportar(Request $request)
    {
        return response()->json(
            $this->consultar($this->consulta($request))->limit(Consulta::LIMITE_EXPORTAR)->get()
        );
    }

    /** Parámetros saneados del listado: búsqueda, filtros, orden y página. */
    private function consulta(Request $request): array
    {
        return [
            'search' => Consulta::texto($request, 'search'),
            'cliente_id' => Consulta::id($request, 'cliente_id'),
            'estado_id' => Consulta::id($request, 'estado_id'),
            'tipo' => Consulta::opcion($request, 'tipo', Venta::TIPOS),
            'pago' => Consulta::opcion($request, 'pago', ['Pagada', 'Parcial', 'Sin pagar', 'Vencida']),
            'desde' => Consulta::fecha($request, 'desde'),
            'hasta' => Consulta::fecha($request, 'hasta'),
            'orden' => Consulta::orden($request, self::ORDENABLES, 'fecha'),
            'dir' => Consulta::direccion($request),
            'page' => max(1, (int) $request->input('page', 1)),
        ];
    }

    private function consultar(array $c)
    {
        $consulta = Venta::with(self::RELACIONES);
        $this->filtrar($consulta, $c);

        $dir = $c['dir'];
        match ($c['orden']) {
            'fecha' => $consulta->orderBy('ventas.fecha', $dir),
            'tipo' => $consulta->orderBy('ventas.tipo', $dir),
            'total' => $consulta->orderBy('ventas.total', $dir),
            'cliente' => $consulta->orderByRaw("(SELECT nombre FROM clientes WHERE clientes.id = ventas.cliente_id) {$dir}"),
            'pago' => $consulta->orderByRaw('(ventas.total - ' . self::PAGADO_SQL . ") {$dir}"),
            'estado' => $consulta->orderByRaw(
                "(SELECT e.nombre FROM estados_ventas e JOIN estado_venta_venta ev ON ev.estado_venta_id = e.id WHERE ev.idventa = ventas.id LIMIT 1) {$dir}"
            ),
        };

        return $consulta->orderByDesc('ventas.fecha')->orderByDesc('ventas.id');
    }

    private function filtrar($consulta, array $c): void
    {
        $consulta
            ->when($c['search'] !== '', function ($q) use ($c) {
                $like = Consulta::like($c['search']);
                $q->where(fn ($w) => $w
                    ->whereHas('cliente', fn ($x) => $x->where('nombre', 'like', $like))
                    ->orWhereHas('productos', fn ($x) => $x->where('productos.nombre', 'like', $like)));
            })
            ->when($c['cliente_id'] !== '', fn ($q) => $q->where('ventas.cliente_id', $c['cliente_id']))
            ->when($c['estado_id'] !== '', fn ($q) => $q->whereHas('estados', fn ($x) => $x->where('estados_ventas.id', $c['estado_id'])))
            ->when($c['tipo'] !== '', fn ($q) => $q->where('ventas.tipo', $c['tipo']))
            ->when($c['desde'] !== '', fn ($q) => $q->where('ventas.fecha', '>=', $c['desde']))
            ->when($c['hasta'] !== '', fn ($q) => $q->where('ventas.fecha', '<=', $c['hasta']))
            ->when($c['pago'] !== '', fn ($q) => $this->filtrarPago($q, $c['pago']));
    }

    /** Mismas reglas que el estado de pago de la pantalla: solo ventas válidas (sin cotizaciones ni anuladas). */
    private function filtrarPago($consulta, string $pago): void
    {
        $saldo = '(ventas.total - ' . self::PAGADO_SQL . ')';
        $hoy = Carbon::today()->toDateString();
        $consulta->validas();

        match ($pago) {
            'Pagada' => $consulta->whereRaw("{$saldo} <= 0.004"),
            'Vencida' => $consulta->whereRaw("{$saldo} > 0.004")->where('ventas.fecha_vencimiento', '<', $hoy),
            'Parcial' => $consulta->whereRaw("{$saldo} > 0.004")->whereRaw(self::PAGADO_SQL . ' > 0')
                ->where(fn ($w) => $w->whereNull('ventas.fecha_vencimiento')->orWhere('ventas.fecha_vencimiento', '>=', $hoy)),
            'Sin pagar' => $consulta->whereRaw("{$saldo} > 0.004")->whereRaw(self::PAGADO_SQL . ' = 0')
                ->where(fn ($w) => $w->whereNull('ventas.fecha_vencimiento')->orWhere('ventas.fecha_vencimiento', '>=', $hoy)),
        };
    }

    /** Cartera y totales: la cartera mira todas las ventas; el total, solo lo filtrado. */
    private function resumen(array $c): array
    {
        $hoy = Carbon::today()->toDateString();

        // Una sola pasada uniendo pagos y anuladas (con 30,000 ventas es ~10 veces más rápido que subconsultas por fila).
        $saldoSql = 'v.total - COALESCE(p.s, 0)';
        $cartera = DB::table('ventas AS v')
            ->leftJoinSub(Venta::subconsultaPagos(), 'p', 'p.venta_id', '=', 'v.id')
            ->leftJoinSub(Venta::subconsultaAnuladas(), 'a', 'a.idventa', '=', 'v.id')
            ->where('v.tipo', '!=', 'cotizacion')->whereNull('a.idventa')->whereRaw("{$saldoSql} > 0.004")
            ->selectRaw("COUNT(*) AS cantidad, COALESCE(SUM({$saldoSql}), 0) AS por_cobrar, "
                . "COALESCE(SUM(CASE WHEN v.fecha_vencimiento < ? THEN {$saldoSql} ELSE 0 END), 0) AS vencido", [$hoy])
            ->first();

        $filtradas = Venta::query();
        $this->filtrar($filtradas, $c);

        return [
            'porCobrar' => round((float) $cartera->por_cobrar, 2),
            'cantidad' => (int) $cartera->cantidad,
            'vencido' => round((float) $cartera->vencido, 2),
            'cotizaciones' => Venta::where('tipo', 'cotizacion')->where(fn ($q) => $q->whereNull('valida_hasta')->orWhere('valida_hasta', '>=', $hoy))->count(),
            'encargos' => Venta::validas()->where('tipo', 'encargo')->whereNotNull('fecha_entrega')->where('fecha_entrega', '>=', $hoy)
                ->whereDoesntHave('estados', fn ($q) => $q->where('nombre', 'Completada'))->count(),
            'totalFiltrado' => round((float) $filtradas->validas()->sum('ventas.total'), 2),
        ];
    }

    public function store(Request $request)
    {
        $datos = $this->validar($request);
        $lineas = $this->prepararLineas($request->productos);

        DB::transaction(function () use ($request, $datos, $lineas) {
            $calculo = $this->calcular($datos, $lineas);

            $campos = $this->camposVenta($datos, $calculo);
            $campos['hora'] ??= now()->format('H:i'); // hora real de la venta (editable en el formulario)
            $venta = Venta::create($campos + ['usuario_id' => auth()->id()]);

            if (! $venta->esCotizacion() && ! Venta::estadoEsAnulado($request->estado)) {
                $this->descontarStock($lineas);
            }

            $this->guardarLineas($venta, $lineas);
            $this->sincronizarEstado($venta, $request->estado);
            $this->registrarPagoInicial($venta, $datos);
            $this->sincronizarReembolso($venta);
        });

        return back(302, [], route('ventas.index'))->with('success', $this->mensaje($datos['tipo'], 'creada'));
    }

    public function update(Request $request, Venta $venta)
    {
        $datos = $this->validar($request);
        $lineas = $this->prepararLineas($request->productos);

        if ($datos['tipo'] === 'cotizacion' && $venta->tipo !== 'cotizacion' && $venta->pagos()->exists()) {
            throw ValidationException::withMessages([
                'tipo' => 'No se puede convertir en cotización una venta con pagos registrados. Elimina primero los abonos desde el detalle de la venta.',
            ]);
        }

        DB::transaction(function () use ($request, $venta, $datos, $lineas) {
            // Si la venta tenía stock descontado, se devuelve antes de aplicar las nuevas líneas.
            if ($venta->descuentaStock()) {
                $this->devolverStock($venta);
            }

            if ($datos['tipo'] !== 'cotizacion' && ! Venta::estadoEsAnulado($request->estado)) {
                $this->descontarStock($lineas);
            }

            $calculo = $this->calcular($datos, $lineas, $venta);

            $venta->productos()->detach();
            $this->guardarLineas($venta, $lineas);
            $campos = $this->camposVenta($datos, $calculo);
            if ($campos['hora'] === null) {
                unset($campos['hora']); // sin hora en el formulario se conserva la que ya tenía
            }
            $venta->update($campos);
            $this->sincronizarEstado($venta, $request->estado);
            $this->sincronizarPagos($venta->refresh(), $datos);
            $this->sincronizarReembolso($venta);
        });

        return back(302, [], route('ventas.index'))->with('success', $this->mensaje($datos['tipo'], 'actualizada'));
    }

    public function updateEstado(Request $request, $id)
    {
        $request->validate([
            'estado' => 'required|exists:estados_ventas,id',
        ]);

        $venta = Venta::with('productos')->findOrFail($id);

        if ($venta->esCotizacion()) {
            return response()->json(['error' => 'Una cotización no tiene estado. Conviértela en venta o pedido primero.'], 422);
        }

        try {
            DB::transaction(function () use ($request, $venta) {
                $eraAnulada = $venta->estaAnulada();
                $seraAnulada = Venta::estadoEsAnulado($request->estado);

                if (! $eraAnulada && $seraAnulada) {
                    $this->devolverStock($venta);
                } elseif ($eraAnulada && ! $seraAnulada) {
                    $this->descontarStock($venta->productos->mapWithKeys(fn ($p) => [$p->id => $p->pivot->cantidad])->all());
                }

                $venta->estados()->sync([$request->estado]);
                $this->sincronizarReembolso($venta);
            });
        } catch (ValidationException $e) {
            return response()->json(['error' => collect($e->errors())->flatten()->first()], 422);
        }

        return response()->json([
            'success' => 'Estado de la venta actualizado exitosamente.',
            'venta' => Venta::with(self::RELACIONES)->findOrFail($id),
        ]);
    }

    /**
     * Convierte una cotización en venta o pedido por encargo: descuenta el inventario y la deja "Pendiente".
     */
    public function convertir(Request $request, Venta $venta)
    {
        $request->validate(['tipo' => ['required', Rule::in(['venta', 'encargo'])], 'forzar' => 'nullable|boolean']);

        if (! $venta->esCotizacion()) {
            return back()->with('error', 'Solo se pueden convertir cotizaciones.');
        }

        // Una cotización vencida solo se convierte si se confirma de forma explícita (los precios pueden haber cambiado).
        if ($venta->valida_hasta && $venta->valida_hasta->lt(Carbon::today()) && ! $request->boolean('forzar')) {
            throw ValidationException::withMessages([
                'valida_hasta' => 'La cotización venció el ' . $venta->valida_hasta->format('d/m/Y') . '. Confirma que quieres convertirla con los precios guardados.',
            ]);
        }

        // El cupón se vuelve a validar: pudo vencerse o agotarse después de cotizar.
        if ($venta->cupon_id && ($cupon = $venta->cupon)) {
            $motivo = $cupon->motivoInvalido(round($venta->subtotal - $venta->descuento_monto, 2), $venta->id);
            if ($motivo) {
                throw ValidationException::withMessages([
                    'cupon' => "El cupón {$cupon->codigo} ya no es válido: {$motivo} Edita la cotización para quitarlo o cambiarlo.",
                ]);
            }
        }

        DB::transaction(function () use ($request, $venta) {
            $lineas = $venta->productos()->get()
                ->mapWithKeys(fn ($p) => [$p->id => (int) $p->pivot->cantidad])->all();

            $this->descontarStock($lineas);

            // El costo de lo vendido es el de hoy, no el de cuando se cotizó.
            $catalogo = Producto::with('materiasPrimas')->whereIn('id', array_keys($lineas))->get()->keyBy('id');
            foreach ($catalogo as $id => $producto) {
                $venta->productos()->updateExistingPivot($id, [
                    'costo_materia' => $this->costoMateria($producto),
                    'costo_adicional' => (float) $producto->costo_adicional,
                ]);
            }

            $venta->update([
                'tipo' => $request->tipo,
                'fecha' => Carbon::today()->toDateString(),
                'hora' => now()->format('H:i'),
                'valida_hasta' => null,
            ]);
            $venta->estados()->sync([EstadoVenta::where('nombre', 'Pendiente')->value('id')]);
        });

        return back(302, [], route('ventas.index'))->with('success', 'Cotización convertida. Registra el pago o abono cuando el cliente lo realice.');
    }

    public function storePago(Request $request, Venta $venta)
    {
        if ($venta->esCotizacion() || $venta->estaAnulada()) {
            return back()->with('error', 'No se pueden registrar pagos en una cotización o una venta anulada.');
        }

        $datos = $request->validate([
            'monto' => 'required|numeric|min:0.01|max:99999999',
            'fecha' => ['required', 'date', FechaRazonable::hastaHoy()],
            'metodo' => ['required', Rule::in(Pago::METODOS)],
            'referencia' => 'nullable|string|max:100',
        ]);

        $monto = round((float) $datos['monto'], 2);
        if ($monto > $venta->saldo + 0.001) {
            throw ValidationException::withMessages([
                'monto' => 'El abono no puede superar el saldo pendiente (Q' . number_format($venta->saldo, 2) . ').',
            ]);
        }

        $venta->pagos()->create(['monto' => $monto, 'usuario_id' => auth()->id()] + $datos);

        return back()->with('success', 'Abono registrado.');
    }

    public function destroyPago(Venta $venta, Pago $pago)
    {
        abort_unless($pago->venta_id === $venta->id, 404);

        if ($pago->es_reembolso) {
            return back()->with('error', 'El reembolso lo genera el estado «Reembolsada»; cambia el estado de la venta para deshacerlo.');
        }

        $pago->delete();

        return back()->with('success', 'Abono eliminado.');
    }

    public function destroy(Venta $venta)
    {
        DB::transaction(function () use ($venta) {
            if ($venta->descuentaStock()) {
                $this->devolverStock($venta);
            }

            $venta->productos()->detach();
            $venta->estados()->detach();
            $venta->delete();
        });

        return back(302, [], route('ventas.index'))->with('success', 'Registro eliminado y stock devuelto.');
    }

    private function mensaje(string $tipo, string $accion): string
    {
        return match ($tipo) {
            'cotizacion' => "Cotización {$accion} exitosamente.",
            'encargo' => 'Pedido por encargo ' . ($accion === 'creada' ? 'creado' : 'actualizado') . ' exitosamente.',
            default => "Venta {$accion} exitosamente.",
        };
    }

    private function validar(Request $request): array
    {
        $tipo = $request->input('tipo', 'venta');
        $esCotizacion = $tipo === 'cotizacion';
        $descuentoTipo = $request->input('descuento_tipo', 'porcentaje');

        $datos = $request->validate([
            'tipo' => ['nullable', Rule::in(Venta::TIPOS)],
            'fecha' => ['required', 'date', FechaRazonable::hastaHoy()],
            'hora' => 'nullable|date_format:H:i',
            'cliente_id' => 'required|exists:clientes,id',
            'productos' => 'required|array|min:1',
            'productos.*.id' => 'required|exists:productos,id',
            'productos.*.cantidad' => 'required|integer|min:1|max:100000',
            'productos.*.precio_unitario' => 'nullable|numeric|min:0|max:9999999',
            'productos.*.descuento_porcentaje' => 'nullable|numeric|min:0|max:100',
            'estado' => [$esCotizacion ? 'nullable' : 'required', 'exists:estados_ventas,id'],
            'descuento_tipo' => ['nullable', Rule::in(['porcentaje', 'monto'])],
            'descuento_valor' => ['nullable', 'numeric', 'min:0', $descuentoTipo === 'porcentaje' ? 'max:100' : 'max:9999999'],
            'cupon' => 'nullable|string|max:40',
            'tipo_entrega' => ['required', Rule::in(Venta::TIPOS_ENTREGA)],
            'costo_envio' => 'nullable|numeric|min:0|max:9999999',
            'direccion_entrega' => [Rule::requiredIf($request->input('tipo_entrega') === 'domicilio'), 'nullable', 'string', 'max:500'],
            'fecha_entrega' => [Rule::requiredIf($tipo === 'encargo'), 'nullable', 'date', 'after_or_equal:fecha', FechaRazonable::hasta('+3 years')],
            'forma_pago' => ['required', Rule::in(['contado', 'credito'])],
            'metodo_pago' => ['nullable', Rule::in(Pago::METODOS)],
            'abono_inicial' => 'nullable|numeric|min:0|max:99999999',
            'fecha_vencimiento' => ['nullable', 'date', 'after_or_equal:fecha', FechaRazonable::hasta('+5 years')],
            'valida_hasta' => ['nullable', 'date', 'after_or_equal:fecha', FechaRazonable::hasta('+5 years')],
            'notas' => 'nullable|string|max:1000',
        ], [
            'productos.required' => 'Agrega al menos un producto.',
            'productos.*.id.required' => 'Selecciona el producto en cada línea.',
            'productos.*.cantidad.min' => 'La cantidad debe ser al menos 1.',
            'direccion_entrega.required' => 'Indica la dirección de entrega a domicilio.',
            'fecha_entrega.required' => 'Indica la fecha de entrega del pedido por encargo.',
        ]);

        $datos['tipo'] = $tipo;
        $datos['descuento_tipo'] = $descuentoTipo;
        $datos['descuento_valor'] = round((float) ($datos['descuento_valor'] ?? 0), 2);
        $datos['costo_envio'] = $datos['tipo_entrega'] === 'domicilio' ? round((float) ($datos['costo_envio'] ?? 0), 2) : 0.0;
        $datos['direccion_entrega'] = $datos['tipo_entrega'] === 'domicilio' ? ($datos['direccion_entrega'] ?? null) : null;

        return $datos;
    }

    /**
     * Une líneas repetidas del mismo producto y fija el precio de cada línea:
     * [producto_id => ['cantidad', 'precio_unitario', 'descuento_porcentaje']].
     */
    private function prepararLineas(array $productos): array
    {
        $catalogo = Producto::with('materiasPrimas')->whereIn('id', collect($productos)->pluck('id'))->get()->keyBy('id');
        $lineas = [];

        foreach ($productos as $p) {
            $id = (int) $p['id'];
            if (isset($lineas[$id])) {
                $lineas[$id]['cantidad'] += (int) $p['cantidad'];
                continue;
            }
            $lineas[$id] = [
                'cantidad' => (int) $p['cantidad'],
                'precio_unitario' => round((float) ($p['precio_unitario'] ?? $catalogo[$id]->precio), 2),
                'descuento_porcentaje' => round((float) ($p['descuento_porcentaje'] ?? 0), 2),
                // Costo de la línea al momento de la venta (receta y mano de obra): no cambia si después suben los insumos.
                'costo_materia' => $this->costoMateria($catalogo[$id]),
                'costo_adicional' => round((float) $catalogo[$id]->costo_adicional, 2),
            ];
        }

        return $lineas;
    }

    private function costoMateria(Producto $producto): float
    {
        return round((float) $producto->materiasPrimas->sum(fn ($mp) => $mp->pivot->cantidad_por_unidad * $mp->costoUnitario), 4);
    }

    /**
     * Totales de la venta; valida el cupón contra la base ya descontada.
     */
    private function calcular(array $datos, array $lineas, ?Venta $actual = null): array
    {
        $cupon = null;

        if (! empty($datos['cupon'])) {
            $cupon = Cupon::whereRaw('LOWER(codigo) = ?', [mb_strtolower(trim($datos['cupon']))])->first();
            if (! $cupon) {
                throw ValidationException::withMessages(['cupon' => 'El cupón no existe.']);
            }

            $sinCupon = CalculoVenta::calcular($lineas, $datos['descuento_tipo'], $datos['descuento_valor'], null, 0);
            $base = $sinCupon['subtotal'] - $sinCupon['descuento_monto'];

            // Al editar una venta que ya usa este cupón no se vuelve a exigir vigencia ni usos.
            $yaLoUsaba = $actual && $actual->cupon_id === $cupon->id;
            if (! $yaLoUsaba && ($motivo = $cupon->motivoInvalido($base, $actual?->id))) {
                throw ValidationException::withMessages(['cupon' => $motivo]);
            }
        }

        $calculo = CalculoVenta::calcular($lineas, $datos['descuento_tipo'], $datos['descuento_valor'], $cupon, $datos['costo_envio']);
        $calculo['cupon_id'] = $cupon?->id;

        if ($calculo['subtotal'] > 99999999.99 || $calculo['total'] > 99999999.99) {
            throw ValidationException::withMessages(['productos' => 'El total de la venta no puede superar Q99,999,999.99. Revisa cantidades y precios.']);
        }

        return $calculo;
    }

    private function camposVenta(array $datos, array $calculo): array
    {
        $esCotizacion = $datos['tipo'] === 'cotizacion';

        return [
            'tipo' => $datos['tipo'],
            'fecha' => $datos['fecha'],
            'hora' => $datos['hora'] ?? null,
            'cliente_id' => $datos['cliente_id'],
            'subtotal' => $calculo['subtotal'],
            'descuento_tipo' => $datos['descuento_tipo'],
            'descuento_valor' => $datos['descuento_valor'],
            'descuento_monto' => $calculo['descuento_monto'],
            'cupon_id' => $calculo['cupon_id'],
            'descuento_cupon' => $calculo['descuento_cupon'],
            'tipo_entrega' => $datos['tipo_entrega'],
            'costo_envio' => $datos['costo_envio'],
            'direccion_entrega' => $datos['direccion_entrega'],
            'fecha_entrega' => $datos['fecha_entrega'] ?? null,
            'forma_pago' => $datos['forma_pago'],
            'fecha_vencimiento' => $this->vencimiento($datos),
            'valida_hasta' => $esCotizacion
                ? ($datos['valida_hasta'] ?? Carbon::parse($datos['fecha'])->addDays(15)->toDateString())
                : null,
            'notas' => $datos['notas'] ?? null,
            'total' => $calculo['total'],
        ];
    }

    /** Solo las ventas a crédito vencen: usa la fecha indicada o los días de crédito del cliente (30 por defecto). */
    private function vencimiento(array $datos): ?string
    {
        if ($datos['tipo'] === 'cotizacion' || $datos['forma_pago'] !== 'credito') {
            return null;
        }

        if (! empty($datos['fecha_vencimiento'])) {
            return Carbon::parse($datos['fecha_vencimiento'])->toDateString();
        }

        $dias = (int) Cliente::whereKey($datos['cliente_id'])->value('dias_credito') ?: 30;

        return Carbon::parse($datos['fecha'])->addDays($dias)->toDateString();
    }

    /**
     * Una venta «Reembolsada» devuelve el dinero cobrado: se registra como un pago negativo para que lo pagado
     * quede en cero. Si la venta sale de ese estado, el reembolso se deshace y los pagos originales vuelven a contar.
     */
    private function sincronizarReembolso(Venta $venta): void
    {
        if ($venta->estados()->where('nombre', 'Reembolsada')->exists()) {
            $neto = round((float) $venta->pagos()->sum('monto'), 2);
            if ($neto > 0.004) {
                $ultimo = $venta->pagos()->where('es_reembolso', false)->latest('id')->first();
                $venta->pagos()->create([
                    'monto' => -$neto,
                    'fecha' => Carbon::today()->toDateString(),
                    'metodo' => $ultimo?->metodo ?? 'efectivo',
                    'referencia' => 'Reembolso al cliente',
                    'es_reembolso' => true,
                    'usuario_id' => auth()->id(),
                ]);
            }
        } else {
            $venta->pagos()->where('es_reembolso', true)->delete();
        }
    }

    private function sincronizarEstado(Venta $venta, $estadoId): void
    {
        if ($venta->esCotizacion() || ! $estadoId) {
            $venta->estados()->detach();
        } else {
            $venta->estados()->sync([$estadoId]);
        }
    }

    /** Al crear: contado con método = pagada completa; crédito con abono inicial = primer abono. */
    private function registrarPagoInicial(Venta $venta, array $datos): void
    {
        if ($venta->esCotizacion()) {
            return;
        }

        if ($venta->forma_pago === 'contado') {
            if (! empty($datos['metodo_pago']) && $venta->total > 0) {
                $venta->pagos()->create(['monto' => $venta->total, 'fecha' => $venta->fecha, 'metodo' => $datos['metodo_pago'], 'usuario_id' => auth()->id()]);
            }
            return;
        }

        $abono = round((float) ($datos['abono_inicial'] ?? 0), 2);
        if ($abono > $venta->total + 0.001) {
            throw ValidationException::withMessages(['abono_inicial' => 'El abono inicial no puede superar el total (Q' . number_format($venta->total, 2) . ').']);
        }
        if ($abono > 0) {
            $venta->pagos()->create(['monto' => $abono, 'fecha' => $venta->fecha, 'metodo' => $datos['metodo_pago'] ?? 'efectivo', 'usuario_id' => auth()->id()]);
        }
    }

    /** Al editar: contado con método reemplaza los pagos por uno completo; en crédito se respetan los abonos. */
    private function sincronizarPagos(Venta $venta, array $datos): void
    {
        if ($venta->esCotizacion()) {
            $venta->pagos()->delete();
            return;
        }

        if ($venta->forma_pago === 'contado' && ! empty($datos['metodo_pago'])) {
            $venta->pagos()->delete();
            if ($venta->total > 0) {
                $venta->pagos()->create(['monto' => $venta->total, 'fecha' => $venta->fecha, 'metodo' => $datos['metodo_pago'], 'usuario_id' => auth()->id()]);
            }
            return;
        }

        $pagado = round((float) $venta->pagos()->sum('monto'), 2);
        if ($pagado > $venta->total + 0.001) {
            throw ValidationException::withMessages([
                'total' => 'Los abonos registrados (Q' . number_format($pagado, 2) . ') superan el nuevo total. Elimina un abono primero.',
            ]);
        }
    }

    /**
     * @param array $lineas [producto_id => cantidad] o [producto_id => ['cantidad' => ..]]
     */
    private function descontarStock(array $lineas): void
    {
        $cantidades = array_map(fn ($l) => is_array($l) ? $l['cantidad'] : $l, $lineas);
        $productos = Producto::whereIn('id', array_keys($cantidades))->lockForUpdate()->get()->keyBy('id');
        $faltantes = [];

        foreach ($cantidades as $id => $cantidad) {
            $producto = $productos[$id];
            if ($producto->cantidadDisponible < $cantidad) {
                $faltantes[] = "{$producto->nombre} (disponible: {$producto->cantidadDisponible}, pedido: {$cantidad})";
            }
        }

        if ($faltantes) {
            throw ValidationException::withMessages([
                'productos' => 'Stock insuficiente: ' . implode('; ', $faltantes) . '.',
            ]);
        }

        foreach ($cantidades as $id => $cantidad) {
            $productos[$id]->decrement('cantidadDisponible', $cantidad);
        }
    }

    private function devolverStock(Venta $venta): void
    {
        foreach ($venta->productos()->get() as $producto) {
            $producto->increment('cantidadDisponible', $producto->pivot->cantidad);
        }
    }

    /**
     * Asocia las líneas con el precio y el descuento vigentes al momento de la venta.
     */
    private function guardarLineas(Venta $venta, array $lineas): void
    {
        foreach ($lineas as $id => $l) {
            $venta->productos()->attach($id, [
                'cantidad' => $l['cantidad'],
                'precio_unitario' => $l['precio_unitario'],
                'descuento_porcentaje' => $l['descuento_porcentaje'],
                'costo_materia' => $l['costo_materia'],
                'costo_adicional' => $l['costo_adicional'],
            ]);
        }
    }

    private function ventasUltimos12Meses(): array
    {
        $inicio = Carbon::now()->startOfMonth()->subMonths(11);

        $totales = Venta::validas()
            ->where('fecha', '>=', $inicio->toDateString())
            ->selectRaw("DATE_FORMAT(fecha, '%Y-%m') AS periodo, SUM(total) AS total")
            ->groupBy('periodo')
            ->pluck('total', 'periodo')
            ->map(fn ($total) => round((float) $total, 2));

        $serie = [];
        for ($mes = $inicio->copy(); $mes <= Carbon::now(); $mes->addMonth()) {
            $clave = $mes->format('Y-m');
            $serie[] = [
                'periodo' => $clave,
                'etiqueta' => ucfirst($mes->locale('es')->translatedFormat('M Y')),
                'total' => $totales[$clave] ?? 0,
            ];
        }

        return $serie;
    }
}
