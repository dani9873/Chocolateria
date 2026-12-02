<?php

use App\Models\Cupon;
use App\Support\CalculoVenta;

function linea(float $precio, int $cantidad, float $descuento = 0): array
{
    return ['precio_unitario' => $precio, 'cantidad' => $cantidad, 'descuento_porcentaje' => $descuento];
}

it('suma las líneas sin descuentos ni envío', function () {
    $r = CalculoVenta::calcular([linea(28, 2), linea(10.5, 3)], 'porcentaje', 0, null, 0);

    expect($r)->toMatchArray(['subtotal' => 87.5, 'descuento_monto' => 0.0, 'descuento_cupon' => 0.0, 'total' => 87.5]);
});

it('aplica el descuento de cada línea antes del descuento general', function () {
    // 10 × 28 con 10% = 252; + 210 = 462; −10% general = 415.80
    $r = CalculoVenta::calcular([linea(28, 10, 10), linea(210, 1)], 'porcentaje', 10, null, 0);

    expect($r['subtotal'])->toBe(462.0)
        ->and($r['descuento_monto'])->toBe(46.2)
        ->and($r['total'])->toBe(415.8);
});

it('el descuento general en monto nunca supera el subtotal', function () {
    $r = CalculoVenta::calcular([linea(50, 1)], 'monto', 500, null, 0);

    expect($r['descuento_monto'])->toBe(50.0)->and($r['total'])->toBe(0.0);
});

it('el cupón se calcula sobre la base ya descontada y el envío se suma al final', function () {
    $cupon = new Cupon(['tipo' => 'monto', 'valor' => 25, 'monto_minimo' => 0]);

    // 462 − 46.20 = 415.80; − 25 = 390.80; + 20 de envío = 410.80
    $r = CalculoVenta::calcular([linea(28, 10, 10), linea(210, 1)], 'porcentaje', 10, $cupon, 20);

    expect($r['descuento_cupon'])->toBe(25.0)->and($r['total'])->toBe(410.8);
});

it('un cupón porcentual descuenta sobre la base y no puede dejar el total en negativo', function () {
    $porcentaje = new Cupon(['tipo' => 'porcentaje', 'valor' => 15, 'monto_minimo' => 0]);
    $grande = new Cupon(['tipo' => 'monto', 'valor' => 1000, 'monto_minimo' => 0]);

    expect(CalculoVenta::calcular([linea(100, 1)], 'porcentaje', 0, $porcentaje, 0)['total'])->toBe(85.0)
        ->and(CalculoVenta::calcular([linea(100, 1)], 'porcentaje', 0, $grande, 0)['total'])->toBe(0.0);
});

it('redondea cada paso a centavos', function () {
    $r = CalculoVenta::calcular([linea(9.99, 3, 15)], 'porcentaje', 7.5, null, 0);

    // 9.99 × 3 × 0.85 = 25.4745 → 25.47; −7.5% = 1.91 → 23.56
    expect($r['subtotal'])->toBe(25.47)->and($r['descuento_monto'])->toBe(1.91)->and($r['total'])->toBe(23.56);
});
