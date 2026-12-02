<?php

namespace App\Http\Controllers;

use App\Rules\FechaRazonable;
use App\Models\Cupon;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

class CuponController extends Controller
{
    public function index()
    {
        $cupones = Cupon::orderByDesc('activo')->orderBy('codigo')->get()
            ->map(fn (Cupon $c) => $c->toArray() + ['usos' => $c->usos()]);

        return Inertia::render('Modules/Cupones', ['cupones' => $cupones]);
    }

    public function store(Request $request)
    {
        Cupon::create($this->validar($request));

        return redirect()->route('cupones.index')->with('success', 'Cupón creado exitosamente.');
    }

    public function update(Request $request, Cupon $cupon)
    {
        $cupon->update($this->validar($request, $cupon->id));

        return redirect()->route('cupones.index')->with('success', 'Cupón actualizado exitosamente.');
    }

    public function destroy(Cupon $cupon)
    {
        if ($cupon->ventas()->exists()) {
            return redirect()->route('cupones.index')->with(
                'error',
                "El cupón {$cupon->codigo} ya se usó en ventas; desactívalo en lugar de eliminarlo."
            );
        }

        $cupon->delete();

        return redirect()->route('cupones.index')->with('success', 'Cupón eliminado exitosamente.');
    }

    private function validar(Request $request, ?int $ignorarId = null): array
    {
        $tipo = $request->input('tipo', 'porcentaje');

        $datos = $request->validate([
            'codigo' => ['required', 'string', 'max:40', 'regex:/^[A-Za-z0-9_-]+$/', Rule::unique('cupones', 'codigo')->ignore($ignorarId)],
            'descripcion' => 'nullable|string|max:255',
            'tipo' => ['required', Rule::in(['porcentaje', 'monto'])],
            'valor' => ['required', 'numeric', 'gt:0', $tipo === 'porcentaje' ? 'max:100' : 'max:99999999'],
            'monto_minimo' => 'nullable|numeric|min:0|max:99999999',
            'usos_maximos' => 'nullable|integer|min:1|max:1000000',
            'vigente_desde' => ['nullable', 'date', FechaRazonable::hasta('+10 years')],
            'vigente_hasta' => ['nullable', 'date', 'after_or_equal:vigente_desde', FechaRazonable::hasta('+10 years')],
            'activo' => 'boolean',
        ], [
            'codigo.regex' => 'El código solo puede tener letras, números, guion y guion bajo.',
        ]);

        $datos['codigo'] = strtoupper($datos['codigo']);
        $datos['monto_minimo'] = $datos['monto_minimo'] ?? 0;

        return $datos;
    }
}
