<?php

namespace App\Http\Controllers;

use App\Models\OrdenCompra;
use App\Models\Proveedor;
use Illuminate\Http\Request;
use Inertia\Inertia;

class ProveedorController extends Controller
{
    public function index()
    {
        $proveedores = Proveedor::withCount('compras')
            ->withSum('compras as total_comprado', 'monto')
            ->withMax('compras as ultima_compra', 'fecha')
            ->orderBy('nombre')
            ->get();

        // Lo que se les debe: órdenes recibidas y aún no pagadas.
        $deuda = OrdenCompra::where('estado', 'recibida')->whereNull('pagada_at')
            ->selectRaw('proveedor_id, SUM(total) as total')->groupBy('proveedor_id')->pluck('total', 'proveedor_id');

        $proveedores->each(function ($p) use ($deuda) {
            $p->total_comprado = round((float) $p->total_comprado, 2);
            $p->saldo_por_pagar = round((float) ($deuda[$p->id] ?? 0), 2);
        });

        return Inertia::render('Modules/Proveedores', ['proveedores' => $proveedores]);
    }

    public function store(Request $request)
    {
        Proveedor::create($this->validar($request));

        return redirect()->route('proveedores.index')->with('success', 'Proveedor creado exitosamente.');
    }

    public function update(Request $request, Proveedor $proveedor)
    {
        $proveedor->update($this->validar($request));

        return redirect()->route('proveedores.index')->with('success', 'Proveedor actualizado exitosamente.');
    }

    public function destroy(Proveedor $proveedor)
    {
        if ($proveedor->compras()->exists() || $proveedor->ordenes()->exists()) {
            return redirect()->route('proveedores.index')->with(
                'error',
                "{$proveedor->nombre} tiene compras u órdenes registradas; márcalo como inactivo en lugar de eliminarlo."
            );
        }

        $proveedor->delete();

        return redirect()->route('proveedores.index')->with('success', 'Proveedor eliminado exitosamente.');
    }

    private function validar(Request $request): array
    {
        $datos = $request->validate([
            'nombre' => 'required|string|max:255',
            'contacto' => 'nullable|string|max:255',
            'telefono' => 'nullable|string|max:30',
            'email' => 'nullable|email|max:255',
            'nit' => 'nullable|string|max:30',
            'direccion' => 'nullable|string|max:255',
            'dias_credito' => 'nullable|integer|min:0|max:365',
            'condiciones' => 'nullable|string|max:1000',
            'notas' => 'nullable|string|max:1000',
            'activo' => 'boolean',
        ]);

        $datos['dias_credito'] = $datos['dias_credito'] ?? 0;

        return $datos;
    }
}
