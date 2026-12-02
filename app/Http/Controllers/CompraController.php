<?php

namespace App\Http\Controllers;

use App\Models\Compra;
use App\Models\MateriaPrima;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class CompraController extends Controller
{
    private const CATEGORIAS_BASE = ['Materia prima', 'Empaque', 'Inventario', 'Insumos', 'Otros'];

    public function index()
    {
        $compras = Compra::with(['usuario:id,name', 'materiaPrima:id,nombre,unidadMedida', 'proveedor:id,nombre'])
            ->orderByDesc('fecha')
            ->orderByDesc('id')
            ->get();

        $categorias = collect(self::CATEGORIAS_BASE)
            ->merge(Compra::distinct()->pluck('categoria'))
            ->filter()
            ->unique()
            ->values();

        return Inertia::render('Modules/Compras', [
            'compras' => $compras,
            'materiasPrimas' => MateriaPrima::orderBy('nombre')->get(['id', 'nombre', 'unidadMedida', 'costoUnitario', 'cantidadDisponible']),
            'usuarios' => User::orderBy('name')->get(['id', 'name']),
            'proveedores' => \App\Models\Proveedor::where('activo', true)->orderBy('nombre')->get(['id', 'nombre']),
            'categorias' => $categorias,
        ]);
    }

    public function store(Request $request)
    {
        $validated = $this->validar($request);

        DB::transaction(function () use ($validated) {
            $this->moverInventario($validated['materia_prima_id'], $validated['cantidad']);
            Compra::create($validated);
        });

        return redirect()->route('compras.index')->with('success', 'Compra registrada exitosamente.');
    }

    public function update(Request $request, Compra $compra)
    {
        $validated = $this->validar($request);

        DB::transaction(function () use ($compra, $validated) {
            // Revierte el efecto anterior (puede ser otra materia prima) y aplica el nuevo.
            $this->moverInventario($compra->materia_prima_id, -$compra->cantidad);
            $this->moverInventario($validated['materia_prima_id'], $validated['cantidad']);
            $compra->update($validated);
        });

        return redirect()->route('compras.index')->with('success', 'Compra actualizada exitosamente.');
    }

    public function destroy(Compra $compra)
    {
        try {
            DB::transaction(function () use ($compra) {
                $this->moverInventario($compra->materia_prima_id, -$compra->cantidad);
                $compra->delete();
            });
        } catch (ValidationException $e) {
            return redirect()->route('compras.index')->with(
                'error',
                'No se puede eliminar: ' . collect($e->errors())->flatten()->first()
            );
        }

        return redirect()->route('compras.index')->with('success', 'Compra eliminada y su cantidad descontada del inventario.');
    }

    private function validar(Request $request): array
    {
        return $request->validate([
            'tipoTransaccion' => 'required|in:compra,ajuste',
            'monto' => 'required|numeric|min:0',
            'descripcion' => 'required|string|max:255',
            'fecha' => 'required|date',
            'categoria' => 'required|string|max:255',
            'usuario_id' => 'required|exists:users,id',
            'materia_prima_id' => 'required|exists:materia_primas,id',
            'proveedor_id' => 'nullable|exists:proveedores,id',
            'fecha_vencimiento' => 'nullable|date|after_or_equal:fecha',
            // Una compra siempre suma; un ajuste puede ser negativo (merma) pero no cero.
            'cantidad' => $request->input('tipoTransaccion') === 'ajuste'
                ? 'required|numeric|not_in:0'
                : 'required|numeric|gt:0',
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
