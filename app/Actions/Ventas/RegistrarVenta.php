<?php

namespace App\Actions\Ventas;

use App\Actions\Clientes\RegistrarMovimientoCliente;
use App\Actions\Inventario\RegistrarMovimientoInventario;
use App\Enums\FormaPago;
use App\Enums\TipoMovimiento;
use App\Models\Articulo;
use App\Models\Caja;
use App\Models\Cliente;
use App\Models\Configuracion;
use App\Models\HistorialPrecio;
use App\Models\Impuesto;
use App\Models\Turno;
use App\Models\User;
use App\Models\Venta;
use App\Services\CalculadoraPrecios;
use App\Services\CalculadoraVenta;
use App\Services\Folios;
use App\Support\Numero;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Registra una venta de forma atómica: venta + partidas + pagos + movimientos de inventario.
 *
 * Nunca se confía en los precios que manda la pantalla: se leen de la base de datos
 * (con el artículo bloqueado) y se guardan como "foto" en cada partida.
 */
class RegistrarVenta
{
    /** Antigüedad máxima de una venta cobrada sin internet para aceptarla al enviarla (y ventana del precio anterior). */
    public const DIAS_MAXIMOS_SIN_ENVIAR = 7;

    /** Marca del descuento general que se da por pagar todo en efectivo (la venta lo recuerda). */
    public const MOTIVO_EFECTIVO = 'efectivo';

    public function __construct(
        private readonly RegistrarMovimientoInventario $movimiento,
        private readonly RegistrarMovimientoCliente $cuenta,
    ) {}

