<?php

namespace App\Http\Controllers;

use App\Models\Meta;
use App\Models\Venta;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

class MetaController extends Controller
{
    public function index(Request $request)
    {
        $anio = (int) $request->input('anio', Carbon::now()->year);

        return Inertia::render('Modules/Metas', [
            'anio' => $anio,
            'meses' => self::resumenAnio($anio),
            'anios' => range(Carbon::now()->year + 1, Carbon::now()->year - 3),
        ]);
    }

    /** Guarda las metas de los 12 meses; un monto vacío o 0 elimina la meta de ese mes. */
    public function guardar(Request $request)
    {
        $datos = $request->validate([
            'anio' => 'required|integer|min:2000|max:2100',
            'metas' => 'required|array',
            'metas.*.mes' => 'required|integer|min:1|max:12',
            'metas.*.monto' => 'nullable|numeric|min:0|max:999999999',
        ]);

        DB::transaction(function () use ($datos) {
            foreach ($datos['metas'] as $m) {
                $monto = (float) ($m['monto'] ?? 0);
                if ($monto > 0) {
                    Meta::updateOrCreate(['anio' => $datos['anio'], 'mes' => $m['mes']], ['monto' => $monto]);
                } else {
                    Meta::where('anio', $datos['anio'])->where('mes', $m['mes'])->delete();
                }
            }
        });

        return redirect()->route('metas.index', ['anio' => $datos['anio']])->with('success', 'Metas guardadas.');
    }

    /** Meta y ventas reales de cada mes del año. */
    public static function resumenAnio(int $anio): array
    {
        $metas = Meta::where('anio', $anio)->pluck('monto', 'mes');

        $reales = Venta::validas()->whereYear('fecha', $anio)->get(['fecha', 'total'])
            ->groupBy(fn ($v) => (int) $v->fecha->format('n'))
            ->map(fn ($g) => round($g->sum('total'), 2));

        return collect(range(1, 12))->map(fn ($mes) => [
            'mes' => $mes,
            'nombre' => ucfirst(Carbon::create($anio, $mes, 1)->locale('es')->translatedFormat('F')),
            'meta' => $metas[$mes] ?? null,
            'real' => $reales[$mes] ?? 0,
        ])->all();
    }

    /** Avance del mes en curso: ventas, % de la meta y proyección al ritmo actual. */
    public static function avanceMesActual(): ?array
    {
        $hoy = Carbon::today();
        $meta = Meta::where('anio', $hoy->year)->where('mes', $hoy->month)->value('monto');
        if (! $meta) {
            return null;
        }

        $real = (float) Venta::validas()->whereYear('fecha', $hoy->year)->whereMonth('fecha', $hoy->month)->sum('total');
        $diasMes = $hoy->daysInMonth;

        return [
            'mes' => ucfirst($hoy->locale('es')->translatedFormat('F Y')),
            'meta' => (float) $meta,
            'real' => round($real, 2),
            'porcentaje' => round($real / $meta * 100, 1),
            'proyeccion' => round($real / max(1, $hoy->day) * $diasMes, 2),
            'diasRestantes' => $diasMes - $hoy->day,
            'faltante' => round(max(0, $meta - $real), 2),
        ];
    }
}
