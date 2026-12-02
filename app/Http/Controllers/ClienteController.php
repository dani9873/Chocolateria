<?php

namespace App\Http\Controllers;

use App\Models\Cliente;
use App\Models\Venta;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

class ClienteController extends Controller
{
    public function index()
    {
        $clientes = Cliente::withCount(['ventas' => fn ($q) => $q->where('tipo', '!=', 'cotizacion')])
            ->withSum(['ventas as total_comprado' => fn ($q) => $q->validas()], 'total')
            ->withMax(['ventas as ultima_compra' => fn ($q) => $q->validas()], 'fecha')
            ->orderBy('nombre')
            ->get();

        // Saldo que cada cliente debe (ventas válidas con abonos pendientes).
        $saldos = Venta::validas()->withSum('pagos as pagado_suma', 'monto')
            ->get(['id', 'cliente_id', 'total'])
            ->groupBy('cliente_id')
            ->map(fn ($g) => round($g->sum(fn ($v) => max(0, $v->total - (float) $v->pagado_suma)), 2));

        $clientes->each(function ($c) use ($saldos) {
            $c->total_comprado = round((float) $c->total_comprado, 2);
            $c->saldo_pendiente = $saldos[$c->id] ?? 0;
        });

        return Inertia::render('Modules/Clientes', [
            'clientes' => $clientes,
            'tipos' => Cliente::TIPOS,
        ]);
    }

    public function store(Request $request)
    {
        $validated = $this->normalizar($request->validate($this->rules()));
        Cliente::create($validated);

        return redirect()->route('clientes')->with('success', 'Cliente creado exitosamente.');
    }

    public function update(Request $request, $id)
    {
        $cliente = Cliente::findOrFail($id);
        $validated = $this->normalizar($request->validate($this->rules($cliente->id)));
        $cliente->update($validated);

        return redirect()->route('clientes')->with('success', 'Cliente actualizado exitosamente.');
    }

    public function destroy($id)
    {
        $cliente = Cliente::withCount('ventas')->findOrFail($id);

        // La tabla ventas borra en cascada: eliminar al cliente borraría su historial de ventas.
        if ($cliente->ventas_count > 0) {
            return redirect()->route('clientes')->with(
                'error',
                "No se puede eliminar a {$cliente->nombre}: tiene {$cliente->ventas_count} venta(s) registrada(s)."
            );
        }

        $cliente->delete();

        return redirect()->route('clientes')->with('success', 'Cliente eliminado exitosamente.');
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