    /**
     * @param  list<array{articulo_id: int|string, cantidad: string, descuento_tipo?: ?string, descuento_valor?: ?string}>  $lineas
     * @param  list<array{forma: string, monto: string, referencia?: ?string}>  $pagos
     * @param  array{tipo?: ?string, valor?: ?string}  $descuentoGlobal
     * @param  ?DatosDiferida  $diferida  venta cobrada sin internet (decisión 95): cada línea trae el `precio` que mostró la caja
     * @param  ?string  $uuid  identificador que genera la caja al cobrar (también con internet): si la respuesta se pierde y la
     *                         caja la reenvía, no se duplica (ver SincronizarVentaDiferida)
     *
     * @throws ValidationException
     */
    public function __invoke(Caja $caja, User $usuario, array $lineas, array $pagos, array $descuentoGlobal = [], int $lista = 1, ?Cliente $cliente = null, ?DatosDiferida $diferida = null, ?string $uuid = null): Venta
    {
        $this->autorizar($usuario, $lineas, $descuentoGlobal);
        $this->validar($caja, $lineas, $pagos, $descuentoGlobal, $lista, $diferida);

        return DB::transaction(function () use ($caja, $usuario, $lineas, $pagos, $descuentoGlobal, $lista, $cliente, $diferida, $uuid) {
            /** @var list<string> $diferencias avisos para el supervisor (solo ventas diferidas) */
            $diferencias = [];

            // Solo se vende con el turno propio abierto en esa caja (o el de la caja compartida donde el usuario está
            // asignado); se bloquea para que no se cierre a medio cobro. La venta guarda quién vendió.
            $turno = Turno::query()->abiertos()->disponiblesPara($usuario)
                ->where('caja_id', $caja->id)
                ->lockForUpdate()->first();

            if (! $turno) {
                throw ValidationException::withMessages(['turno' => 'Abre tu turno de caja antes de vender.']);
            }

            // El cliente se bloquea (su saldo puede cambiar) y su lista de precios manda sobre la elegida.
            if ($cliente) {
                $cliente = Cliente::query()->lockForUpdate()->find($cliente->id);

                if (! $cliente || ! $cliente->activo) {
                    throw ValidationException::withMessages(['cliente' => 'Ese cliente ya no está disponible.']);
                }

                $lista = $cliente->lista_precios;
            } else {
                // Sin cliente solo existe el precio 1: el mayoreo es una decisión del dueño (lista del cliente).
                $lista = 1;
            }

            // Bloqueo en orden fijo para que dos ventas simultáneas no se crucen.
            $ids = collect($lineas)->pluck('articulo_id')->map(fn ($id) => (int) $id)->unique()->sort()->values();
            $articulos = Articulo::query()->with(['impuestos', 'unidad'])->when($diferida, fn ($q) => $q->withTrashed())
                ->whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get()->keyBy('id');

            $this->validarArticulos($articulos, $lineas, $diferida !== null);

            // Venta diferida: se respetan los precios que la caja mostró (el cliente ya pagó con ellos) y lo que
            // difiera de lo vigente queda anotado para el supervisor.
            $precios = $diferida ? $this->preciosDiferidos($articulos, $lineas, $lista, $usuario, $diferida, $diferencias) : null;

            $entrada = $this->entradaCalculo($articulos, $lineas, $lista, $precios);

            $calculo = CalculadoraVenta::calcular($entrada, [
                'tipo' => $descuentoGlobal['tipo'] ?? null,
                'valor' => isset($descuentoGlobal['valor']) ? (string) $descuentoGlobal['valor'] : null,
            ]);

            $total = BigDecimal::of($calculo['total']);

            if (! $total->isPositive()) {
                throw ValidationException::withMessages(['total' => 'El total de la venta debe ser mayor que cero.']);
            }

            [$pagosAplicados, $recibido, $cambio, $credito] = $this->resolverPagos($pagos, $total);
            $this->validarCredito($cliente, $credito);

            if ($diferida) {
                // La mercancía ya salió: no se rechaza por existencia (la existencia puede quedar negativa). Se avisa solo si
                // la tienda no permite vender sin existencia, que es el caso en que una venta normal sí se habría rechazado.
                if (! Configuracion::actual()->vender_sin_existencia) {
                    foreach ($this->sinExistenciaSuficiente($articulos, $lineas) as ['articulo' => $a, 'pedido' => $pedido]) {
                        $diferencias[] = "Se vendió «{$a->descripcion}» sin existencia suficiente: había ".Numero::cantidad($a->existencia).' y se vendieron '.Numero::cantidad((string) $pedido).'.';
                    }
                }

                if ($diferida->vendidaEn->lt($turno->abierto_at)) {
                    $hora = $diferida->vendidaEn->format('d/m/Y H:i');
                    // El corte cerrado es intocable: la venta entra en el turno abierto aunque se haya cobrado en uno anterior.
                    $cerrado = Turno::query()->where('caja_id', $caja->id)->whereNotNull('cerrado_at')
                        ->where('abierto_at', '<=', $diferida->vendidaEn)->where('cerrado_at', '>=', $diferida->vendidaEn)
                        ->latest('id')->first();

                    $diferencias[] = $cerrado
                        ? "Se cobró a las {$hora}, durante el turno #{$cerrado->id}, que ya estaba cerrado: su corte no cambia y la venta entra en el turno abierto. Si se pagó en efectivo, el corte de aquel turno mostrará un sobrante y el de este un faltante por el mismo importe."
                        : "Se cobró antes de abrir este turno (a las {$hora}); entra en el turno abierto al enviarla.";
                }
            } else {
                $this->validarExistencias($articulos, $lineas);
            }

            $numero = Folios::siguiente($caja->serie);

            $venta = new Venta([
                'serie' => $caja->serie,
                'numero' => $numero,
                'folio' => Folios::formato($caja->serie, $numero),
                'caja_id' => $caja->id,
                'turno_id' => $turno->id,
                'user_id' => $usuario->id,
                'cliente_id' => $cliente?->id,
                'estado' => 'completada',
                'lista_precios' => $lista,
                'subtotal' => $calculo['subtotal'],
                'descuento' => $calculo['descuento'],
                'descuento_efectivo' => ($descuentoGlobal['motivo'] ?? null) === self::MOTIVO_EFECTIVO && BigDecimal::of($calculo['descuento'])->isPositive(),
                'impuestos' => $calculo['impuestos'],
                'total' => $calculo['total'],
                'efectivo_recibido' => (string) $recibido,
                'cambio' => (string) $cambio,
                'uuid' => $diferida?->uuid ?? $uuid,
                'origen' => $diferida ? 'diferida' : 'caja',
                'vendida_en' => $diferida?->vendidaEn,
                'folio_provisional' => $diferida?->folioProvisional,
                'diferencias' => $diferencias ?: null,
            ]);

            // Una venta diferida cuenta en el día en que se cobró, no en el que se envió (reportes y cortes por fecha).
            if ($diferida) {
                $venta->created_at = $diferida->vendidaEn;
            }

            $venta->save();

            foreach ($lineas as $i => $l) {
                $a = $articulos[(int) $l['articulo_id']];
                $c = $calculo['lineas'][$i];

                $partida = $venta->partidas()->create([
                    'articulo_id' => $a->id,
                    'clave' => $a->clave,
                    'descripcion' => $a->descripcion,
                    'unidad' => $a->unidad->abreviatura,
                    'cantidad' => $entrada[$i]['cantidad'],
                    'precio_unitario' => $entrada[$i]['precio'],
                    'descuento' => $c['descuento'],
                    'costo_unitario' => (string) $a->costo,
                    'tasa_impuestos' => $entrada[$i]['tasa'],
                    'subtotal' => $c['subtotal'],
                    'impuestos' => $c['impuestos'],
                    'total' => $c['total'],
                    'impuestos_detalle' => $c['impuestos_detalle'],
                ]);

                ($this->movimiento)(
                    $a,
                    TipoMovimiento::Venta,
                    (string) BigDecimal::of($entrada[$i]['cantidad'])->negated(),
                    (string) $a->costo,
                    $usuario,
                    $venta,
                );
            }

            foreach ($pagosAplicados as $p) {
                $venta->pagos()->create($p);
            }

            if ($credito->isPositive()) {
                ($this->cuenta)($cliente, 'cargo', (string) $credito, $usuario, $venta, $turno->id);
            }

            return $venta->load(['partidas', 'pagos', 'caja', 'cliente']);
        });
    }

