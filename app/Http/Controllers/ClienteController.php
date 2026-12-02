<?php

namespace App\Http\Controllers;

use App\Models\Cliente;
use App\Models\Venta;
use App\Support\Consulta;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

class ClienteController extends Controller
{
    private const ORDENABLES = ['nombre', 'tipo_cliente', 'telefono', 'cumple', 'ventas_count', 'total_comprado', 'saldo_pendiente'];

    public function index(Request $request)
    {
        $consulta = $this->consulta($request);

        return Inertia::render('Modules/Clientes', [
            'clientes' => $this->consultar($consulta)->paginate(Consulta::POR_PAGINA)->withQueryString()->through(fn ($c) => $this->numerico($c)),
            'consulta' => $consulta,
            'tipos' => Cliente::TIPOS,
            'cumpleaneros' => $this->cumpleaneros(),
            'saldoTotal' => round((float) DB::query()->fromSub($this->estadisticas(), 'st')->sum('saldo_pendiente'), 2),
        ]);
    }

    /** Todas las filas que cumplen los filtros (sin paginar) para exportar. */
    public function exportar(Request $request)
    {
        return response()->json($this->consultar($this->consulta($request))->limit(Consulta::LIMITE_EXPORTAR)->get()->map(fn ($c) => $this->numerico($c)));
    }

    /** Los agregados de SQL llegan como texto: se convierten a número. */
    private function numerico(Cliente $c): Cliente
    {
        $c->ventas_count = (int) $c->ventas_count;
        $c->total_comprado = round((float) $c->total_comprado, 2);
        $c->saldo_pendiente = round((float) $c->saldo_pendiente, 2);

        return $c;
    }

    private function consulta(Request $request): array
    {
        return [
            'search' => Consulta::texto($request, 'search'),
            'tipo_cliente' => Consulta::opcion($request, 'tipo_cliente', Cliente::TIPOS),
            'solo_saldo' => $request->boolean('solo_saldo'),
            'desde' => Consulta::fecha($request, 'desde'),
            'hasta' => Consulta::fecha($request, 'hasta'),
            'orden' => Consulta::orden($request, self::ORDENABLES, 'nombre'),
            'dir' => Consulta::direccion($request, 'asc'),
            'page' => max(1, (int) $request->input('page', 1)),
        ];
    }

    /**
     * Ventas, total comprado, última compra y saldo de cada cliente en una sola pasada.
     * «Válida» = ni cotización ni cancelada/reembolsada; las ventas se cuentan aunque estén anuladas, las cotizaciones no.
     */
    private function estadisticas()
    {
        $valida = "(v.tipo != 'cotizacion' AND a.idventa IS NULL)";

        return DB::table('ventas AS v')
            ->leftJoinSub(Venta::subconsultaPagos(), 'p', 'p.venta_id', '=', 'v.id')
            ->leftJoinSub(Venta::subconsultaAnuladas(), 'a', 'a.idventa', '=', 'v.id')
            ->selectRaw("v.cliente_id, SUM(v.tipo != 'cotizacion') AS ventas_count, "
                . "SUM(CASE WHEN {$valida} THEN v.total ELSE 0 END) AS total_comprado, "
                . "MAX(CASE WHEN {$valida} THEN v.fecha END) AS ultima_compra, "
                . "SUM(CASE WHEN {$valida} THEN GREATEST(0, v.total - COALESCE(p.s, 0)) ELSE 0 END) AS saldo_pendiente")
            ->groupBy('v.cliente_id');
    }

