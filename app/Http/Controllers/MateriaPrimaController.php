<?php

namespace App\Http\Controllers;

use App\Models\MateriaPrima;
use App\Models\Producto;
use App\Models\Compra;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

class MateriaPrimaController extends Controller
{
    public function index()
    {
        $materiasPrimas = MateriaPrima::with(['productos'])->withCount('compras')->orderBy('nombre')->get();
        $productos = Producto::orderBy('nombre')->get();

        return Inertia::render('Modules/MateriasPrimas', [
            'materiasPrimas' => $materiasPrimas,
            'productos' => $productos,
        ]);
    }

    public function store(Request $request)
    {
        $validated = $request->validate($this->rules(true));
        MateriaPrima::create($validated);

        return redirect()->route('materiasPrimas.index')->with('success', 'Materia prima creada exitosamente.');
    }

    public function update(Request $request, $id)
    {
        $validated = $request->validate($this->rules(false));
        // Las existencias no se editan aquí: usa «Ajustar inventario» (queda registrado) o un conteo físico.
        unset($validated['cantidadDisponible']);
        MateriaPrima::findOrFail($id)->update($validated);

        return redirect()->route('materiasPrimas.index')->with('success', 'Materia prima actualizada exitosamente.');
    }

    public function destroy($id)
    {
        $materiaPrima = MateriaPrima::withCount(['compras', 'productos'])->findOrFail($id);

        if ($materiaPrima->productos_count > 0) {
            return redirect()->route('materiasPrimas.index')->with(
                'error',
                "No se puede eliminar {$materiaPrima->nombre}: forma parte de la receta de {$materiaPrima->productos_count} producto(s). Quítala de esas recetas primero."
            );
        }

        if (\App\Models\OrdenCompraItem::where('materia_prima_id', $materiaPrima->id)->exists()) {
            return redirect()->route('materiasPrimas.index')->with(
                'error',
                "No se puede eliminar {$materiaPrima->nombre}: aparece en órdenes de compra."
            );
        }

        // compras borra en cascada: se perdería el historial de gastos del dashboard.
        if ($materiaPrima->compras_count > 0) {
            return redirect()->route('materiasPrimas.index')->with(
                'error',
                "No se puede eliminar {$materiaPrima->nombre}: tiene {$materiaPrima->compras_count} compra(s) o ajuste(s) registrados."
            );
        }

        $materiaPrima->delete();

        return redirect()->route('materiasPrimas.index')->with('success', 'Materia prima eliminada exitosamente.');
    }

    public function updateInventory(Request $request)
    {
        $validated = $request->validate([
            'materia_prima_id' => 'required|exists:materia_primas,id',
            'cantidad' => 'required|numeric|gt:0|max:99999999',
            'tipo' => 'required|in:incremento,decremento',
        ]);

        DB::transaction(function () use ($validated) {
            $materiaPrima = MateriaPrima::lockForUpdate()->findOrFail($validated['materia_prima_id']);
            $anterior = $materiaPrima->cantidadDisponible;

            if ($validated['tipo'] === 'incremento') {
                $materiaPrima->cantidadDisponible = $anterior + $validated['cantidad'];
            } else {
                $materiaPrima->cantidadDisponible = max(0, $anterior - $validated['cantidad']);
            }
            $materiaPrima->save();

            // Se guarda el cambio real (con signo) para que eliminar el ajuste lo revierta exactamente.
            $delta = round($materiaPrima->cantidadDisponible - $anterior, 2);

            Compra::create([
                'tipoTransaccion' => 'ajuste',
                'monto' => abs($delta) * $materiaPrima->costoUnitario,
                'descripcion' => "Ajuste de inventario: {$validated['tipo']} de " . abs($delta) . " {$materiaPrima->unidadMedida}",
                'fecha' => now()->toDateString(),
                'categoria' => 'Inventario',
                'usuario_id' => Auth::id(),
                'materia_prima_id' => $materiaPrima->id,
                'cantidad' => $delta,
            ]);
        });

        return redirect()->route('materiasPrimas.index')->with('success', 'Inventario actualizado exitosamente.');
    }

    /**
     * Historial de precios pagados por una materia prima, con resumen por proveedor.
     */
    public function historialPrecios(MateriaPrima $materiaPrima)
    {
        $compras = Compra::with('proveedor:id,nombre')
            ->where('materia_prima_id', $materiaPrima->id)
            ->where('tipoTransaccion', 'compra')->where('cantidad', '>', 0)
            ->orderBy('fecha')->orderBy('id')->get();

        $historial = $compras->map(fn ($c) => [
            'fecha' => $c->fecha->toDateString(),
            'proveedor' => $c->proveedor?->nombre ?? 'Sin proveedor',
            'cantidad' => $c->cantidad,
            'precio' => round($c->monto / $c->cantidad, 2),
        ]);

        $porProveedor = $historial->groupBy('proveedor')->map(fn ($g, $nombre) => [
            'proveedor' => $nombre,
            'compras' => $g->count(),
            'ultimo' => $g->last()['precio'],
            'promedio' => round($g->avg('precio'), 2),
            'minimo' => $g->min('precio'),
            'maximo' => $g->max('precio'),
        ])->sortBy('ultimo')->values();

        return response()->json([
            'materia' => $materiaPrima->only('id', 'nombre', 'unidadMedida', 'costoUnitario'),
            'historial' => $historial,
            'proveedores' => $porProveedor,
        ]);
    }

    public function addProductRelation(Request $request)
    {
        $validated = $request->validate([
            'materia_prima_id' => 'required|exists:materia_primas,id',
            'producto_id' => 'required|exists:productos,id',
            'cantidad_por_unidad' => 'required|numeric|gt:0',
        ]);

        MateriaPrima::findOrFail($validated['materia_prima_id'])->productos()->syncWithoutDetaching([
            $validated['producto_id'] => ['cantidad_por_unidad' => $validated['cantidad_por_unidad']],
        ]);

        return redirect()->route('materiasPrimas.index')->with('success', 'Relación con producto guardada.');
    }

    public function removeProductRelation(MateriaPrima $materiaPrima, Producto $producto)
    {
        $materiaPrima->productos()->detach($producto->id);

        return redirect()->route('materiasPrimas.index')->with('success', 'Relación con producto eliminada.');
    }

    private function rules(bool $creando): array
    {
        return [
            'nombre' => 'required|string|max:255',
            'cantidadDisponible' => [$creando ? 'required' : 'nullable', 'numeric', 'min:0', 'max:99999999'],
            'unidadMedida' => 'required|string|max:50',
            'costoUnitario' => 'required|numeric|min:0|max:99999999',
            'stock_minimo' => 'required|numeric|min:0|max:99999999',
        ];
    }
}
