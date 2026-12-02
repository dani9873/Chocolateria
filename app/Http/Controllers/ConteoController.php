<?php

namespace App\Http\Controllers;

use App\Rules\FechaRazonable;
use App\Models\Compra;
use App\Models\Conteo;
use App\Models\MateriaPrima;
use App\Models\Producto;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

class ConteoController extends Controller
{
    public function index()
    {
        return Inertia::render('Modules/Conteos', [
            'conteos' => Conteo::with(['items', 'usuario:id,name'])->orderByDesc('fecha')->orderByDesc('id')->get(),
        ]);
    }

    /** Crea un conteo (borrador) con una foto del inventario actual del sistema. */
    public function store(Request $request)
    {
        $datos = $request->validate([
            'tipo' => ['required', Rule::in(['producto', 'materia_prima'])],
            'fecha' => ['required', 'date', FechaRazonable::hastaHoy()],
            'notas' => 'nullable|string|max:1000',
        ]);

        DB::transaction(function () use ($datos) {
            $conteo = Conteo::create($datos + ['usuario_id' => auth()->id()]);

            if ($datos['tipo'] === 'producto') {
                $filas = Producto::with('materiasPrimas')->orderBy('nombre')->get()->map(fn ($p) => [
                    'item_id' => $p->id, 'item_nombre' => $p->nombre, 'unidad' => 'unidad',
                    'cantidad_sistema' => $p->cantidadDisponible,
                    'valor_unitario' => round($p->costoReceta() + $p->costo_adicional, 2),
                ]);
            } else {
                $filas = MateriaPrima::orderBy('nombre')->get()->map(fn ($m) => [
                    'item_id' => $m->id, 'item_nombre' => $m->nombre, 'unidad' => $m->unidadMedida,
                    'cantidad_sistema' => $m->cantidadDisponible, 'valor_unitario' => $m->costoUnitario,
                ]);
            }

            $conteo->items()->createMany($filas->all());
        });

        return redirect()->route('conteos.index')->with('success', 'Conteo creado. Ingresa las cantidades contadas físicamente.');
    }

    /** Guarda las cantidades contadas (sin tocar el inventario todavía). */
    public function guardar(Request $request, Conteo $conteo)
    {
        if ($conteo->estado !== 'borrador') {
            return back()->with('error', 'Este conteo ya fue aplicado.');
        }

        $datos = $request->validate([
            'items' => 'required|array',
            'items.*.id' => 'required|integer',
            'items.*.cantidad_contada' => 'nullable|numeric|min:0|max:99999999',
        ]);

        foreach ($datos['items'] as $i) {
            $conteo->items()->whereKey($i['id'])->update(['cantidad_contada' => $i['cantidad_contada'] ?? null]);
        }

        return redirect()->route('conteos.index')->with('success', 'Conteo guardado.');
    }

    /**
     * Aplica las diferencias al inventario. Se suma la diferencia (contado − sistema al momento del conteo)
     * al stock actual, así las ventas hechas durante el conteo no se pierden.
     */
    public function aplicar(Conteo $conteo)
    {
        if ($conteo->estado !== 'borrador') {
            return back()->with('error', 'Este conteo ya fue aplicado.');
        }

        DB::transaction(function () use ($conteo) {
            foreach ($conteo->items()->whereNotNull('cantidad_contada')->get() as $item) {
                $diferencia = round($item->cantidad_contada - $item->cantidad_sistema, 2);
                if ($diferencia == 0) continue;

                if ($conteo->tipo === 'producto') {
                    $p = Producto::lockForUpdate()->find($item->item_id);
                    if ($p) $p->update(['cantidadDisponible' => max(0, (int) round($p->cantidadDisponible + $diferencia))]);
                } else {
                    $m = MateriaPrima::lockForUpdate()->find($item->item_id);
                    if (! $m) continue;
                    $nuevo = max(0, round($m->cantidadDisponible + $diferencia, 2));
                    $aplicado = round($nuevo - $m->cantidadDisponible, 2); // lo que realmente cambió (nunca deja negativo)
                    $m->update(['cantidadDisponible' => $nuevo]);
                    if ($aplicado == 0) continue;
                    // Queda registrado como ajuste en Compras, por la cantidad realmente aplicada.
                    Compra::create([
                        'tipoTransaccion' => 'ajuste',
                        'monto' => round(abs($aplicado) * $m->costoUnitario, 2),
                        'descripcion' => "Conteo físico #{$conteo->id}",
                        'fecha' => $conteo->fecha->toDateString(),
                        'categoria' => 'Inventario',
                        'usuario_id' => auth()->id(),
                        'materia_prima_id' => $m->id,
                        'cantidad' => $aplicado,
                    ]);
                }
            }
            $conteo->update(['estado' => 'aplicado', 'aplicado_at' => now()]);
        });

        return redirect()->route('conteos.index')->with('success', 'Conteo aplicado: el inventario quedó igual a lo contado.');
    }

    public function destroy(Conteo $conteo)
    {
        if ($conteo->estado !== 'borrador') {
            return back()->with('error', 'Un conteo aplicado se conserva como historial.');
        }
        $conteo->delete();

        return redirect()->route('conteos.index')->with('success', 'Conteo eliminado.');
    }
}
