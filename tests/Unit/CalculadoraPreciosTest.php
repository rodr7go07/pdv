<?php

use App\Services\CalculadoraPrecios as Calc;

it('suma tasas de varios impuestos', function () {
    expect(Calc::sumarTasas(['16', '8']))->toBe('24.0000')
        ->and(Calc::sumarTasas([]))->toBe('0.0000')
        ->and(Calc::sumarTasas(['16.5', '0']))->toBe('16.5000');
});

it('quita los impuestos de un precio con impuestos incluidos', function () {
    expect(Calc::precioSinImpuestos('116', '16'))->toBe('100.0000')
        ->and(Calc::precioSinImpuestos('15', '0'))->toBe('15.0000')
        ->and(Calc::precioSinImpuestos('10', '16'))->toBe('8.6207');
});

it('calcula el precio de venta desde el costo y el margen sobre la venta', function () {
    // 100 de costo con 30% de margen sobre la venta: 100 ÷ 0.70 = 142.857 sin IVA; con IVA 16% = 165.71
    expect(Calc::precioDesdeMargen('100', '30', '16'))->toBe('165.71')
        ->and(Calc::precioDesdeMargen('10', '50', '0'))->toBe('20.00')
        ->and(Calc::precioDesdeMargen('28', '12.5', '0'))->toBe('32.00')
        ->and(Calc::precioDesdeMargen('100', '-25', '0'))->toBe('80.00')
        ->and(Calc::precioDesdeMargen('0', '50', '16'))->toBe('0.00');
});

it('no hay precio que dé un margen sobre la venta de 100 % o más', function () {
    expect(Calc::precioDesdeMargen('10', '100', '0'))->toBeNull()
        ->and(Calc::precioDesdeMargen('10', '120', '16'))->toBeNull();
});

it('calcula el margen sobre la venta desde el precio con impuestos', function () {
    // 150.80 con IVA 16% son 130 sin IVA: (130 − 100) ÷ 130
    expect(Calc::margenDesdePrecio('100', '150.80', '16'))->toBe('23.08')
        ->and(Calc::margenDesdePrecio('10', '15', '0'))->toBe('33.33')
        ->and(Calc::margenDesdePrecio('28', '32', '0'))->toBe('12.50')
        ->and(Calc::margenDesdePrecio('10', '8', '0'))->toBe('-25.00')
        // costo 28 y precio 32 con IVA 16%: sin IVA son 27.59, por debajo del costo
        ->and(Calc::margenDesdePrecio('28', '32', '16'))->toBe('-1.50');
});

it('no calcula margen cuando no hay costo ni precio', function () {
    expect(Calc::margenDesdePrecio('0', '15', '16'))->toBeNull()
        ->and(Calc::margenDesdePrecio('10', '0', '16'))->toBeNull();
});

it('el margen y el precio son inversos entre sí', function (string $costo, string $margen, string $tasa) {
    $precio = Calc::precioDesdeMargen($costo, $margen, $tasa);

    expect(abs((float) Calc::margenDesdePrecio($costo, $precio, $tasa) - (float) $margen))->toBeLessThan(0.1);
})->with([['100', '30', '16'], ['28', '12.5', '0'], ['7.5', '45', '24'], ['100', '-10', '16']]);

it('redondea a centavos hacia arriba en el punto medio', function () {
    // 10.10 ÷ 0.995 = 10.1507 => 10.15 (sin impuestos)
    expect(Calc::precioDesdeMargen('10.10', '0.5', '0'))->toBe('10.15')
        ->and(Calc::precioDesdeMargen('1.005', '0', '0'))->toBe('1.01');
});

it('tolera valores vacíos o inválidos como cero', function () {
    expect(Calc::precioDesdeMargen('', 'abc', ''))->toBe('0.00');
});
