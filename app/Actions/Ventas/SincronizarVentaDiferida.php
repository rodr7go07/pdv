<?php

namespace App\Actions\Ventas;

use App\Models\Caja;
use App\Models\Cliente;
use App\Models\User;
use App\Models\Venta;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * Recibe una venta cobrada en la caja sin internet (decisión 95) y la registra una sola vez.
 *
 * La caja genera el `uuid` al vender; si el envío se repite (se cortó la respuesta, otra pestaña, un reintento)
 * se devuelve la venta que ya existe en lugar de crear otra. El folio definitivo lo asigna el servidor; el
 * provisional, el que llevó el ticket del cliente, queda guardado para poder encontrarla.
 */
class SincronizarVentaDiferida
{
    /** Cuánto se tolera que el reloj de la caja vaya adelantado antes de rechazar la venta. */
    private const HORAS_RELOJ_ADELANTADO = 2;

    public function __construct(private readonly RegistrarVenta $registrar) {}

    /**
     * @param  array<string, mixed>  $datos  uuid, caja_id, vendida_en, folio_provisional, cliente_id, lineas, pagos, descuento
     * @return array{venta: Venta, nueva: bool}
     *
     * @throws ValidationException
     */
    public function __invoke(User $usuario, array $datos): array
    {
        $datos = Validator::make($datos, [
            'uuid' => ['required', 'uuid'],
            'caja_id' => ['required', 'integer'],
            'vendida_en' => ['required', 'date'],
            'folio_provisional' => ['nullable', 'string', 'max:30'],
            'cliente_id' => ['nullable', 'integer'],
            'lineas' => ['required', 'array'],
            'pagos' => ['required', 'array'],
            'descuento' => ['nullable', 'array'],
        ], [
            'uuid.required' => 'Falta el identificador de la venta.',
            'uuid.uuid' => 'El identificador de la venta no es válido.',
            'vendida_en.required' => 'Falta la fecha de la venta.',
            'vendida_en.date' => 'La fecha de la venta no es válida.',
        ])->validate();

        $uuid = strtolower($datos['uuid']);

        if ($existente = $this->existente($uuid, $usuario)) {
            return ['venta' => $existente, 'nueva' => false];
        }

        $caja = Caja::query()->find($datos['caja_id']);

        if (! $caja) {
            throw ValidationException::withMessages(['caja' => 'Esa caja ya no existe.']);
        }

        $cliente = isset($datos['cliente_id']) ? Cliente::query()->find($datos['cliente_id']) : null;

        if (isset($datos['cliente_id']) && ! $cliente) {
            throw ValidationException::withMessages(['cliente' => 'Ese cliente ya no está disponible.']);
        }

        $vendidaEn = CarbonImmutable::parse($datos['vendida_en'])->setTimezone(config('app.timezone'));

        // Un reloj adelantado unas horas no debe dejar la venta atorada para siempre: se toma la hora del servidor.
        // Si la diferencia es mayor, `RegistrarVenta` la rechaza para que alguien revise la hora del equipo.
        if ($vendidaEn->gt(now()->addMinutes(5)) && $vendidaEn->lte(now()->addHours(self::HORAS_RELOJ_ADELANTADO))) {
            $vendidaEn = CarbonImmutable::now();
        }

        $diferida = new DatosDiferida(
            $uuid,
            $vendidaEn,
            isset($datos['folio_provisional']) ? trim($datos['folio_provisional']) ?: null : null,
        );

        try {
            $venta = ($this->registrar)(
                $caja,
                $usuario,
                $this->lineas($datos['lineas']),
                $this->pagos($datos['pagos']),
                $this->descuento($datos['descuento'] ?? []),
                1,
                $cliente,
                $diferida,
            );
        } catch (UniqueConstraintViolationException) {
            // Dos envíos simultáneos de la misma venta: el segundo encuentra a la primera ya guardada.
            if ($existente = $this->existente($uuid, $usuario)) {
                return ['venta' => $existente, 'nueva' => false];
            }

            throw ValidationException::withMessages(['uuid' => 'No se pudo registrar la venta; intenta de nuevo.']);
        }

        return ['venta' => $venta, 'nueva' => true];
    }

    private function existente(string $uuid, User $usuario): ?Venta
    {
        $venta = Venta::query()->where('uuid', $uuid)->first();

        if ($venta && $venta->user_id !== $usuario->id) {
            throw ValidationException::withMessages(['uuid' => 'Esa venta ya fue registrada por otro usuario.']);
        }

        return $venta;
    }

    /** @return list<array<string, mixed>> */
    private function lineas(array $lineas): array
    {
        return collect($lineas)->map(fn ($l) => [
            'articulo_id' => $l['articulo_id'] ?? null,
            'cantidad' => (string) ($l['cantidad'] ?? ''),
            'precio' => isset($l['precio']) && is_numeric($l['precio']) ? (string) $l['precio'] : null,
            'descuento_tipo' => $l['descuento_tipo'] ?? null,
            'descuento_valor' => $l['descuento_valor'] ?? null,
            'importe' => isset($l['importe']) && is_numeric($l['importe']) ? (string) $l['importe'] : null,
        ])->values()->all();
    }

    /** @return list<array<string, mixed>> */
    private function pagos(array $pagos): array
    {
        return collect($pagos)->map(fn ($p) => [
            'forma' => (string) ($p['forma'] ?? ''),
            'monto' => (string) ($p['monto'] ?? ''),
            'referencia' => isset($p['referencia']) ? mb_substr((string) $p['referencia'], 0, 60) : null,
        ])->values()->all();
    }

    /** @return array<string, mixed> */
    private function descuento(array $d): array
    {
        if (! in_array($d['tipo'] ?? null, ['pct', 'monto'], true)) {
            return [];
        }

        $limpio = ['tipo' => $d['tipo'], 'valor' => (string) ($d['valor'] ?? '')];

        if (($d['motivo'] ?? null) === RegistrarVenta::MOTIVO_EFECTIVO) {
            $limpio['motivo'] = RegistrarVenta::MOTIVO_EFECTIVO;
        }

        return $limpio;
    }
}
