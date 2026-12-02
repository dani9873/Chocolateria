<?php

namespace App\Support;

use App\Models\Cupon;

/**
 * Cálculo único de los totales de una venta (el frontend replica el mismo orden):
 * líneas con su descuento -> descuento global -> cupón -> costo de envío.
 */
class CalculoVenta
{
    public static function calcular(array $lineas, string $descuentoTipo, float $descuentoValor, ?Cupon $cupon, float $envio): array
    {
        $subtotal = 0.0;
        foreach ($lineas as $l) {
            $subtotal += round($l['precio_unitario'] * $l['cantidad'] * (1 - $l['descuento_porcentaje'] / 100), 2);
        }
        $subtotal = round($subtotal, 2);

        $descuentoMonto = $descuentoTipo === 'porcentaje'
            ? round($subtotal * $descuentoValor / 100, 2)
            : round(min($descuentoValor, $subtotal), 2);

        $base = round($subtotal - $descuentoMonto, 2);
        $descuentoCupon = $cupon ? $cupon->descuentoSobre($base) : 0.0;

        return [
            'subtotal' => $subtotal,
            'descuento_monto' => $descuentoMonto,
            'descuento_cupon' => $descuentoCupon,
            'total' => round($base - $descuentoCupon + $envio, 2),
        ];
    }
}