    private function consultar(array $c)
    {
        $q = Cliente::query()
            ->leftJoinSub($this->estadisticas(), 'st', 'st.cliente_id', '=', 'clientes.id')
            ->select('clientes.*')
            ->selectRaw('COALESCE(st.ventas_count, 0) AS ventas_count, COALESCE(st.total_comprado, 0) AS total_comprado, '
                . 'st.ultima_compra, COALESCE(st.saldo_pendiente, 0) AS saldo_pendiente')
            ->when($c['search'] !== '', function ($q) use ($c) {
                $like = Consulta::like($c['search']);
                $q->where(fn ($w) => $w->where('nombre', 'like', $like)->orWhere('email', 'like', $like)
                    ->orWhere('telefono', 'like', $like)->orWhere('preferencias', 'like', $like));
            })
            ->when($c['tipo_cliente'] !== '', fn ($q) => $q->where('tipo_cliente', $c['tipo_cliente']))
            ->when($c['solo_saldo'], fn ($q) => $q->where('st.saldo_pendiente', '>', 0.004))
            ->when($c['desde'] !== '', fn ($q) => $q->whereDate('created_at', '>=', $c['desde']))
            ->when($c['hasta'] !== '', fn ($q) => $q->whereDate('created_at', '<=', $c['hasta']));

        $dir = $c['dir'];
        if ($c['orden'] === 'cumple') {
            // Días que faltan para el próximo cumpleaños; quienes no tienen fecha, al final.
            $q->orderByRaw('fecha_nacimiento IS NULL')
                ->orderByRaw("MOD(DAYOFYEAR(fecha_nacimiento) - DAYOFYEAR(?) + 366, 366) {$dir}", [Carbon::today()->toDateString()]);
        } else {
            $q->orderBy(in_array($c['orden'], ['ventas_count', 'total_comprado', 'saldo_pendiente']) ? $c['orden'] : "clientes.{$c['orden']}", $dir);
        }

        return $q->orderBy('clientes.id');
    }

    /** Cumpleaños de los próximos 30 días (lista corta, no depende de la página). */
    private function cumpleaneros(): array
    {
        $hoy = Carbon::today();

        return Cliente::whereNotNull('fecha_nacimiento')->get(['id', 'nombre', 'fecha_nacimiento'])
            ->map(function ($c) use ($hoy) {
                $proximo = $c->fecha_nacimiento->copy()->year($hoy->year);
                if ($proximo->lt($hoy)) $proximo->addYear();
                return ['id' => $c->id, 'nombre' => $c->nombre, 'fecha_nacimiento' => $c->fecha_nacimiento->toDateString(), 'dias' => (int) $hoy->diffInDays($proximo)];
            })
            ->filter(fn ($c) => $c['dias'] <= 30)->sortBy('dias')->values()->all();
    }

    public function store(Request $request)
    {
        $validated = $this->normalizar($request->validate($this->rules()));
        Cliente::create($validated);

        return back(302, [], route('clientes'))->with('success', 'Cliente creado exitosamente.');
    }

    public function update(Request $request, $id)
    {
        $cliente = Cliente::findOrFail($id);
        $validated = $this->normalizar($request->validate($this->rules($cliente->id)));
        $cliente->update($validated);

        return back(302, [], route('clientes'))->with('success', 'Cliente actualizado exitosamente.');
    }

    public function destroy($id)
    {
        $cliente = Cliente::withCount('ventas')->findOrFail($id);

        // La tabla ventas borra en cascada: eliminar al cliente borraría su historial de ventas.
        if ($cliente->ventas_count > 0) {
            return back(302, [], route('clientes'))->with(
                'error',
                "No se puede eliminar a {$cliente->nombre}: tiene {$cliente->ventas_count} venta(s) registrada(s)."
            );
        }

        $cliente->delete();

        return back(302, [], route('clientes'))->with('success', 'Cliente eliminado exitosamente.');
    }

    /** Los números vacíos se guardan como 0 y los textos vacíos como null. */
    private function normalizar(array $datos): array
    {
        $datos['descuento_habitual'] = $datos['descuento_habitual'] ?? 0;
        $datos['dias_credito'] = $datos['dias_credito'] ?? 0;
        return $datos;
    }

    private function rules($ignoreId = null): array
    {
        return [
            'nombre' => 'required|string|max:255',
            'email' => ['nullable', 'string', 'email', 'max:255', Rule::unique('clientes', 'email')->ignore($ignoreId)],
            'telefono' => 'required|string|max:20',
            'tipo_cliente' => ['required', Rule::in(Cliente::TIPOS)],
            'fecha_nacimiento' => 'nullable|date|before_or_equal:today|after:1900-01-01',
            'preferencias' => 'nullable|string|max:1000',
            'notas' => 'nullable|string|max:2000',
            'descuento_habitual' => 'nullable|numeric|min:0|max:100',
            'dias_credito' => 'nullable|integer|min:0|max:365',
        ];
    }
}
