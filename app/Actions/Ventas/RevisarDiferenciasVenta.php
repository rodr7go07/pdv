<?php

namespace App\Actions\Ventas;

use App\Models\User;
use App\Models\Venta;
use Illuminate\Validation\ValidationException;

/**
 * Un supervisor marca como revisados los avisos de una venta cobrada sin internet (existencia insuficiente, precio
 * distinto al vigente…). No cambia la venta ni el inventario: solo deja constancia de quién la revisó y cuándo.
 */
class RevisarDiferenciasVenta
{
    public function __invoke(Venta $venta, User $usuario): Venta
    {
        if (! $usuario->can('ventas.ver_todas')) {
            throw ValidationException::withMessages(['diferencias' => 'No tienes permiso para revisar los avisos de las ventas.']);
        }

        if (blank($venta->diferencias)) {
            throw ValidationException::withMessages(['diferencias' => 'Esta venta no tiene avisos por revisar.']);
        }

        if ($venta->diferencias_revisadas_en === null) {
            $venta->forceFill(['diferencias_revisadas_en' => now(), 'diferencias_revisadas_por' => $usuario->id])->save();
        }

        return $venta;
    }
}
