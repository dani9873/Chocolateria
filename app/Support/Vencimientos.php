<?php

namespace App\Support;

use App\Models\Compra;
use App\Models\MateriaPrima;
use App\Models\Produccion;
use App\Models\Producto;
use Illuminate\Support\Carbon;

/**
 * Lotes en existencia y alertas de vencimiento.
 *
 * Las ventas no se ligan a un lote: el stock actual se asigna a los lotes más recientes
 * (se asume que lo más antiguo se vende primero, FEFO/FIFO). Así funciona aunque haya ventas
 * canceladas, ajustes o conteos físicos, y las unidades que sobran sin lote se informan aparte.
 */
class Vencimientos
{
    public const DIAS_ALERTA = 14;

    /** @return array{lotes: array, sinLote: array} */
    public static function productos(): array
    {
        $lotes = [];
        $sinLote = [];

        $productos = Producto::where('cantidadDisponible', '>', 0)->get()->keyBy('id');
        $producciones = Produccion::whereIn('producto_id', $productos->keys())
            ->orderByDesc('fecha')->orderByDesc('id')->get()->groupBy('producto_id');

        foreach ($productos as $id => $producto) {
            $restante = $producto->cantidadDisponible;
            foreach ($producciones[$id] ?? [] as $p) {
                if ($restante <= 0) break;
                $enExistencia = min($restante, $p->cantidad);
                $restante -= $enExistencia;
                $lotes[] = self::fila('producto', $producto->nombre, $p->lote, $p->fecha, $p->fecha_vencimiento, $enExistencia, $p->cantidad, 'unidades');
            }
            if ($restante > 0) {
                $sinLote[] = ['producto' => $producto->nombre, 'cantidad' => $restante];
            }
        }

        return ['lotes' => self::ordenar($lotes), 'sinLote' => $sinLote];
    }

    public static function materias(): array
    {
        $lotes = [];
        $materias = MateriaPrima::where('cantidadDisponible', '>', 0)->get()->keyBy('id');
        $compras = Compra::where('tipoTransaccion', 'compra')->whereIn('materia_prima_id', $materias->keys())
            ->orderByDesc('fecha')->orderByDesc('id')->get()->groupBy('materia_prima_id');

        foreach ($materias as $id => $mp) {
            $restante = $mp->cantidadDisponible;
            foreach ($compras[$id] ?? [] as $c) {
                if ($restante <= 0) break;
                $enExistencia = min($restante, $c->cantidad);
                $restante -= $enExistencia;
                if ($c->fecha_vencimiento) {
                    $lotes[] = self::fila('materia_prima', $mp->nombre, 'Compra #' . $c->id, $c->fecha, $c->fecha_vencimiento, round($enExistencia, 2), $c->cantidad, $mp->unidadMedida);
                }
            }
        }

        return self::ordenar($lotes);
    }

    /** Lotes ya vencidos o por vencer en los próximos $dias días (productos y materias primas). */
    public static function alertas(int $dias = self::DIAS_ALERTA): array
    {
        $todos = array_merge(self::productos()['lotes'], self::materias());

        return array_values(array_filter($todos, fn ($l) => $l['estado'] === 'vencido' || ($l['dias'] !== null && $l['dias'] <= $dias)));
    }

    private static function fila(string $tipo, string $nombre, string $lote, Carbon $fecha, ?Carbon $vence, float $restante, float $original, string $unidad): array
    {
        $dias = $vence ? (int) Carbon::today()->diffInDays($vence, false) : null;

        return [
            'tipo' => $tipo,
            'nombre' => $nombre,
            'lote' => $lote,
            'fecha' => $fecha->toDateString(),
            'vence' => $vence?->toDateString(),
            'dias' => $dias,
            'restante' => $restante,
            'original' => $original,
            'unidad' => $unidad,
            'estado' => $dias === null ? 'sin_vencimiento' : ($dias < 0 ? 'vencido' : ($dias <= self::DIAS_ALERTA ? 'por_vencer' : 'vigente')),
        ];
    }

    /** Primero lo que vence antes; los lotes sin fecha de vencimiento al final. */
    private static function ordenar(array $lotes): array
    {
        usort($lotes, fn ($a, $b) => ($a['vence'] ?? '9999-12-31') <=> ($b['vence'] ?? '9999-12-31'));

        return $lotes;
    }
}