    /**
     * Vista previa para la pantalla de cobro: mismos precios, impuestos y redondeos que
     * la venta real, pero sin guardar nada ni tocar el inventario.
     *
     * @param  list<array<string, mixed>>  $lineas
     * @param  array<string, mixed>  $descuentoGlobal
     * @return array{subtotal: string, descuento: string, impuestos: string, total: string, lineas: list<array<string, mixed>>}
     *
     * @throws ValidationException
     */
    public function calcular(User $usuario, array $lineas, array $descuentoGlobal = [], int $lista = 1, ?Cliente $cliente = null): array
    {
        $lista = $cliente?->lista_precios ?? 1;
        $this->autorizar($usuario, $lineas, $descuentoGlobal);
        $this->validarLineas($lineas, $descuentoGlobal, $lista);

        $ids = collect($lineas)->pluck('articulo_id')->map(fn ($id) => (int) $id)->unique()->values();
        $articulos = Articulo::query()->with(['impuestos', 'unidad'])->whereIn('id', $ids)->get()->keyBy('id');

        $this->validarArticulos($articulos, $lineas);

        $calculo = CalculadoraVenta::calcular($this->entradaCalculo($articulos, $lineas, $lista), [
            'tipo' => $descuentoGlobal['tipo'] ?? null,
            'valor' => isset($descuentoGlobal['valor']) ? (string) $descuentoGlobal['valor'] : null,
        ]);

        if (! BigDecimal::of($calculo['total'])->isPositive()) {
            throw ValidationException::withMessages(['total' => 'El total de la venta debe ser mayor que cero.']);
        }

        return $calculo;
    }

    /**
     * @param  Collection<int, Articulo>  $articulos
     * @param  list<array<string, mixed>>  $lineas
     * @param  ?list<string>  $precios  precio de cada línea cuando no es el vigente (ventas diferidas)
     * @return list<array<string, mixed>>
     */
    private function entradaCalculo($articulos, array $lineas, int $lista, ?array $precios = null): array
    {
        $entrada = [];

        foreach ($lineas as $i => $l) {
            $a = $articulos[(int) $l['articulo_id']];
            $precio = $precios[$i] ?? $this->precio($a, $lista);
            $cantidad = BigDecimal::of(trim((string) $l['cantidad']))->toScale(3, RoundingMode::HalfUp);
            $entrada[] = [
                'precio' => $precio,
                'cantidad' => (string) $cantidad,
                'importe' => $this->importePedido($a, $precio, $cantidad, $l['importe'] ?? null, $i),
                'tasa' => $a->tasaImpuestos(),
                'impuestos' => $a->impuestos->map(fn (Impuesto $i) => ['nombre' => $i->nombre, 'tasa' => $i->tasaAplicable()])->all(),
                'descuento_tipo' => $l['descuento_tipo'] ?? null,
                'descuento_valor' => isset($l['descuento_valor']) ? (string) $l['descuento_valor'] : null,
            ];
        }

        return $entrada;
    }

