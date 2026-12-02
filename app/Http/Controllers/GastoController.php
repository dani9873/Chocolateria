<?php

namespace App\Http\Controllers;

use App\Rules\FechaRazonable;
use App\Models\Gasto;
use App\Models\Proveedor;
use App\Support\Consulta;
use Illuminate\Http\Request;
use Inertia\Inertia;

class GastoController extends Controller
{
    private const ORDENABLES = ['fecha', 'categoria', 'descripcion', 'proveedor', 'monto', 'usuario'];

    public function index(Request $request)
    {
        $consulta = $this->consulta($request);
        $categorias = collect(Gasto::CATEGORIAS)->merge(Gasto::distinct()->pluck('categoria'))->unique()->values();

        return Inertia::render('Modules/Gastos', [
            'gastos' => $this->consultar($consulta)->paginate(Consulta::POR_PAGINA)->withQueryString(),
            'consulta' => $consulta,
            'total' => round((float) $this->filtrar(Gasto::query(), $consulta)->sum('monto'), 2),
            'proveedores' => Proveedor::where('activo', true)->orderBy('nombre')->get(['id', 'nombre']),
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
            'categoria' => Consulta::texto($request, 'categoria'),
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
                $q->where(fn ($w) => $w->where('descripcion', 'like', $like)->orWhere('categoria', 'like', $like)
                    ->orWhereHas('proveedor', fn ($x) => $x->where('nombre', 'like', $like)));
            })
            ->when($c['categoria'] !== '', fn ($q) => $q->where('categoria', $c['categoria']))
            ->when($c['desde'] !== '', fn ($q) => $q->where('fecha', '>=', $c['desde']))
            ->when($c['hasta'] !== '', fn ($q) => $q->where('fecha', '<=', $c['hasta']));
    }

    private function consultar(array $c)
    {
        $q = $this->filtrar(Gasto::with(['proveedor:id,nombre', 'usuario:id,name']), $c);
        $dir = $c['dir'];

        match ($c['orden']) {
            'proveedor' => $q->orderByRaw("(SELECT nombre FROM proveedores WHERE proveedores.id = gastos.proveedor_id) {$dir}"),
            'usuario' => $q->orderByRaw("(SELECT name FROM users WHERE users.id = gastos.usuario_id) {$dir}"),
            default => $q->orderBy($c['orden'], $dir),
        };

        return $q->orderByDesc('fecha')->orderByDesc('id');
    }

    public function store(Request $request)
    {
        Gasto::create($this->validar($request) + ['usuario_id' => auth()->id()]);

        return back(302, [], route('gastos.index'))->with('success', 'Gasto registrado exitosamente.');
    }

    public function update(Request $request, Gasto $gasto)
    {
        $gasto->update($this->validar($request));

        return back(302, [], route('gastos.index'))->with('success', 'Gasto actualizado exitosamente.');
    }

    public function destroy(Gasto $gasto)
    {
        $gasto->delete();

        return back(302, [], route('gastos.index'))->with('success', 'Gasto eliminado exitosamente.');
    }

    private function validar(Request $request): array
    {
        return $request->validate([
            'fecha' => ['required', 'date', FechaRazonable::hastaHoy()],
            'categoria' => 'required|string|max:60',
            'descripcion' => 'required|string|max:255',
            'monto' => 'required|numeric|gt:0|max:99999999',
            'proveedor_id' => 'nullable|exists:proveedores,id',
        ]);
    }
}
