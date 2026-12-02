<?php

namespace App\Http\Controllers;

use App\Rules\FechaRazonable;
use App\Models\Compra;
use App\Models\MateriaPrima;
use App\Models\User;
use App\Support\Consulta;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class CompraController extends Controller
{
    private const CATEGORIAS_BASE = ['Materia prima', 'Empaque', 'Inventario', 'Insumos', 'Otros'];

    private const ORDENABLES = ['fecha', 'tipoTransaccion', 'materia', 'cantidad', 'monto', 'categoria', 'proveedor', 'usuario'];

    public function index(Request $request)
    {
        $consulta = $this->consulta($request);

        $categorias = collect(self::CATEGORIAS_BASE)
            ->merge(Compra::distinct()->pluck('categoria'))
            ->filter()
            ->unique()
            ->values();

        return Inertia::render('Modules/Compras', [
            'compras' => $this->consultar($consulta)->paginate(Consulta::POR_PAGINA)->withQueryString(),
            'consulta' => $consulta,
            'resumen' => $this->resumen($consulta),
            'materiasPrimas' => MateriaPrima::orderBy('nombre')->get(['id', 'nombre', 'unidadMedida', 'costoUnitario', 'cantidadDisponible']),
            'usuarios' => User::orderBy('name')->get(['id', 'name']),
            'proveedores' => \App\Models\Proveedor::where('activo', true)->orderBy('nombre')->get(['id', 'nombre']),
            'categorias' => $categorias,
        ]);
    }

    public function exportar(Request $request)
    {
        return response()->json($this->consultar($this->consulta($request))->limit(Consulta::LIMITE_EXPORTAR)->get());
    }

    private function consulta(Request $request): array
    {
        return [
            'search' => Consulta::texto($request, 'search'),
            'usuario_id' => Consulta::id($request, 'usuario_id'),
            'categoria' => Consulta::texto($request, 'categoria'),
            'tipoTransaccion' => Consulta::opcion($request, 'tipoTransaccion', ['compra', 'ajuste']),
            'desde' => Consulta::fecha($request, 'desde'),
            'hasta' => Consulta::fecha($request, 'hasta'),
            'orden' => Consulta::orden($request, self::ORDENABLES, 'fecha'),
            'dir' => Consulta::direccion($request),
            'page' => max(1, (int) $request->input('page', 1)),
        ];
    }

    private function filtrar($q, array $c)
    {
        return $q
            ->when($c['search'] !== '', function ($q) use ($c) {
                $like = Consulta::like($c['search']);
                $q->where(fn ($w) => $w->where('descripcion', 'like', $like)
                    ->orWhereHas('materiaPrima', fn ($x) => $x->where('nombre', 'like', $like))
                    ->orWhereHas('usuario', fn ($x) => $x->where('name', 'like', $like))
                    ->orWhereHas('proveedor', fn ($x) => $x->where('nombre', 'like', $like)));
            })
            ->when($c['usuario_id'] !== '', fn ($q) => $q->where('usuario_id', $c['usuario_id']))
            ->when($c['categoria'] !== '', fn ($q) => $q->where('categoria', $c['categoria']))
            ->when($c['tipoTransaccion'] !== '', fn ($q) => $q->where('tipoTransaccion', $c['tipoTransaccion']))
            ->when($c['desde'] !== '', fn ($q) => $q->where('fecha', '>=', $c['desde']))
            ->when($c['hasta'] !== '', fn ($q) => $q->where('fecha', '<=', $c['hasta']));
    }

    private function consultar(array $c)
    {
        $q = $this->filtrar(Compra::with(['usuario:id,name', 'materiaPrima:id,nombre,unidadMedida', 'proveedor:id,nombre']), $c);
        $dir = $c['dir'];

        match ($c['orden']) {
            'materia' => $q->orderByRaw("(SELECT nombre FROM materia_primas WHERE materia_primas.id = compras.materia_prima_id) {$dir}"),
            'proveedor' => $q->orderByRaw("(SELECT nombre FROM proveedores WHERE proveedores.id = compras.proveedor_id) IS NULL")
                ->orderByRaw("(SELECT nombre FROM proveedores WHERE proveedores.id = compras.proveedor_id) {$dir}"),
            'usuario' => $q->orderByRaw("(SELECT name FROM users WHERE users.id = compras.usuario_id) {$dir}"),
            default => $q->orderBy($c['orden'], $dir),
        };

        return $q->orderByDesc('fecha')->orderByDesc('id');
    }

    /** Total en compras (sin ajustes) y compras por mes, sobre lo filtrado. */
    private function resumen(array $c): array
    {
        $compras = $this->filtrar(Compra::query(), $c)->where('tipoTransaccion', 'compra');

        return [
            'total' => round((float) (clone $compras)->sum('monto'), 2),
            'porMes' => (clone $compras)->selectRaw("DATE_FORMAT(fecha, '%Y-%m') AS periodo, SUM(monto) AS total")
                ->groupBy('periodo')->orderBy('periodo')->get()
                ->map(fn ($r) => ['periodo' => $r->periodo, 'total' => round((float) $r->total, 2)]),
        ];
    }

    public function store(Request $request)
    {
        $validated = $this->validar($request);

        DB::transaction(function () use ($validated) {
            $this->moverInventario($validated['materia_prima_id'], $validated['cantidad']);
            Compra::create($validated);
        });

        return back(302, [], route('compras.index'))->with('success', 'Compra registrada exitosamente.');
    }

    public function update(Request $request, Compra $compra)
    {
        $validated = $this->validar($request);

        // La compra de una orden recibida debe coincidir con la orden: cantidad, materia y monto no se cambian aquí.
        if ($compra->orden_compra_id && (
            (int) $validated['materia_prima_id'] !== $compra->materia_prima_id
            || abs((float) $validated['cantidad'] - $compra->cantidad) > 0.0001
            || abs((float) $validated['monto'] - $compra->monto) > 0.004
        )) {
            throw ValidationException::withMessages([
                'cantidad' => 'Esta compra viene de la orden ' . ($compra->orden?->numero ?? '') . ': no se pueden cambiar su materia prima, cantidad ni monto. Registra un ajuste de inventario para corregir diferencias.',
            ]);
        }

        DB::transaction(function () use ($compra, $validated) {
            // Revierte el efecto anterior (puede ser otra materia prima) y aplica el nuevo.
            $this->moverInventario($compra->materia_prima_id, -$compra->cantidad);
            $this->moverInventario($validated['materia_prima_id'], $validated['cantidad']);
            $compra->update($validated);
        });

        return back(302, [], route('compras.index'))->with('success', 'Compra actualizada exitosamente.');
    }

    public function destroy(Compra $compra)
    {
        if ($compra->orden_compra_id) {
            return back(302, [], route('compras.index'))->with(
                'error',
                'Esta compra pertenece a la orden ' . ($compra->orden?->numero ?? '') . ' y no se puede eliminar por separado.'
            );
        }

        try {
            DB::transaction(function () use ($compra) {
                $this->moverInventario($compra->materia_prima_id, -$compra->cantidad);
                $compra->delete();
            });
        } catch (ValidationException $e) {
            return back(302, [], route('compras.index'))->with(
                'error',
                'No se puede eliminar: ' . collect($e->errors())->flatten()->first()
            );
        }

        return back(302, [], route('compras.index'))->with('success', 'Compra eliminada y su cantidad descontada del inventario.');
    }

    private function validar(Request $request): array
    {
        return $request->validate([
            'tipoTransaccion' => 'required|in:compra,ajuste',
            'monto' => 'required|numeric|min:0|max:99999999',
            'descripcion' => 'required|string|max:255',
            'fecha' => ['required', 'date', FechaRazonable::hastaHoy()],
            'categoria' => 'required|string|max:255',
            'usuario_id' => 'required|exists:users,id',
            'materia_prima_id' => 'required|exists:materia_primas,id',
            'proveedor_id' => 'nullable|exists:proveedores,id',
            'fecha_vencimiento' => ['nullable', 'date', 'after_or_equal:fecha', FechaRazonable::hasta('+20 years')],
            // Una compra siempre suma; un ajuste puede ser negativo (merma) pero no cero.
            'cantidad' => $request->input('tipoTransaccion') === 'ajuste'
                ? 'required|numeric|not_in:0|min:-99999999|max:99999999'
                : 'required|numeric|gt:0|max:99999999',
        ], [
            'cantidad.gt' => 'La cantidad de una compra debe ser mayor que 0.',
            'cantidad.not_in' => 'La cantidad del ajuste no puede ser 0.',
        ]);
    }

    /**
     * Suma (o resta, si es negativa) una cantidad al inventario de la materia prima.
     */
    private function moverInventario($materiaPrimaId, $cantidad): void
    {
        $materiaPrima = MateriaPrima::lockForUpdate()->findOrFail($materiaPrimaId);
        $nuevaCantidad = round($materiaPrima->cantidadDisponible + (float) $cantidad, 2);

        if ($nuevaCantidad < 0) {
            throw ValidationException::withMessages([
                'cantidad' => "El inventario de {$materiaPrima->nombre} quedaría negativo "
                    . "(disponible: {$materiaPrima->cantidadDisponible} {$materiaPrima->unidadMedida}).",
            ]);
        }

        $materiaPrima->cantidadDisponible = $nuevaCantidad;
        $materiaPrima->save();
    }
}
