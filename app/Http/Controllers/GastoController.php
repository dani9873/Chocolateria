<?php

namespace App\Http\Controllers;

use App\Models\Gasto;
use App\Models\Proveedor;
use Illuminate\Http\Request;
use Inertia\Inertia;

class GastoController extends Controller
{
    public function index()
    {
        $categorias = collect(Gasto::CATEGORIAS)->merge(Gasto::distinct()->pluck('categoria'))->unique()->values();

        return Inertia::render('Modules/Gastos', [
            'gastos' => Gasto::with(['proveedor:id,nombre', 'usuario:id,name'])->orderByDesc('fecha')->orderByDesc('id')->get(),
            'proveedores' => Proveedor::where('activo', true)->orderBy('nombre')->get(['id', 'nombre']),
            'categorias' => $categorias,
        ]);
    }

    public function store(Request $request)
    {
        Gasto::create($this->validar($request) + ['usuario_id' => auth()->id()]);

        return redirect()->route('gastos.index')->with('success', 'Gasto registrado exitosamente.');
    }

    public function update(Request $request, Gasto $gasto)
    {
        $gasto->update($this->validar($request));

        return redirect()->route('gastos.index')->with('success', 'Gasto actualizado exitosamente.');
    }

    public function destroy(Gasto $gasto)
    {
        $gasto->delete();

        return redirect()->route('gastos.index')->with('success', 'Gasto eliminado exitosamente.');
    }

    private function validar(Request $request): array
    {
        return $request->validate([
            'fecha' => 'required|date',
            'categoria' => 'required|string|max:60',
            'descripcion' => 'required|string|max:255',
            'monto' => 'required|numeric|gt:0|max:99999999',
            'proveedor_id' => 'nullable|exists:proveedores,id',
        ]);
    }
}
