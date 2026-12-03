<?php

namespace App\Actions\Ventas;

use Carbon\CarbonInterface;

/**
 * Lo que identifica a una venta cobrada en la caja sin internet y enviada después (decisión 95).
 * Con estos datos `RegistrarVenta` usa los precios que la caja mostró al cliente y la hora real de la venta.
 */
final readonly class DatosDiferida
{
    public function __construct(
        public string $uuid,
        public CarbonInterface $vendidaEn,
        public ?string $folioProvisional = null,
    ) {}
}
