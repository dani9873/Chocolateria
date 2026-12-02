<?php

namespace App\Http\Controllers;

use App\Rules\FechaRazonable;
use App\Models\MateriaPrima;
use App\Models\Produccion;
use App\Models\Producto;
use App\Support\Vencimientos;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class ProduccionController extends Controller
{
    public function index()
    {
        return Inertia::render('Modules/Produccion', [
            'producciones' => Produccion::with(['producto:id,nombre', 'usuario:id,name'])
                ->orderByDesc('fecha')->orderByDesc('id')->limit(500)->get(),
            'productos' => Producto::with('materiasPrimas:id,nombre,unidadMedida,cantidadDisponible,costoUnitario')
                ->orderBy('nombre')->get(['id', 'nombre', 'sku', 'cantidadDisponible', 'vida_util_dias']),
            'lotes' => Vencimientos::productos(),
            'lotesMaterias' => Vencimientos::materias(),
        ]);
    }

    /**
     * Registra una producción: descuenta la materia prima de la receta, suma las unidades
     * al inventario del producto y crea el lote (con fecha de vencimiento).
     */
    public function store(Request $request)
    {
        $datos = $request->validate([
            'producto_id' => 'required|exists:productos,id',
            'cantidad' => 'required|integer|min:1|max:1000000',
            'fecha' => ['required', 'date', FechaRazonable::hastaHoy()],
            'lote' => 'nullable|string|max:40',
            'fecha_vencimiento' => ['nullable', 'date', 'after_or_equal:fecha', FechaRazonable::hasta('+20 years')],
            'notas' => 'nullable|string|max:1000',
        ], ['fecha_vencimiento.after_or_equal' => 'El vencimiento no puede ser anterior a la fecha de producción.']);

        $producto = Producto::with('materiasPrimas')->findOrFail($datos['producto_id']);

        if ($producto->materiasPrimas->isEmpty()) {
            throw ValidationException::withMessages([
                'producto_id' => "{$producto->nombre} no tiene receta: agrega sus materias primas en Productos para poder producirlo.",
            ]);
        }

        DB::transaction(function () use ($datos, $producto) {
            $mps = MateriaPrima::whereIn('id', $producto->materiasPrimas->pluck('id'))->lockForUpdate()->get()->keyBy('id');
            $consumo = [];
            $faltantes = [];
            $costo = 0.0;

            foreach ($producto->materiasPrimas as $mp) {
                $necesaria = round($mp->pivot->cantidad_por_unidad * $datos['cantidad'], 3);
                $disponible = $mps[$mp->id]->cantidadDisponible;
                if ($disponible + 0.0001 < $necesaria) {
                    $faltantes[] = "{$mp->nombre} (necesitas {$necesaria} {$mp->unidadMedida}, hay {$disponible})";
                }
                $consumo[] = ['materia_prima_id' => $mp->id, 'cantidad' => $necesaria];
                $costo += $necesaria * $mp->costoUnitario;
            }

            if ($faltantes) {
                throw ValidationException::withMessages(['cantidad' => 'Materia prima insuficiente: ' . implode('; ', $faltantes) . '.']);
            }

            foreach ($consumo as $c) {
                $mps[$c['materia_prima_id']]->decrement('cantidadDisponible', $c['cantidad']);
            }
            $producto->increment('cantidadDisponible', $datos['cantidad']);

            $vence = $datos['fecha_vencimiento']
                ?? ($producto->vida_util_dias ? \Illuminate\Support\Carbon::parse($datos['fecha'])->addDays($producto->vida_util_dias)->toDateString() : null);

            Produccion::create([
                'producto_id' => $producto->id,
                'cantidad' => $datos['cantidad'],
                'fecha' => $datos['fecha'],
                'lote' => ($datos['lote'] ?? null) ?: $this->codigoLote($producto, $datos['fecha']),
                'fecha_vencimiento' => $vence,
                'costo_materia' => round($costo, 2),
                'consumo' => $consumo,
                'notas' => $datos['notas'] ?? null,
                'usuario_id' => auth()->id(),
            ]);
        });

        return redirect()->route('produccion.index')->with('success', 'Producción registrada: se descontó la materia prima y se sumó el producto al inventario.');
    }

    /** Anula la producción: devuelve la materia prima y resta las unidades (si aún no se vendieron). */
    public function destroy(Produccion $produccion)
    {
        $producto = Producto::findOrFail($produccion->producto_id);

        if ($producto->cantidadDisponible < $produccion->cantidad) {
            return redirect()->route('produccion.index')->with(
                'error',
                "No se puede anular: de este lote ya se vendieron unidades (stock actual de {$producto->nombre}: {$producto->cantidadDisponible}, el lote era de {$produccion->cantidad})."
            );
        }

        DB::transaction(function () use ($produccion, $producto) {
            $producto->decrement('cantidadDisponible', $produccion->cantidad);
            foreach ($produccion->consumo ?? [] as $c) {
                MateriaPrima::whereKey($c['materia_prima_id'])->increment('cantidadDisponible', $c['cantidad']);
            }
            $produccion->delete();
        });

        return redirect()->route('produccion.index')->with('success', 'Producción anulada y materia prima devuelta al inventario.');
    }

    private function codigoLote(Producto $producto, string $fecha): string
    {
        $base = 'L' . date('ymd', strtotime($fecha)) . '-' . str_pad((string) $producto->id, 2, '0', STR_PAD_LEFT);
        $n = Produccion::where('producto_id', $producto->id)->where('fecha', $fecha)->count();

        return $n ? "{$base}-" . ($n + 1) : $base;
    }
}
