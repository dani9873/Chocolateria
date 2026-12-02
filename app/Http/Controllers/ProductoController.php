<?php

namespace App\Http\Controllers;

use App\Models\Producto;
use App\Models\MateriaPrima;
use Illuminate\Http\Request;
use Inertia\Inertia;

class ProductoController extends Controller
{
    public function index()
    {
        $productos = Producto::with(['materiasPrimas'])->withCount('ventas')->orderBy('nombre')->get();
        $materiasPrimas = MateriaPrima::orderBy('nombre')->get();

        return Inertia::render('Modules/Productos', [
            'productos' => $productos,
            'materiasPrimas' => $materiasPrimas,
        ]);
    }

    public function store(Request $request)
    {
        $validated = $request->validate($this->rules());
        Producto::create($validated);

        return redirect()->route('productos')->with('success', 'Producto creado exitosamente.');
    }

    public function update(Request $request, $id)
    {
        $validated = $request->validate($this->rules());
        Producto::findOrFail($id)->update($validated);

        return redirect()->route('productos')->with('success', 'Producto actualizado exitosamente.');
    }

    public function destroy($id)
    {
        $producto = Producto::withCount('ventas')->findOrFail($id);

        // venta_producto borra en cascada: las ventas quedarían sin su detalle de productos.
        if ($producto->ventas_count > 0) {
            return redirect()->route('productos')->with(
                'error',
                "No se puede eliminar {$producto->nombre}: aparece en {$producto->ventas_count} venta(s)."
            );
        }

        $producto->delete();

        return redirect()->route('productos')->with('success', 'Producto eliminado exitosamente.');
    }

    public function agregarMateriaPrima(Request $request)
    {
        $validated = $request->validate([
            'producto_id' => 'required|exists:productos,id',
            'materia_prima_id' => 'required|exists:materia_primas,id',
            'cantidad_por_unidad' => 'required|numeric|gt:0',
        ]);

        $producto = Producto::findOrFail($validated['producto_id']);
        // syncWithoutDetaching evita filas duplicadas si la materia prima ya estaba en la receta (la actualiza).
        $producto->materiasPrimas()->syncWithoutDetaching([
            $validated['materia_prima_id'] => ['cantidad_por_unidad' => $validated['cantidad_por_unidad']],
        ]);

        return redirect()->route('productos')->with('success', 'Materia prima agregada a la receta.');
    }

    public function eliminarMateriaPrima(Producto $producto, MateriaPrima $materiaPrima)
    {
        $producto->materiasPrimas()->detach($materiaPrima->id);

        return redirect()->route('productos')->with('success', 'Materia prima quitada de la receta.');
    }

    private function rules(): array
    {
        return [
            'nombre' => 'required|string|max:255',
            'categoria' => 'required|string|max:255',
            'precio' => 'required|numeric|min:0',
            'stock_minimo' => 'required|integer|min:0',
            'cantidadDisponible' => 'required|integer|min:0',
        ];
    }
}