    /**
     * Precios de una venta cobrada sin internet: son los que mostró la caja con el catálogo que tenía guardado. Si
     * difieren de los vigentes se respetan (el cliente ya pagó con ellos) y se anotan; pero cobrar de MENOS que el
     * precio vigente es un descuento: solo se acepta si quien vende puede dar descuentos o si el artículo tuvo ese
     * precio hace poco (el dueño lo subió después de que la caja bajó el catálogo).
     *
     * @param  Collection<int, Articulo>  $articulos
     * @param  list<array<string, mixed>>  $lineas
     * @param  list<string>  $diferencias
     * @return list<string>
     *
     * @throws ValidationException
     */
    private function preciosDiferidos($articulos, array $lineas, int $lista, User $usuario, DatosDiferida $diferida, array &$diferencias): array
    {
        $precios = [];

        foreach ($lineas as $i => $l) {
            $a = $articulos[(int) $l['articulo_id']];
            $cobrado = BigDecimal::of((string) $l['precio'])->toScale(2, RoundingMode::HalfUp);
            $vigente = BigDecimal::of($this->precio($a, $lista))->toScale(2, RoundingMode::HalfUp);

            if (! $cobrado->isEqualTo($vigente)) {
                if ($cobrado->isLessThan($vigente) && ! $usuario->can('ventas.descuento') && ! $this->tuvoEsePrecio($a, $lista, $cobrado, $diferida)) {
                    throw ValidationException::withMessages(["lineas.$i.precio" => "El precio de «{$a->descripcion}» no coincide con el vigente (\${$vigente}) y no tienes permiso para dar descuentos."]);
                }

                $diferencias[] = "«{$a->descripcion}» se cobró a \${$cobrado} y el precio vigente es \${$vigente}.";
            }

            $precios[$i] = (string) $cobrado;
        }

        return $precios;
    }

    /** ¿El artículo cambió de ese precio en la semana anterior a la venta o después de ella? */
    private function tuvoEsePrecio(Articulo $a, int $lista, BigDecimal $precio, DatosDiferida $diferida): bool
    {
        return HistorialPrecio::query()
            ->where('articulo_id', $a->id)
            ->where('campo', match ($lista) {
                2 => 'precio_2',
                3 => 'precio_3',
                default => 'precio_1',
            })
            ->where('valor_anterior', (string) $precio)
            ->where('created_at', '>=', $diferida->vendidaEn->copy()->subDays(self::DIAS_MAXIMOS_SIN_ENVIAR))
            ->exists();
    }

    /**
     * «Dame $20 de queso» (decisión 92): el peso se guarda en gramos, así que precio × peso casi nunca da el importe
     * exacto ($20 de queso de $172 = 116 g = $19.95). La pantalla calcula el peso hacia abajo y se cobra lo que pidió
     * el cliente, solo en artículos que se venden con decimales, y nunca menos de lo que vale ese peso ni más de un
     * gramo arriba: así no sirve para cobrar de menos (eso es un descuento y pide permiso).
     */
    private function importePedido(Articulo $a, string $precio, BigDecimal $cantidad, mixed $importe, int $i): ?string
    {
        if ($importe === null || $importe === '') {
            return null;
        }

        if (! $a->unidad->permite_decimales) {
            throw ValidationException::withMessages(["lineas.$i.importe" => "«{$a->descripcion}» se cobra por pieza, no por importe."]);
        }

        $pedido = BigDecimal::of((string) $importe)->toScale(2, RoundingMode::HalfUp);
        $porPeso = BigDecimal::of($precio)->multipliedBy($cantidad)->toScale(2, RoundingMode::HalfUp);
        $unGramo = BigDecimal::max(BigDecimal::of($precio)->multipliedBy('0.001')->toScale(2, RoundingMode::Up), BigDecimal::of('0.01'));
        $diferencia = $pedido->minus($porPeso);

        if ($diferencia->isNegative() || $diferencia->isGreaterThan($unGramo)) {
            $precioTexto = number_format((float) $precio, 2);
            throw ValidationException::withMessages(["lineas.$i.importe" => "El importe de «{$a->descripcion}» no corresponde a su peso con el precio actual (\${$precioTexto} por {$a->unidad->abreviatura}). Ábrelo y vuelve a escribir lo que paga el cliente."]);
        }

        return (string) $pedido;
    }

