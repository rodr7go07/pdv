<?php

namespace App\Services;

use Brick\Math\BigDecimal;
use Brick\Math\Exception\MathException;
use Brick\Math\RoundingMode;

/**
 * Cálculos de precio, margen e impuestos con precisión decimal (nunca float).
 *
 * Convenciones del sistema:
 *  - El costo y los precios de venta llevan los impuestos INCLUIDOS (lo que se paga al proveedor y lo que paga el
 *    cliente), porque la tienda no factura y no recupera el impuesto (decisión 97).
 *  - El margen es la utilidad sobre la venta, en porcentaje: (precio − costo) ÷ precio. Es el mismo margen que
 *    muestran los reportes, y por eso nunca llega a 100 %.
 *  - Las tasas se suman (IVA 16 + IEPS 8 = 24%).
 *  - Los precios se redondean a 2 decimales, mitad hacia arriba.
 */
final class CalculadoraPrecios
{
    /** ¿El número trae decimales distintos de cero? (2.000 no, 2.5 sí) */
    public static function tieneDecimales(string $numero): bool
    {
        return ! self::decimal($numero)->getFractionalPart()->isZero();
    }

    /** @param  list<string|int|float>  $tasas */
    public static function sumarTasas(array $tasas): string
    {
        $total = BigDecimal::zero();

        foreach ($tasas as $tasa) {
            $total = $total->plus(self::decimal($tasa));
        }

        return (string) $total->toScale(4, RoundingMode::HalfUp);
    }

    public static function precioSinImpuestos(string $precio, string $tasaPct): string
    {
        return (string) self::decimal($precio)
            ->dividedBy(self::factorImpuestos($tasaPct), 4, RoundingMode::HalfUp);
    }

    /**
     * Precio de venta a partir del costo y el margen deseado sobre la venta: precio = costo ÷ (1 − margen).
     * Ambos llevan impuestos incluidos, así que no se quita ni se suma ningún impuesto. Nulo si el margen es
     * 100 % o más (no existe un precio que lo logre).
     */
    public static function precioDesdeMargen(string $costo, string $margenPct): ?string
    {
        $parteDelPrecio = BigDecimal::one()->minus(self::decimal($margenPct)->dividedBy(100, 10, RoundingMode::HalfUp));

        if ($parteDelPrecio->isLessThanOrEqualTo(0)) {
            return null;
        }

        return (string) self::decimal($costo)->dividedBy($parteDelPrecio, 2, RoundingMode::HalfUp);
    }

    /** Margen sobre la venta: (precio − costo) ÷ precio, con costo y precio con impuestos. Nulo si no hay costo o precio. */
    public static function margenDesdePrecio(string $costo, string $precio): ?string
    {
        $costo = self::decimal($costo);
        $precio = self::decimal($precio);

        if ($costo->isLessThanOrEqualTo(0) || $precio->isLessThanOrEqualTo(0)) {
            return null;
        }

        return (string) $precio->minus($costo)->dividedBy($precio, 10, RoundingMode::HalfUp)
            ->multipliedBy(100)
            ->toScale(2, RoundingMode::HalfUp);
    }

    private static function factorImpuestos(string $tasaPct): BigDecimal
    {
        return BigDecimal::one()->plus(self::decimal($tasaPct)->dividedBy(100, 10, RoundingMode::HalfUp));
    }

    private static function decimal(string|int|float $valor): BigDecimal
    {
        $valor = trim((string) $valor);

        try {
            return BigDecimal::of($valor === '' ? '0' : $valor);
        } catch (MathException) {
            return BigDecimal::zero();
        }
    }
}
