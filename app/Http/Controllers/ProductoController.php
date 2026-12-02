<?php

namespace App\Http\Controllers;

use App\Models\Producto;
use App\Models\MateriaPrima;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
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
        $validated = $this->datos($request);
        Producto::create($validated);

        return redirect()->route('productos')->with('success', 'Producto creado exitosamente.');
    }

    public function update(Request $request, $id)
    {
        $producto = Producto::findOrFail($id);
        $validated = $this->datos($request, $producto);
        $producto->update($validated);

        return redirect()->route('productos')->with('success', 'Producto actualizado exitosamente.');
    }

    public function destroy($id)
    {
        $producto = Producto::withCount(['ventas', 'producciones'])->findOrFail($id);

        // La producción y los lotes se borrarían en cascada: se perdería el historial de lotes y vencimientos.
        if ($producto->producciones_count > 0) {
            return redirect()->route('productos')->with(
                'error',
                "No se puede eliminar {$producto->nombre}: tiene {$producto->producciones_count} producción(es) registrada(s). Déjalo sin existencias en lugar de eliminarlo."
            );
        }

        // venta_producto borra en cascada: las ventas quedarían sin su detalle de productos.
        if ($producto->ventas_count > 0) {
            return redirect()->route('productos')->with(
                'error',
                "No se puede eliminar {$producto->nombre}: aparece en {$producto->ventas_count} venta(s)."
            );
        }

        if ($producto->imagen) Storage::disk('public')->delete($producto->imagen);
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

    /** Valida y arma los datos; guarda o reemplaza la imagen en storage/app/public/productos. */
    private function datos(Request $request, ?Producto $producto = null): array
    {
        $validated = $request->validate([
            'nombre' => 'required|string|max:255',
            'sku' => ['nullable', 'string', 'max:40', Rule::unique('productos', 'sku')->ignore($producto?->id)],
            'codigo_barras' => 'nullable|string|max:40',
            'categoria' => 'required|string|max:255',
            'precio' => 'required|numeric|min:0|max:99999999',
            'costo_adicional' => 'nullable|numeric|min:0|max:99999999',
            'vida_util_dias' => 'nullable|integer|min:1|max:3650',
            'stock_minimo' => 'required|integer|min:0|max:100000000',
            'cantidadDisponible' => [$producto ? 'nullable' : 'required', 'integer', 'min:0', 'max:100000000'],
            'imagen' => 'nullable|image|mimes:jpg,jpeg,png,webp|max:2048',
        ], [
            'imagen.image' => 'El archivo debe ser una imagen (JPG, PNG o WEBP).',
            'imagen.max' => 'La imagen no puede pesar más de 2 MB.',
            'sku.unique' => 'Ya existe un producto con ese SKU.',
        ]);

        $validated['costo_adicional'] = $validated['costo_adicional'] ?? 0;

        // Las existencias solo se fijan al crear el producto; después cambian con producción, ventas, conteos físicos.
        if ($producto) {
            unset($validated['cantidadDisponible']);
        }
        unset($validated['imagen']);

        if ($request->hasFile('imagen')) {
            if ($producto?->imagen) Storage::disk('public')->delete($producto->imagen);
            $validated['imagen'] = $request->file('imagen')->store('productos', 'public');
        } elseif ($producto && $request->boolean('quitar_imagen')) {
            if ($producto->imagen) Storage::disk('public')->delete($producto->imagen);
            $validated['imagen'] = null;
        }

        return $validated;
    }
}