    /** @param  list<array<string, mixed>>  $lineas */
    private function autorizar(User $usuario, array $lineas, array $descuentoGlobal): void
    {
        abort_unless($usuario->can('ventas.cobrar'), 403, 'No tienes permiso para cobrar ventas.');

        $conDescuento = collect($lineas)->contains(fn ($l) => ! empty($l['descuento_tipo']) && ! empty($l['descuento_valor']) && (float) $l['descuento_valor'] > 0)
            || (! empty($descuentoGlobal['tipo']) && ! empty($descuentoGlobal['valor']) && (float) $descuentoGlobal['valor'] > 0);

        if ($conDescuento && ! $usuario->can('ventas.descuento')) {
            throw ValidationException::withMessages(['descuento' => 'No tienes permiso para aplicar descuentos.']);
        }
    }

    /**
     * @param  list<array<string, mixed>>  $lineas
     * @param  list<array<string, mixed>>  $pagos
     *
     * @throws ValidationException
     */
    private function validar(Caja $caja, array $lineas, array $pagos, array $descuentoGlobal, int $lista, ?DatosDiferida $diferida = null): void
    {
        if (! $caja->activa || $caja->trashed()) {
            throw ValidationException::withMessages(['caja' => 'Esta caja está desactivada.']);
        }

        $this->validarLineas($lineas, $descuentoGlobal, $lista, $diferida !== null);

        if ($diferida) {
            $this->validarDiferida($lineas, $diferida);
        }

        // Sin internet no se puede comprobar el saldo de un cliente: lo diferido nunca es a crédito.
        $formas = $diferida ? array_values(array_diff(FormaPago::valores(), [FormaPago::Credito->value])) : FormaPago::valores();

        Validator::make(
            ['pagos' => $pagos],
            [
                'pagos' => ['required', 'array', 'min:1', 'max:6'],
                'pagos.*.forma' => ['required', Rule::in($formas)],
                'pagos.*.monto' => ['required', 'numeric', 'gt:0', 'max:99999999'],
                'pagos.*.referencia' => ['nullable', 'string', 'max:60'],
            ],
            [
                'pagos.required' => 'Indica con qué se paga.',
                'pagos.*.monto.gt' => 'Cada pago debe ser mayor que cero.',
            ],
        )->validate();

        // El descuento por pagar en efectivo solo vale si TODO se paga en efectivo.
        if (($descuentoGlobal['motivo'] ?? null) === self::MOTIVO_EFECTIVO && collect($pagos)->contains(fn ($p) => ($p['forma'] ?? null) !== FormaPago::Efectivo->value)) {
            throw ValidationException::withMessages(['descuento' => 'El descuento por pago en efectivo solo aplica si toda la venta se paga en efectivo.']);
        }
    }

    /**
     * @param  list<array<string, mixed>>  $lineas
     *
     * @throws ValidationException
     */
    private function validarDiferida(array $lineas, DatosDiferida $diferida): void
    {
        Validator::make(
            ['lineas' => $lineas],
            ['lineas.*.precio' => ['required', 'numeric', 'min:0', 'max:99999999']],
            ['lineas.*.precio.required' => 'Falta el precio con el que se cobró un artículo.'],
        )->validate();

        // Un margen de unos minutos por si el reloj del equipo va adelantado.
        if ($diferida->vendidaEn->gt(now()->addMinutes(5))) {
            throw ValidationException::withMessages(['vendida_en' => 'La fecha de la venta está en el futuro: revisa la hora del equipo.']);
        }

        // Sin límite hacia atrás, una fecha vieja serviría para cobrar con un precio antiguo sin permiso de descuentos
        // (y la venta caería en un día ya reportado). Una caja sin enviar por más de una semana la registra un supervisor.
        if ($diferida->vendidaEn->lt(now()->subDays(self::DIAS_MAXIMOS_SIN_ENVIAR))) {
            throw ValidationException::withMessages(['vendida_en' => 'La venta tiene más de '.self::DIAS_MAXIMOS_SIN_ENVIAR.' días sin enviarse: pide a un supervisor que la registre.']);
        }
    }

