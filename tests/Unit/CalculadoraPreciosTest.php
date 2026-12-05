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

it('calcula el precio de venta desde el costo y el margen sobre la venta, sin tocar impuestos', function () {
    // El costo y el precio ya llevan impuestos: precio = costo ÷ (1 − margen). 100 ÷ 0.70 = 142.857
    expect(Calc::precioDesdeMargen('100', '30'))->toBe('142.86')
        ->and(Calc::precioDesdeMargen('10', '50'))->toBe('20.00')
        ->and(Calc::precioDesdeMargen('28', '12.5'))->toBe('32.00')
        ->and(Calc::precioDesdeMargen('100', '-25'))->toBe('80.00')
        ->and(Calc::precioDesdeMargen('0', '50'))->toBe('0.00');
});

it('no hay precio que dé un margen sobre la venta de 100 % o más', function () {
    expect(Calc::precioDesdeMargen('10', '100'))->toBeNull()
        ->and(Calc::precioDesdeMargen('10', '120'))->toBeNull();
});

it('calcula el margen sobre la venta: (precio − costo) ÷ precio, sin quitar impuestos', function () {
    expect(Calc::margenDesdePrecio('28', '32'))->toBe('12.50')            // el ejemplo del dueño
        ->and(Calc::margenDesdePrecio('100', '150.80'))->toBe('33.69')
        ->and(Calc::margenDesdePrecio('10', '15'))->toBe('33.33')
        ->and(Calc::margenDesdePrecio('10', '8'))->toBe('-25.00');
});

it('no calcula margen cuando no hay costo ni precio', function () {
    expect(Calc::margenDesdePrecio('0', '15'))->toBeNull()
        ->and(Calc::margenDesdePrecio('10', '0'))->toBeNull();
});

it('el margen y el precio son inversos entre sí', function (string $costo, string $margen) {
    $precio = Calc::precioDesdeMargen($costo, $margen);

    expect(abs((float) Calc::margenDesdePrecio($costo, $precio) - (float) $margen))->toBeLessThan(0.1);
})->with([['100', '30'], ['28', '12.5'], ['7.5', '45'], ['100', '-10']]);

it('redondea a centavos hacia arriba en el punto medio', function () {
    // 10.10 ÷ 0.995 = 10.1507 => 10.15
    expect(Calc::precioDesdeMargen('10.10', '0.5'))->toBe('10.15')
        ->and(Calc::precioDesdeMargen('1.005', '0'))->toBe('1.01');
});

it('tolera valores vacíos o inválidos como cero', function () {
    expect(Calc::precioDesdeMargen('', 'abc'))->toBe('0.00');
});
