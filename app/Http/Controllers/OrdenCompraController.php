<?php

namespace App\Http\Controllers;

use App\Rules\FechaRazonable;
use App\Models\Compra;
use App\Models\MateriaPrima;
use App\Models\OrdenCompra;
use App\Models\Pago;
use App\Models\Proveedor;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class OrdenCompraController extends Controller
{
    public function index()
    {
        return Inertia::render('Modules/OrdenesCompra', [
            'ordenes' => OrdenCompra::with(['proveedor:id,nombre,dias_credito', 'items.materiaPrima:id,nombre,unidadMedida', 'usuario:id,name'])
                ->orderByDesc('fecha')->orderByDesc('id')->get(),
            'proveedores' => Proveedor::where('activo', true)->orderBy('nombre')->get(['id', 'nombre', 'dias_credito']),
            'materiasPrimas' => MateriaPrima::orderBy('nombre')->get(['id', 'nombre', 'unidadMedida', 'costoUnitario']),
            'metodosPago' => Pago::METODOS,
            'siguienteNumero' => OrdenCompra::siguienteNumero(),
        ]);
    }

    public function store(Request $request)
    {
        $datos = $this->validar($request);

        DB::transaction(function () use ($datos) {
            $orden = OrdenCompra::create([
                'numero' => OrdenCompra::siguienteNumero(),
                'usuario_id' => auth()->id(),
                'total' => $this->total($datos['items']),
            ] + collect($datos)->except('items')->all());
            $orden->items()->createMany($datos['items']);
        });

        return redirect()->route('ordenes-compra.index')->with('success', 'Orden de compra creada.');
    }

    public function update(Request $request, OrdenCompra $orden)
    {
        if ($orden->estado !== 'pedida') {
            return back()->with('error', 'Solo se pueden editar órdenes que aún no se reciben.');
        }
        if ($orden->pagada_at) {
            return back()->with('error', 'Esta orden ya fue pagada: su total no se puede cambiar.');
        }
        $datos = $this->validar($request);

        DB::transaction(function () use ($orden, $datos) {
            $orden->update(['total' => $this->total($datos['items'])] + collect($datos)->except('items')->all());
            $orden->items()->delete();
            $orden->items()->createMany($datos['items']);
        });

        return redirect()->route('ordenes-compra.index')->with('success', 'Orden de compra actualizada.');
    }

    /** Recepción: crea una compra por cada línea, suma el inventario y actualiza el costo de la materia prima. */
    public function recibir(Request $request, OrdenCompra $orden)
    {
        if ($orden->estado !== 'pedida') {
            return back()->with('error', 'Esta orden ya fue recibida o cancelada.');
        }
        $datos = $request->validate(['fecha_recepcion' => ['required', 'date', FechaRazonable::hastaHoy()]]);

        DB::transaction(function () use ($orden, $datos) {
            foreach ($orden->items()->with('materiaPrima')->get() as $item) {
                $mp = MateriaPrima::lockForUpdate()->findOrFail($item->materia_prima_id);
                Compra::create([
                    'tipoTransaccion' => 'compra',
                    'monto' => round($item->cantidad * $item->costo_unitario, 2),
                    'descripcion' => "Orden {$orden->numero}",
                    'fecha' => $datos['fecha_recepcion'],
                    'categoria' => $mp->unidadMedida === 'unidad' ? 'Empaque' : 'Materia prima',
                    'usuario_id' => auth()->id(),
                    'materia_prima_id' => $mp->id,
                    'cantidad' => $item->cantidad,
                    'proveedor_id' => $orden->proveedor_id,
                    'orden_compra_id' => $orden->id,
                    'fecha_vencimiento' => $item->fecha_vencimiento,
                ]);
                $mp->cantidadDisponible = round($mp->cantidadDisponible + $item->cantidad, 2);
                $mp->costoUnitario = $item->costo_unitario; // último costo pagado
                $mp->save();
            }
            $orden->update(['estado' => 'recibida', 'fecha_recepcion' => $datos['fecha_recepcion']]);
        });

        return redirect()->route('ordenes-compra.index')->with('success', "Orden {$orden->numero} recibida: inventario y costos actualizados.");
    }

    public function pagar(Request $request, OrdenCompra $orden)
    {
        if ($orden->estado === 'cancelada' || $orden->pagada_at) {
            return back()->with('error', 'Esta orden está cancelada o ya fue pagada.');
        }
        $datos = $request->validate([
            'pagada_at' => ['required', 'date', FechaRazonable::hastaHoy()],
            'metodo_pago' => ['required', Rule::in(Pago::METODOS)],
        ]);

        $orden->update($datos);

        return redirect()->route('ordenes-compra.index')->with('success', "Orden {$orden->numero} marcada como pagada.");
    }

    public function cancelar(OrdenCompra $orden)
    {
        if ($orden->estado !== 'pedida') {
            return back()->with('error', 'Solo se pueden cancelar órdenes que aún no se reciben.');
        }
        if ($orden->pagada_at) {
            return back()->with('error', 'Esta orden ya fue pagada; no se puede cancelar. Recíbela o gestiona la devolución con el proveedor.');
        }
        $orden->update(['estado' => 'cancelada']);

        return redirect()->route('ordenes-compra.index')->with('success', "Orden {$orden->numero} cancelada.");
    }

    public function destroy(OrdenCompra $orden)
    {
        if ($orden->estado === 'recibida') {
            return back()->with('error', 'Una orden recibida ya movió el inventario; no se puede eliminar.');
        }
        $orden->delete();

        return redirect()->route('ordenes-compra.index')->with('success', 'Orden eliminada.');
    }

    private function validar(Request $request): array
    {
        $datos = $request->validate([
            'proveedor_id' => 'required|exists:proveedores,id',
            'fecha' => ['required', 'date', FechaRazonable::hastaHoy()],
            'fecha_esperada' => ['nullable', 'date', 'after_or_equal:fecha', FechaRazonable::hasta('+3 years')],
            'notas' => 'nullable|string|max:1000',
            'items' => 'required|array|min:1',
            'items.*.materia_prima_id' => 'required|exists:materia_primas,id',
            'items.*.cantidad' => 'required|numeric|gt:0|max:9999999',
            'items.*.costo_unitario' => 'required|numeric|min:0|max:9999999',
            'items.*.fecha_vencimiento' => ['nullable', 'date', FechaRazonable::hasta('+20 years')],
        ], [
            'items.required' => 'Agrega al menos una materia prima.',
            'items.*.materia_prima_id.required' => 'Selecciona la materia prima en cada línea.',
            'items.*.cantidad.gt' => 'La cantidad debe ser mayor que 0.',
        ]);

        // Una materia prima repetida se une en una sola línea.
        $datos['items'] = collect($datos['items'])->groupBy('materia_prima_id')->map(fn ($g) => [
            'materia_prima_id' => $g[0]['materia_prima_id'],
            'cantidad' => $g->sum('cantidad'),
            'costo_unitario' => $g[0]['costo_unitario'],
            'fecha_vencimiento' => $g[0]['fecha_vencimiento'] ?? null,
        ])->values()->all();

        if ($this->total($datos['items']) > 9999999999.99) {
            throw ValidationException::withMessages(['items' => 'El total de la orden es demasiado grande. Revisa cantidades y costos.']);
        }

        return $datos;
    }

    private function total(array $items): float
    {
        return round(collect($items)->sum(fn ($i) => $i['cantidad'] * $i['costo_unitario']), 2);
    }
}