    /**
     * @param  list<array<string, mixed>>  $lineas
     * @param  array<string, mixed>  $descuentoGlobal
     *
     * @throws ValidationException
     */
    private function validarLineas(array $lineas, array $descuentoGlobal, int $lista, bool $diferida = false): void
    {
        // Una venta diferida ya ocurrió: el artículo pudo desactivarse o borrarse mientras la caja no tenía internet.
        $existe = $diferida
            ? Rule::exists('articulos', 'id')
            : Rule::exists('articulos', 'id')->whereNull('deleted_at')->where('activo', true);

        Validator::make(
            ['lineas' => $lineas, 'descuento_global' => $descuentoGlobal, 'lista' => $lista],
            [
                'lineas' => ['required', 'array', 'min:1', 'max:300'],
                'lineas.*.articulo_id' => ['required', $existe],
                'lineas.*.cantidad' => ['required', 'numeric', 'gt:0', 'max:999999'],
                'lineas.*.descuento_tipo' => ['nullable', Rule::in(['pct', 'monto'])],
                'lineas.*.descuento_valor' => ['nullable', 'numeric', 'min:0', 'max:99999999'],
                'lineas.*.importe' => ['nullable', 'numeric', 'gt:0', 'max:99999999'],
                'descuento_global.tipo' => ['nullable', Rule::in(['pct', 'monto'])],
                'descuento_global.valor' => ['nullable', 'numeric', 'min:0', 'max:99999999'],
                'descuento_global.motivo' => ['nullable', Rule::in([self::MOTIVO_EFECTIVO])],
                'lista' => ['required', Rule::in([1, 2, 3])],
            ],
            [
                'lineas.required' => 'Agrega al menos un artículo a la venta.',
                'lineas.min' => 'Agrega al menos un artículo a la venta.',
                'lineas.*.articulo_id.exists' => 'Uno de los artículos ya no está disponible.',
                'lineas.*.cantidad.gt' => 'La cantidad debe ser mayor que cero.',
            ],
        )->after(function ($v) use ($lineas, $descuentoGlobal) {
            foreach ($lineas as $i => $l) {
                if (($l['descuento_tipo'] ?? null) === 'pct' && is_numeric($l['descuento_valor'] ?? null) && (float) $l['descuento_valor'] > 100) {
                    $v->errors()->add("lineas.$i.descuento_valor", 'El descuento no puede ser mayor al 100%.');
                }
            }

            if (($descuentoGlobal['motivo'] ?? null) === self::MOTIVO_EFECTIVO && ($descuentoGlobal['tipo'] ?? null) !== 'pct') {
                $v->errors()->add('descuento_global.motivo', 'El descuento por pago en efectivo es un porcentaje.');
            }

            if (($descuentoGlobal['tipo'] ?? null) === 'pct' && is_numeric($descuentoGlobal['valor'] ?? null) && (float) $descuentoGlobal['valor'] > 100) {
                $v->errors()->add('descuento_global.valor', 'El descuento no puede ser mayor al 100%.');
            }
        })->validate();
    }

    /** @param  Collection<int, Articulo>  $articulos */
    private function validarArticulos($articulos, array $lineas, bool $diferida = false): void
    {
        foreach ($lineas as $i => $l) {
            $a = $articulos[(int) $l['articulo_id']] ?? null;

            if (! $a || (! $diferida && ! $a->activo)) {
                throw ValidationException::withMessages(["lineas.$i.articulo_id" => 'Uno de los artículos ya no está disponible.']);
            }

            if (! $a->unidad->permite_decimales && CalculadoraPrecios::tieneDecimales((string) $l['cantidad'])) {
                throw ValidationException::withMessages(["lineas.$i.cantidad" => "«{$a->descripcion}» solo se vende por piezas completas."]);
            }

            if (BigDecimal::of(trim((string) $l['cantidad']))->toScale(3, RoundingMode::HalfUp)->isZero()) {
                throw ValidationException::withMessages(["lineas.$i.cantidad" => 'La cantidad es demasiado pequeña (mínimo 0.001).']);
            }
        }
    }

    /** Con la opción apagada no se puede vender más de lo que hay. */
    private function validarExistencias($articulos, array $lineas): void
    {
        if (Configuracion::actual()->vender_sin_existencia) {
            return;
        }

        foreach ($this->sinExistenciaSuficiente($articulos, $lineas) as ['articulo' => $a]) {
            throw ValidationException::withMessages([
                'existencia' => "No hay suficiente existencia de «{$a->descripcion}» (hay ".Numero::cantidad($a->existencia).').',
            ]);
        }
    }

