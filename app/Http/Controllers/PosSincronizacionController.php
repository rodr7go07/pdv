<?php

namespace App\Http\Controllers;

use App\Actions\Ventas\SincronizarVentaDiferida;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Recibe las ventas que la caja cobró sin internet (decisión 95), una por petición y en el orden en que se hicieron.
 *
 * Respuestas: 200 venta registrada (o ya registrada antes: `nueva` = false), 422 la venta no se puede registrar y
 * reintentarla no ayuda (el mensaje dice por qué), 401/419 la sesión caducó y 5xx/sin red son temporales.
 */
class PosSincronizacionController extends Controller
{
    public function __invoke(Request $request, SincronizarVentaDiferida $sincronizar): JsonResponse
    {
        try {
            ['venta' => $venta, 'nueva' => $nueva] = $sincronizar($request->user(), $request->all());
        } catch (ValidationException $e) {
            return response()->json([
                'ok' => false,
                'mensaje' => (string) collect($e->errors())->flatten()->first(),
                'errores' => $e->errors(),
            ], 422)->header('Cache-Control', 'no-store');
        }

        return response()->json([
            'ok' => true,
            'nueva' => $nueva,
            'id' => $venta->id,
            'folio' => $venta->folio,
            'folio_provisional' => $venta->folio_provisional,
            'total' => (string) $venta->total,
            'diferencias' => $venta->diferencias ?? [],
        ])->header('Cache-Control', 'no-store');
    }
}
