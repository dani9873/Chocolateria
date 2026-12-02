<?php

namespace App\Http\Controllers;

use App\Models\Cliente;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

class ClienteController extends Controller
{
    public function index()
    {
        $clientes = Cliente::withCount('ventas')->orderBy('nombre')->get();
        return Inertia::render('Modules/Clientes', ['clientes' => $clientes]);
    }

    public function store(Request $request)
    {
        $validated = $request->validate($this->rules());
        Cliente::create($validated);

        return redirect()->route('clientes')->with('success', 'Cliente creado exitosamente.');
    }

    public function update(Request $request, $id)
    {
        $cliente = Cliente::findOrFail($id);
        $validated = $request->validate($this->rules($cliente->id));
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

    private function rules($ignoreId = null): array
    {
        return [
            'nombre' => 'required|string|max:255',
            'email' => ['nullable', 'string', 'email', 'max:255', Rule::unique('clientes', 'email')->ignore($ignoreId)],
            'telefono' => 'required|string|max:20',
        ];
    }
}