    /**
     * Artículos con inventario cuya existencia no alcanza para lo pedido (las líneas del mismo artículo se suman).
     *
     * @param  Collection<int, Articulo>  $articulos
     * @param  list<array<string, mixed>>  $lineas
     * @return list<array{articulo: Articulo, pedido: BigDecimal}>
     */
    private function sinExistenciaSuficiente($articulos, array $lineas): array
    {
        $pedido = [];
        foreach ($lineas as $l) {
            $id = (int) $l['articulo_id'];
            $pedido[$id] = ($pedido[$id] ?? BigDecimal::zero())->plus(trim((string) $l['cantidad']));
        }

        $faltantes = [];
        foreach ($pedido as $id => $cantidad) {
            $a = $articulos[$id];

            if ($a->inventariable && BigDecimal::of((string) $a->existencia)->isLessThan($cantidad)) {
                $faltantes[] = ['articulo' => $a, 'pedido' => $cantidad];
            }
        }

        return $faltantes;
    }

    private function precio(Articulo $articulo, int $lista): string
    {
        $precio = match ($lista) {
            2 => $articulo->precio_2,
            3 => $articulo->precio_3,
            default => $articulo->precio_1,
        };

        return (string) ($precio ?? $articulo->precio_1);
    }

    /**
     * Reparte los pagos: tarjeta y transferencia se cobran exactos; el efectivo cubre el resto
     * y lo que sobre se regresa como cambio.
     *
     * @param  list<array{forma: string, monto: string, referencia?: ?string}>  $pagos
     * @return array{0: list<array<string, mixed>>, 1: BigDecimal, 2: BigDecimal, 3: BigDecimal} pagos, efectivo recibido, cambio y total a crédito
     *
     * @throws ValidationException
     */
    private function resolverPagos(array $pagos, BigDecimal $total): array
    {
        $sinEfectivo = BigDecimal::zero();
        $recibido = BigDecimal::zero();
        $credito = BigDecimal::zero()->toScale(2);
        $aplicados = [];

        foreach ($pagos as $p) {
            $monto = BigDecimal::of((string) $p['monto'])->toScale(2, RoundingMode::HalfUp);

            if ($p['forma'] === 'efectivo') {
                $recibido = $recibido->plus($monto);

                continue;
            }

            if ($p['forma'] === 'credito') {
                $credito = $credito->plus($monto);
            }

            $sinEfectivo = $sinEfectivo->plus($monto);
            $aplicados[] = ['forma' => $p['forma'], 'monto' => (string) $monto, 'referencia' => ($p['referencia'] ?? null) ?: null];
        }

        if ($sinEfectivo->isGreaterThan($total)) {
            throw ValidationException::withMessages(['pagos' => 'Los pagos con tarjeta, transferencia o crédito no pueden ser mayores al total.']);
        }

        $efectivoAplicado = $total->minus($sinEfectivo);

        if ($recibido->isLessThan($efectivoAplicado)) {
            throw ValidationException::withMessages(['pagos' => 'Falta dinero: todavía faltan $'.$efectivoAplicado->minus($recibido).' por cobrar.']);
        }

        if ($efectivoAplicado->isZero() && $recibido->isPositive()) {
            throw ValidationException::withMessages(['pagos' => 'El total ya está cubierto con tarjeta o transferencia; quita el efectivo.']);
        }

        if ($efectivoAplicado->isPositive()) {
            array_unshift($aplicados, ['forma' => 'efectivo', 'monto' => (string) $efectivoAplicado, 'referencia' => null]);
        }

        return [$aplicados, $recibido, $recibido->minus($efectivoAplicado), $credito];
    }

    /** El crédito exige un cliente activo con límite y saldo suficiente (el cliente ya viene bloqueado). */
    private function validarCredito(?Cliente $cliente, BigDecimal $credito): void
    {
        if (! $credito->isPositive()) {
            return;
        }

        if (! $cliente) {
            throw ValidationException::withMessages(['pagos' => 'Para vender a crédito elige primero al cliente.']);
        }

        if (! $cliente->tieneCredito()) {
            throw ValidationException::withMessages(['pagos' => "{$cliente->nombre} no tiene crédito autorizado."]);
        }

        if ($credito->isGreaterThan($cliente->disponible())) {
            throw ValidationException::withMessages(['pagos' => 'Excede el crédito disponible de '.$cliente->nombre.': le quedan $'.$cliente->disponible().'.']);
        }
    }
}
