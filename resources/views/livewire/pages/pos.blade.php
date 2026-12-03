<?php

use App\Actions\Articulos\GuardarArticulo;
use App\Actions\Ventas\RegistrarVenta;
use App\Enums\TipoImpuesto;
use App\Http\Controllers\PosController;
use App\Models\Caja;
use App\Models\Cliente;
use App\Models\Configuracion;
use App\Models\Departamento;
use App\Models\Turno;
use App\Models\Impuesto;
use App\Models\UnidadMedida;
use App\Models\Venta;
use App\Models\VentaEnEspera;
use App\Services\ColaImpresion;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Renderless;
use Livewire\Volt\Component;
use Symfony\Component\HttpKernel\Exception\HttpException;

new #[Layout('layouts.pos')] class extends Component
{
    #[Locked]
    public ?int $cajaId = null;

    public function mount(): void
    {
        $this->authorize('ventas.cobrar');

        // La caja la define el turno abierto del usuario.
        $this->cajaId = $this->turno?->caja_id;
    }

    #[Computed]
    public function turno(): ?Turno
    {
        return Turno::abiertoDe(auth()->user());
    }

    #[Computed]
    public function caja(): ?Caja
    {
        return $this->turno?->caja;
    }

    #[Computed]
    public function puedeAlta(): bool
    {
        $u = auth()->user();

        return $u->can('articulos.crear') && $u->can('articulos.editar_precio');
    }

    #[Computed]
    public function departamentos()
    {
        return Departamento::query()->activos()->orderBy('nombre')->get(['id', 'nombre']);
    }

    #[Computed]
    public function unidades()
    {
        return UnidadMedida::query()->activas()->orderBy('nombre')->get(['id', 'nombre', 'abreviatura']);
    }

    #[Computed]
    public function ivas()
    {
        return Impuesto::query()->activos()->where('tipo', TipoImpuesto::Iva)->orderBy('nombre')->get(['id', 'nombre']);
    }

    /** @return array<string, mixed> */
    public function configuracionJs(): array
    {
        return [
            'cajaId' => $this->cajaId,
            'serie' => $this->caja?->serie,
            'usuarioId' => auth()->id(),
            'usuarioNombre' => auth()->user()->name,
            'tienda' => Configuracion::actual()->nombre_tienda,
            'cajaNombre' => $this->caja?->nombre,
            'anchoPapel' => $this->caja?->ancho_papel ?? 58,
            'formasPago' => collect(\App\Enums\FormaPago::cases())->mapWithKeys(fn ($f) => [$f->value => $f->etiqueta()])->all(),
            'lista' => 1,
            // Direcciones relativas (sin dominio): detrás de un túnel o proxy el dominio y el https pueden no coincidir y el navegador bloquearía las consultas.
            'urlBuscar' => route('pos.buscar', absolute: false),
            'urlPorIds' => route('pos.por-ids', absolute: false),
            'urlRapidos' => route('pos.rapidos', absolute: false),
            // Venta sin internet (decisión 95): catálogo que se guarda en la caja y envío de las ventas cobradas sin red.
            'urlCatalogo' => route('pos.catalogo', absolute: false),
            'urlSincronizar' => route('pos.sincronizar', absolute: false),
            'departamentosRapidos' => $this->departamentos->map(fn ($d) => ['id' => (string) $d->id, 'nombre' => $d->nombre])->all(),
            'urlTicket' => route('ventas.ticket', ['venta' => '__ID__'], absolute: false),
            'urlTicketTexto' => route('ventas.ticket-texto', ['venta' => '__ID__'], absolute: false),
            'urlTicketPdf' => route('ventas.ticket-pdf', ['venta' => '__ID__'], absolute: false),
            'urlTicketEscPos' => route('ventas.ticket-escpos', ['venta' => '__ID__'], absolute: false),
            'urlImpresiones' => route('impresiones.pendientes', absolute: false),
            'urlImpresion' => '/venta/impresiones/__ID__/__ACCION__',
            'puedeDescuento' => auth()->user()->can('ventas.descuento'),
            'descuentoEfectivoPct' => (float) Configuracion::actual()->descuento_efectivo_pct,
            'puedeCliente' => auth()->user()->can('clientes.ver'),
            'puedeAlta' => $this->puedeAlta,
            'autoImprimir' => (bool) $this->caja?->imprimir_automatico,
            'venderSinExistencia' => (bool) Configuracion::actual()->vender_sin_existencia,
            'iva16' => (string) ($this->ivas->firstWhere('nombre', 'IVA 16%')?->id ?? ''),
            'depto' => (string) ($this->departamentos->first()?->id ?? ''),
            'unidad' => (string) ($this->unidades->firstWhere('abreviatura', 'pza')?->id ?? $this->unidades->first()?->id ?? ''),
        ];
    }

    // Los métodos que llama la caja con $wire llevan #[Renderless]: la pantalla la maneja Alpine y solo usa lo que
    // devuelven; sin él, cada llamada vuelve a pintar toda la vista y la manda completa al navegador (PosRenderlessTest).

    /** Totales exactos del servidor para mostrar en la pantalla de cobro. */
    #[Renderless]
    public function previsualizar(array $lineas, array $descuento, int $lista, ?int $clienteId = null): array
    {
        try {
            $cliente = $this->cliente($clienteId);
            $r = app(RegistrarVenta::class)->calcular(auth()->user(), $this->limpiarLineas($lineas), $this->limpiarDescuento($descuento), $lista, $cliente);
        } catch (ValidationException|HttpException $e) {
            return ['ok' => false, 'mensaje' => $this->mensaje($e)];
        }

        return [
            'ok' => true, 'total' => $r['total'], 'descuento' => $r['descuento'], 'subtotal' => $r['subtotal'], 'impuestos' => $r['impuestos'],
            'disponible' => $cliente?->tieneCredito() ? $cliente->disponible() : '0.00',
        ];
    }

    /**
     * `$uuid` lo genera la caja al confirmar el cobro. Si la respuesta se pierde (se cayó el internet justo ahí) y la caja
     * reenvía la venta, aquí o al sincronizarla se devuelve la que ya existe en lugar de cobrar dos veces (decisión 95).
     */
    #[Renderless]
    public function cobrar(array $lineas, array $pagos, array $descuento, int $lista, ?int $clienteId = null, ?string $uuid = null): array
    {
        $caja = $this->caja;

        if (! $caja) {
            return ['ok' => false, 'mensaje' => 'Abre tu turno de caja antes de vender.'];
        }

        $uuid = is_string($uuid) && Str::isUuid($uuid) ? strtolower($uuid) : null;

        if ($uuid && $existente = Venta::query()->where('uuid', $uuid)->first()) {
            return $this->respuestaVenta($existente);
        }

        try {
            $venta = app(RegistrarVenta::class)(
                $caja,
                auth()->user(),
                $this->limpiarLineas($lineas),
                $this->limpiarPagos($pagos),
                $this->limpiarDescuento($descuento),
                $lista,
                $this->cliente($clienteId),
                uuid: $uuid,
            );
        } catch (ValidationException|HttpException $e) {
            return ['ok' => false, 'mensaje' => $this->mensaje($e)];
        } catch (UniqueConstraintViolationException) {
            // Dos envíos simultáneos de la misma venta: gana el primero.
            $existente = $uuid ? Venta::query()->where('uuid', $uuid)->first() : null;

            return $existente ? $this->respuestaVenta($existente) : ['ok' => false, 'mensaje' => 'No se pudo registrar la venta; intenta de nuevo.'];
        }

        return $this->respuestaVenta($venta);
    }

    /** @return array<string, mixed> */
    private function respuestaVenta(Venta $venta): array
    {
        // Una venta con el mismo identificador de otro vendedor no se entrega a quien la pide.
        if ($venta->user_id !== auth()->id()) {
            return ['ok' => false, 'mensaje' => 'Esa venta ya fue registrada por otro usuario.'];
        }

        return [
            'ok' => true,
            'id' => $venta->id,
            'folio' => $venta->folio,
            'total' => $venta->total,
            'recibido' => $venta->efectivo_recibido,
            'cambio' => $venta->cambio,
        ];
    }

    // ─── Clientes ───────────────────────────────────────────────────────────────
    /** Búsqueda de clientes para la venta (por nombre o teléfono). */
    #[Renderless]
    public function buscarClientes(string $texto): array
    {
        if (! auth()->user()->can('clientes.ver')) {
            return [];
        }

        $texto = trim($texto);

        if (mb_strlen($texto) < 2) {
            return [];
        }

        $patron = '%'.addcslashes($texto, '%_\\').'%';

        return Cliente::query()->activos()
            ->where(fn ($q) => $q->where('nombre', 'like', $patron)->orWhere('telefono', 'like', $patron))
            ->orderBy('nombre')->limit(10)->get()
            ->map(fn (Cliente $c) => [
                'id' => $c->id,
                'nombre' => $c->nombre,
                'telefono' => $c->telefono,
                'lista' => $c->lista_precios,
                'credito' => $c->tieneCredito(),
                'saldo' => $c->saldo,
                'disponible' => $c->tieneCredito() ? $c->disponible() : '0.00',
            ])->all();
    }

    /** @throws ValidationException */
    private function cliente(?int $id): ?Cliente
    {
        if (! $id) {
            return null;
        }

        abort_unless(auth()->user()->can('clientes.ver'), 403, 'No tienes permiso para vender a clientes.');

        $cliente = Cliente::query()->activos()->find($id);

        if (! $cliente) {
            throw ValidationException::withMessages(['cliente' => 'Ese cliente ya no está disponible.']);
        }

        return $cliente;
    }

    /** Pide que el ticket de una venta se imprima en la caja (lo atiende la pantalla de la PC de esa caja). */
    #[Renderless]
    public function pedirImpresion(int $ventaId): array
    {
        $this->authorize('ventas.cobrar');

        try {
            $venta = Venta::query()->findOrFail($ventaId);
            $pedido = app(ColaImpresion::class)->solicitar($venta, auth()->user());
        } catch (ValidationException|HttpException $e) {
            return ['ok' => false, 'mensaje' => $this->mensaje($e)];
        }

        return ['ok' => true, 'mensaje' => $pedido->caja?->impresion_pedidos === Caja::PEDIDOS_AVISO
            ? 'Pedido enviado: la caja avisará para imprimir el ticket.'
            : 'Pedido enviado: el ticket se imprimirá en la caja en unos segundos.'];
    }

    // ─── Ventas en espera ───────────────────────────────────────────────────────
    #[Renderless]
    public function guardarEspera(array $lineas, array $descGlobal, ?string $nombre): array
    {
        $this->authorize('ventas.cobrar');

        $limpias = collect($lineas)->take(300)->map(fn ($l) => [
            'id' => (int) ($l['id'] ?? 0),
            'clave' => (string) ($l['clave'] ?? ''),
            'descripcion' => (string) ($l['descripcion'] ?? ''),
            'unidad' => (string) ($l['unidad'] ?? ''),
            'decimales' => (bool) ($l['decimales'] ?? false),
            'granel' => (bool) ($l['granel'] ?? false),
            'inventariable' => (bool) ($l['inventariable'] ?? true),
            'existencia' => (string) ($l['existencia'] ?? '0'),
            'precios' => array_slice(array_map(fn ($p) => $p === null ? null : (string) $p, (array) ($l['precios'] ?? [])), 0, 3),
            'cantidad' => (string) ($l['cantidad'] ?? '1'),
            'descTipo' => in_array($l['descTipo'] ?? '', ['pct', 'monto'], true) ? $l['descTipo'] : '',
            'descValor' => is_numeric($l['descValor'] ?? null) ? (string) $l['descValor'] : '',
            'importeFijo' => is_numeric($l['importeFijo'] ?? null) ? (string) $l['importeFijo'] : '',
        ])->filter(fn ($l) => $l['id'] > 0 && is_numeric($l['cantidad']) && (float) $l['cantidad'] > 0)->values()->all();

        if ($limpias === []) {
            return ['ok' => false, 'mensaje' => 'No hay nada que guardar.'];
        }

        if (VentaEnEspera::query()->where('caja_id', $this->cajaId)->count() >= 30) {
            return ['ok' => false, 'mensaje' => 'Ya hay demasiadas ventas en espera. Termina o descarta alguna.'];
        }

        VentaEnEspera::query()->create([
            'caja_id' => $this->cajaId,
            'user_id' => auth()->id(),
            'nombre' => $nombre ? mb_substr(trim($nombre), 0, 60) : null,
            'carrito' => ['lineas' => $limpias, 'descGlobal' => $this->limpiarDescuentoUi($descGlobal)],
            'total' => 0,
        ]);

        return ['ok' => true];
    }

    #[Renderless]
    public function listarEsperas(): array
    {
        $this->authorize('ventas.cobrar');

        return VentaEnEspera::query()->with('usuario:id,name')->where('caja_id', $this->cajaId)->latest()->get()
            ->map(fn ($e) => [
                'id' => $e->id,
                'nombre' => $e->nombre,
                'piezas' => count($e->carrito['lineas'] ?? []),
                'usuario' => $e->usuario?->name,
                'hora' => $e->created_at->format('H:i'),
            ])->all();
    }

    #[Renderless]
    public function recuperarEspera(int $id): array
    {
        $this->authorize('ventas.cobrar');

        $espera = VentaEnEspera::query()->where('caja_id', $this->cajaId)->find($id);

        if (! $espera) {
            return ['ok' => false, 'mensaje' => 'Esa venta ya no está en espera.'];
        }

        $datos = $espera->carrito;
        $espera->delete();

        return ['ok' => true, 'lineas' => $datos['lineas'] ?? [], 'descGlobal' => $datos['descGlobal'] ?? ['tipo' => '', 'valor' => '']];
    }

    #[Renderless]
    public function descartarEspera(int $id): void
    {
        $this->authorize('ventas.cobrar');

        VentaEnEspera::query()->where('caja_id', $this->cajaId)->whereKey($id)->delete();
    }

    // ─── Alta rápida de artículo ────────────────────────────────────────────────
    #[Renderless]
    public function altaRapida(array $datos): array
    {
        if (! $this->puedeAlta) {
            return ['ok' => false, 'mensaje' => 'No tienes permiso para dar de alta artículos.'];
        }

        try {
            $articulo = app(GuardarArticulo::class)(null, [
                'clave' => $datos['clave'] ?? '',
                'descripcion' => $datos['descripcion'] ?? '',
                'departamento_id' => $datos['departamento_id'] ?? null,
                'unidad_medida_id' => $datos['unidad_medida_id'] ?? null,
                'costo' => '0',
                'precio_1' => $datos['precio'] ?? '',
                'impuestos' => array_filter([$datos['iva_id'] ?? null]),
                'inventariable' => true,
                'granel' => false,
                'activo' => true,
            ], auth()->user(), true);
        } catch (ValidationException $e) {
            return ['ok' => false, 'mensaje' => $this->mensaje($e)];
        }

        return ['ok' => true, 'articulo' => PosController::articuloJson($articulo)];
    }

    // ─── Ayudas ─────────────────────────────────────────────────────────────────
    /** @return list<array<string, mixed>> */
    private function limpiarLineas(array $lineas): array
    {
        return collect($lineas)->take(300)->map(fn ($l) => [
            'articulo_id' => $l['articulo_id'] ?? null,
            'cantidad' => (string) ($l['cantidad'] ?? ''),
            'descuento_tipo' => $l['descuento_tipo'] ?? null,
            'descuento_valor' => $l['descuento_valor'] ?? null,
            'importe' => isset($l['importe']) && is_numeric($l['importe']) ? (string) $l['importe'] : null,
        ])->values()->all();
    }

    /** @return list<array<string, mixed>> */
    private function limpiarPagos(array $pagos): array
    {
        return collect($pagos)->take(6)->map(fn ($p) => [
            'forma' => (string) ($p['forma'] ?? ''),
            'monto' => (string) ($p['monto'] ?? ''),
            'referencia' => isset($p['referencia']) ? mb_substr((string) $p['referencia'], 0, 60) : null,
        ])->values()->all();
    }

    /** @return array<string, mixed> */
    private function limpiarDescuento(array $d): array
    {
        if (! in_array($d['tipo'] ?? null, ['pct', 'monto'], true)) {
            return [];
        }

        $limpio = ['tipo' => $d['tipo'], 'valor' => (string) ($d['valor'] ?? '')];

        // Descuento por pagar en efectivo: el servidor comprueba que todos los pagos sean en efectivo.
        if (($d['motivo'] ?? null) === RegistrarVenta::MOTIVO_EFECTIVO) {
            $limpio['motivo'] = RegistrarVenta::MOTIVO_EFECTIVO;
        }

        return $limpio;
    }

    /** @return array{tipo: string, valor: string} */
    private function limpiarDescuentoUi(array $d): array
    {
        return in_array($d['tipo'] ?? '', ['pct', 'monto'], true) && is_numeric($d['valor'] ?? null)
            ? ['tipo' => $d['tipo'], 'valor' => (string) $d['valor']]
            : ['tipo' => '', 'valor' => ''];
    }

    private function mensaje(ValidationException|HttpException $e): string
    {
        return $e instanceof ValidationException
            ? (string) collect($e->errors())->flatten()->first()
            : ($e->getMessage() ?: 'No tienes permiso para esta acción.');
    }
}; ?>

<div x-data="pos(@js($this->configuracionJs()))" x-on:keydown.window="teclado($event)" x-on:codigo-escaneado.window="$event.detail.destino === 'pos-buscar' && codigoDeBuscar($event.detail.codigo)" class="flex h-dvh flex-col bg-papel">
    @if (! $this->caja)
        <div class="grid flex-1 place-items-center p-6">
            <x-empty icono="cash-register" titulo="Abre tu turno para empezar a vender" texto="Antes de cobrar necesitas abrir tu turno de caja con el fondo inicial.">
                <div class="flex flex-wrap justify-center gap-3">
                    @can('caja.abrir')
                        <a href="{{ route('caja') }}" wire:navigate class="rounded-lg bg-rosa-500 active:bg-rosa-700 px-4 py-2.5 text-sm font-extrabold uppercase tracking-wide text-white">Abrir mi turno</a>
                    @endcan
                    <a href="{{ route('dashboard') }}" wire:navigate class="rounded-lg border border-anil-200 px-4 py-2.5 text-sm font-semibold text-anil-800">Volver al inicio</a>
                </div>
            </x-empty>
        </div>
    @else
        {{-- Barra superior --}}
        <header class="zona-vino flex h-14 shrink-0 items-center gap-2 border-b border-anil-100 bg-white px-2 text-tinta sm:gap-3 sm:px-4">
            <a href="{{ route('dashboard') }}" wire:navigate class="grid size-11 shrink-0 place-items-center rounded-lg text-anil-600 hover:bg-anil-50" aria-label="Salir de la caja" title="Salir de la caja">
                <x-phosphor-arrow-left-bold class="size-5" />
            </a>
            <x-application-logo class="hidden size-7 shrink-0 text-rosa-500 sm:block" />
            <div class="min-w-0 leading-tight">
                <p class="truncate font-display text-sm font-extrabold [font-stretch:115%]">{{ \App\Models\Configuracion::actual()->nombre_tienda }}</p>
                <p class="rotulo">{{ $this->caja->nombre }}</p>
            </div>
            <div class="ml-auto flex items-center gap-1">
                <span class="mr-2 hidden text-sm text-anil-600 md:block">{{ auth()->user()->name }}</span>
                {{-- Ventas cobradas sin internet que todavía no se envían (decisión 95) --}}
                <button type="button" x-show="ventasLocales.lista.length" x-cloak x-on:click="abrirVentasLocales()"
                        class="inline-flex h-11 shrink-0 items-center gap-1.5 rounded-lg px-2.5 text-sm font-bold hover:bg-anil-50"
                        :class="ventasConError || ['sesion', 'turno'].includes(ventasLocales.detenido) ? 'text-peligro' : 'text-anil-600'"
                        x-bind:aria-label="ventasLocales.lista.length + ' ventas guardadas sin enviar'" x-bind:title="ventasLocales.lista.length + ' ventas guardadas sin enviar'">
                    <x-phosphor-cloud-arrow-up-bold class="size-5" x-bind:class="ventasLocales.enviando && 'animate-pulse'" />
                    <span class="rounded-full bg-etiqueta px-2 py-0.5 text-xs text-anil-950" x-text="ventasLocales.lista.length"></span>
                </button>
                {{-- Impresora Bluetooth directa: punto verde si está conectada; al tocarla conecta (solo con el interruptor de «Atajos» activo) --}}
                <button type="button" x-show="imprimeBt" x-cloak x-on:click="tocarImpresoraBt()" x-bind:disabled="impresoraBt.conectando"
                        class="relative grid size-11 shrink-0 place-items-center rounded-lg text-anil-600 hover:bg-anil-50"
                        x-bind:aria-label="impresoraBt.conectada ? 'Impresora conectada: ' + impresoraBt.nombre : 'Conectar la impresora Bluetooth'"
                        x-bind:title="impresoraBt.conectada ? 'Impresora conectada: ' + impresoraBt.nombre : 'Conectar la impresora Bluetooth'">
                    <x-phosphor-printer-bold class="size-5" x-bind:class="impresoraBt.conectando && 'animate-pulse'" />
                    <span class="absolute right-2 top-2 size-2.5 rounded-full ring-2 ring-white" x-bind:class="impresoraBt.conectada ? 'bg-emerald-500' : 'bg-red-500'"></span>
                </button>
                <x-tema-interruptor variante="icono" />
                <button type="button" x-on:click="modal = 'atajos'" class="grid size-11 place-items-center rounded-lg text-anil-600 hover:bg-anil-50" aria-label="Atajos de teclado" title="Atajos de teclado">
                    <x-phosphor-keyboard-bold class="size-5" />
                </button>
            </div>
        </header>

        {{-- Tickets que pidieron imprimir en esta caja (modo «avisar»): el cajero toca Imprimir --}}
        <div x-show="colaImpresion.modo === 'aviso' && colaImpresion.pendientes.length" x-cloak role="status" aria-live="polite"
             class="flex shrink-0 flex-wrap items-center gap-x-3 gap-y-2 bg-etiqueta px-3 py-2 text-sm font-semibold text-anil-950 sm:px-4">
            <x-phosphor-printer-bold class="size-5 shrink-0" />
            <span class="min-w-0 flex-1">
                Llegó un ticket para imprimir: <span class="font-mono" x-text="colaImpresion.pendientes[0]?.folio"></span>
                <span x-show="colaImpresion.pendientes.length > 1" x-text="'(y ' + (colaImpresion.pendientes.length - 1) + ' más)'"></span>
            </span>
            <button type="button" x-on:click="imprimirPedido(colaImpresion.pendientes[0])" :disabled="colaImpresion.imprimiendo" class="min-h-10 rounded-lg bg-fuerte active:opacity-80 px-4 text-white disabled:opacity-60">Imprimir</button>
            <button type="button" x-on:click="descartarPedido(colaImpresion.pendientes[0])" class="min-h-10 rounded-lg px-3 underline">Descartar</button>
        </div>

        {{-- De 1024 px en adelante (decisión 86): cuadrícula de dos columnas. Izquierda: captura y productos; derecha: botones,
             renglones de la venta, total y Cobrar. section y aside se vuelven «contents» para acomodar a sus hijos en la cuadrícula;
             en el teléfono (y acostado) todo queda como antes. --}}
        <div class="flex min-h-0 flex-1 flex-col apaisado:flex-row lg:grid lg:grid-cols-[minmax(0,1fr)_28rem] lg:grid-rows-[auto_auto_minmax(0,1fr)_auto_auto]">
            {{-- Captura y carrito --}}
            <section class="flex min-h-0 flex-1 flex-col lg:contents">
                <div class="shrink-0 border-b border-anil-100 bg-white p-3 sm:p-4 lg:col-start-1 lg:row-start-1 lg:row-span-2">
                    <div class="relative flex items-stretch gap-2" x-on:focusout="if (!$el.contains($event.relatedTarget)) cerrarSugerencias()">
                        <x-phosphor-barcode-bold class="pointer-events-none absolute left-3.5 top-1/2 size-6 -translate-y-1/2 text-anil-400" />
                        <input x-ref="entrada" x-model="entrada" x-on:input="sugerir()" x-on:keydown.enter.prevent="entrarOElegir()"
                               x-on:keydown.arrow-down="flechaSugerencia($event, 1)" x-on:keydown.arrow-up="flechaSugerencia($event, -1)"
                               role="combobox" aria-autocomplete="list" aria-controls="sugerencias-venta" :aria-expanded="sugerencias.lista.length > 0 && !modal"
                               type="text" inputmode="text" autofocus
                               autocomplete="off" autocapitalize="off" spellcheck="false" aria-label="Código del artículo"
                               placeholder="Escanea o escribe el código  ·  5* para varias piezas"
                               class="block w-full min-w-0 rounded-xl border-2 border-anil-200 bg-white py-3.5 pl-12 pr-4 font-mono text-lg text-tinta placeholder:font-sans placeholder:text-base placeholder:text-anil-300 focus:border-rosa-500 focus:ring-4 focus:ring-rosa-500/15 focus:outline-none">
                        <button type="button" x-on:click="abrirCamara()" aria-label="Escanear con la cámara" title="Escanear con la cámara"
                                class="grid w-14 shrink-0 place-items-center rounded-xl bg-fuerte text-white lg:hidden">
                            <x-phosphor-camera-bold class="size-6" />
                        </button>
                        {{-- Coincidencias mientras se escribe: tocar una la agrega; ↑ ↓ y Enter también; el Enter normal sigue funcionando --}}
                        <ul id="sugerencias-venta" role="listbox" x-show="sugerencias.lista.length && !modal" x-cloak
                            class="absolute inset-x-0 top-full z-30 mt-1.5 max-h-[45dvh] divide-y divide-anil-50 overflow-y-auto rounded-xl border border-anil-200 bg-white shadow-xl">
                            <template x-for="(a, i) in sugerencias.lista" :key="a.id">
                                <li role="option" :aria-selected="sugerencias.enfocado === i">
                                    <button type="button" x-on:mousedown.prevent x-on:click="elegirSugerencia(a)" :class="sugerencias.enfocado === i ? 'bg-rosa-50' : ''"
                                            class="flex min-h-12 w-full items-center justify-between gap-3 px-3.5 py-2 text-left hover:bg-anil-50">
                                        <span class="min-w-0">
                                            <span class="block truncate font-semibold" x-text="a.descripcion"></span>
                                            <span class="block font-mono text-xs text-anil-600" x-text="a.clave"></span>
                                        </span>
                                        <span class="shrink-0 text-right">
                                            <span class="block font-display text-base font-extrabold" x-text="dinero(Math.round(parseFloat(a.precios[0]) * 100))"></span>
                                            <span class="block text-xs text-anil-600" x-show="a.inventariable" x-text="'Existencia ' + (Math.round(parseFloat(a.existencia) * 1000) / 1000)"></span>
                                        </span>
                                    </button>
                                </li>
                            </template>
                        </ul>

                    </div>
                    <div class="mt-2 flex min-h-6 flex-wrap items-center gap-2 text-sm apaisado:min-h-0" aria-live="polite">
                        <template x-if="multiplicador">
                            <span class="inline-flex items-center gap-1 rounded-md bg-rosa-50 px-2 py-0.5 font-mono text-sm font-bold text-rosa-700 ring-1 ring-rosa-100">
                                ×<span x-text="multiplicador"></span>
                            </span>
                        </template>
                        <span x-show="aviso" x-text="aviso" x-cloak
                              :class="{ 'text-red-700 font-semibold': avisoTipo === 'error', 'text-emerald-700 font-semibold': avisoTipo === 'ok', 'text-anil-700': avisoTipo === 'info' }"></span>
                        <button type="button" x-show="codigoSinAlta" x-cloak x-on:click="abrirAlta(codigoSinAlta)"
                                class="inline-flex min-h-9 items-center gap-1.5 rounded-lg border border-rosa-200 bg-rosa-50 px-3 text-sm font-semibold text-rosa-700">
                            <x-phosphor-plus-bold class="size-4" /> Dar de alta «<span x-text="codigoSinAlta"></span>»
                        </button>
                    </div>
                </div>

                {{-- Productos (solo PC y tablet): los más vendidos y una pestaña por departamento; tocar uno lo agrega --}}
                <div class="hidden min-h-0 flex-col bg-papel lg:col-start-1 lg:row-start-3 lg:row-span-3 lg:flex" aria-label="Productos">
                    <div class="flex shrink-0 gap-1.5 overflow-x-auto border-b border-anil-100 bg-white px-4 py-2" role="tablist">
                        <button type="button" role="tab" x-on:click="cargarRapidos('')" :aria-selected="rapidos.depto === ''"
                                :class="rapidos.depto === '' ? 'bg-rosa-600 text-white' : 'text-anil-800 hover:bg-anil-50'"
                                class="inline-flex min-h-10 shrink-0 items-center gap-1.5 rounded-lg px-3.5 text-sm font-semibold">
                            <x-phosphor-star-bold class="size-4" /> Más vendidos
                        </button>
                        <template x-for="d in cfg.departamentosRapidos" :key="d.id">
                            <button type="button" role="tab" x-on:click="cargarRapidos(d.id)" :aria-selected="rapidos.depto === d.id"
                                    :class="rapidos.depto === d.id ? 'bg-rosa-600 text-white' : 'text-anil-800 hover:bg-anil-50'"
                                    class="min-h-10 shrink-0 rounded-lg px-3.5 text-sm font-semibold" x-text="d.nombre"></button>
                        </template>
                    </div>
                    <div class="min-h-0 flex-1 overflow-y-auto p-4">
                        <p x-show="rapidos.cargando && !rapidos.lista.length" class="py-10 text-center text-anil-600">Cargando productos…</p>
                        <p x-show="rapidos.error" x-cloak class="py-10 text-center text-red-700">No se pudieron cargar los productos. <button type="button" class="underline" x-on:click="_rapidosCache = {}; cargarRapidos(rapidos.depto)">Reintentar</button></p>
                        <p x-show="!rapidos.cargando && !rapidos.error && !rapidos.lista.length" x-cloak class="py-10 text-center text-anil-600">No hay productos en este departamento.</p>
                        <div class="grid grid-cols-[repeat(auto-fill,minmax(8.5rem,1fr))] gap-3" :class="rapidos.cargando && 'opacity-60'">
                            <template x-for="a in rapidos.lista" :key="a.id">
                                <button type="button" x-on:click="tocarRapido(a)" :title="a.descripcion"
                                        class="flex flex-col overflow-hidden rounded-xl border border-anil-100 bg-white text-left transition hover:border-rosa-300 active:scale-[0.98]">
                                    <span class="grid aspect-[4/3] place-items-center overflow-hidden bg-anil-50">
                                        <template x-if="a.imagen"><img :src="a.imagen" alt="" loading="lazy" class="size-full object-cover"></template>
                                        <template x-if="!a.imagen"><span class="font-display text-3xl font-extrabold text-rosa-500" x-text="inicialesDe(a.descripcion)"></span></template>
                                    </span>
                                    <span class="flex flex-1 flex-col gap-1 p-2.5">
                                        <span class="line-clamp-2 text-sm font-semibold leading-snug text-tinta" x-text="a.descripcion"></span>
                                        <span class="mt-auto font-display text-base font-extrabold text-anil-900" x-text="dinero(Math.round(parseFloat(a.precios[0]) * 100)) + (a.granel ? '/' + a.unidad : '')"></span>
                                    </span>
                                </button>
                            </template>
                        </div>
                    </div>
                </div>

                <div x-ref="lista" class="min-h-0 flex-1 overflow-y-auto lg:col-start-2 lg:row-start-3 lg:border-l lg:border-anil-100 lg:bg-superficie">
                    <div x-show="!lineas.length" class="grid h-full place-items-center p-6 text-center" x-cloak>
                        <div>
                            <x-phosphor-barcode-bold class="mx-auto size-12 text-anil-200" />
                            <p class="mt-3 font-display text-lg font-extrabold text-anil-900">Escanea el primer artículo</p>
                            <p class="mt-1 text-sm text-anil-700">También puedes buscarlo por nombre con <kbd class="rounded bg-anil-100 px-1.5 py-0.5 font-mono text-xs">F2</kbd><span class="hidden lg:inline"> o tocarlo en los productos</span>.</p>
                        </div>
                    </div>

                    <ul class="divide-y divide-anil-50" x-show="lineas.length" x-cloak>
                        <template x-for="(l, i) in lineas" :key="l.uid">
                            <li :data-sel="sel === i" x-on:click="sel = i"
                                :class="sel === i ? 'bg-rosa-50/70' : 'bg-white'"
                                class="grid grid-cols-[minmax(0,1fr)_auto] items-center gap-x-3 gap-y-2 px-3 py-3 ancha:grid-cols-[minmax(0,1fr)_9.5rem_6rem_6.5rem_5rem] ancha:px-4">
                                <div class="min-w-0">
                                    <p class="truncate font-semibold leading-snug" x-text="l.descripcion"></p>
                                    <p class="mt-0.5 flex flex-wrap items-center gap-x-2 text-xs text-anil-600">
                                        <span class="font-mono" x-text="l.clave"></span>
                                        <span x-show="l.descTipo" class="rounded bg-etiqueta/40 px-1.5 py-0.5 font-semibold text-amber-900"
                                              x-text="'Desc. ' + (l.descTipo === 'pct' ? l.descValor + '%' : dinero(Math.round(l.descValor * 100)))"></span>
                                        <span x-show="cfg.venderSinExistencia === false && l.inventariable && parseFloat(l.existencia) < parseFloat(l.cantidad)" class="font-semibold text-red-700">Sin existencia suficiente</span>
                                    </p>
                                </div>

                                <p class="text-right font-display text-lg font-extrabold ancha:order-last ancha:col-start-4 ancha:text-base" x-text="dinero(totalLinea(l))"></p>

                                <div class="col-span-2 flex items-center justify-between gap-2 ancha:col-span-1 ancha:col-start-2 ancha:row-start-1 ancha:justify-center">
                                    <button type="button" x-on:click.stop="cambiarCantidad(i, -1)" class="grid size-11 place-items-center rounded-lg border border-anil-200 bg-white text-anil-800 active:bg-anil-100 ancha:size-9" aria-label="Quitar una pieza">
                                        <x-phosphor-minus-bold class="size-4" />
                                    </button>
                                    {{-- A granel la cantidad abre la ventana de peso e importe (decisión 89) --}}
                                    <button type="button" x-show="l.granel" x-on:click.stop="abrirPesoLinea(i)"
                                            class="h-11 w-20 rounded-lg border border-anil-200 bg-white px-1 text-center font-mono text-base font-bold text-anil-900 underline decoration-dotted underline-offset-4 active:bg-anil-100 ancha:h-9 ancha:w-[4.75rem]"
                                            :aria-label="'Peso o importe de ' + l.descripcion" x-text="cantidadTexto(l)"></button>
                                    <input type="text" inputmode="decimal" x-show="!l.granel" :value="cantidadTexto(l)" x-on:change="fijarCantidad(i, $event.target.value); $event.target.value = cantidadTexto(l)"
                                           x-on:keydown.enter.stop.prevent="$event.target.blur(); enfocar()" x-on:focus="$event.target.select()"
                                           class="h-11 w-20 rounded-lg border border-anil-200 bg-white px-1 text-center font-mono text-base font-bold focus:border-rosa-500 focus:ring-2 focus:ring-rosa-500/20 ancha:h-9 ancha:w-[4.75rem]" :aria-label="'Cantidad de ' + l.descripcion">
                                    <button type="button" x-on:click.stop="cambiarCantidad(i, 1)" class="grid size-11 place-items-center rounded-lg border border-anil-200 bg-white text-anil-800 active:bg-anil-100 ancha:size-9" aria-label="Agregar una pieza">
                                        <x-phosphor-plus-bold class="size-4" />
                                    </button>
                                    {{-- En teléfono los botones de descuento y quitar van junto a la cantidad --}}
                                    <button type="button" x-on:click.stop="abrirDescuentoLinea(i)" x-show="cfg.puedeDescuento" class="grid size-11 place-items-center rounded-lg border border-anil-200 bg-white text-anil-700 active:bg-anil-100 ancha:hidden" aria-label="Descuento a este artículo">
                                        <x-phosphor-percent-bold class="size-4" />
                                    </button>
                                    <button type="button" x-on:click.stop="quitar(i)" class="grid size-11 place-items-center rounded-lg border border-anil-200 bg-white text-anil-700 active:bg-red-50 ancha:hidden" aria-label="Quitar artículo">
                                        <x-phosphor-trash-bold class="size-4" />
                                    </button>
                                </div>

                                <p class="hidden text-right font-mono text-sm text-anil-700 ancha:col-start-3 ancha:row-start-1 ancha:block" x-text="dinero(precioCents(l)) + '/' + l.unidad"></p>

                                <div class="hidden justify-end gap-1 ancha:col-start-5 ancha:row-start-1 ancha:flex">
                                    <button type="button" x-on:click.stop="abrirDescuentoLinea(i)" x-show="cfg.puedeDescuento" class="grid size-9 place-items-center rounded-lg text-anil-600 hover:bg-anil-100" aria-label="Descuento a este artículo" title="Descuento">
                                        <x-phosphor-percent-bold class="size-4" />
                                    </button>
                                    <button type="button" x-on:click.stop="quitar(i)" class="grid size-9 place-items-center rounded-lg text-anil-600 hover:bg-red-50 hover:text-red-700" aria-label="Quitar artículo" title="Quitar">
                                        <x-phosphor-trash-bold class="size-4" />
                                    </button>
                                </div>
                            </li>
                        </template>
                    </ul>
                </div>
            </section>

            {{-- Resumen y acciones --}}
            <aside class="shrink-0 border-t border-anil-100 bg-white apaisado:flex apaisado:w-64 apaisado:flex-col apaisado:overflow-y-auto apaisado:border-l apaisado:border-t-0 lg:contents">
                <div class="grid grid-cols-5 gap-1.5 border-b border-anil-50 p-2 apaisado:grid-cols-3 lg:col-start-2 lg:row-start-1 lg:grid-cols-3 lg:gap-2 lg:border-l lg:border-anil-100 lg:bg-superficie lg:p-3">
                    <button type="button" x-on:click="abrirBusqueda()" class="flex min-h-12 flex-col items-center justify-center gap-0.5 rounded-lg border border-anil-200 text-[0.6875rem] font-semibold text-anil-800 active:bg-anil-100 lg:min-h-11 lg:flex-row lg:gap-2 lg:text-sm">
                        <x-phosphor-magnifying-glass-bold class="size-5" /> Buscar <span class="hidden font-mono text-anil-500 lg:inline">F2</span>
                    </button>
                    <button type="button" x-on:click="lineas.length ? modal = 'espera-guardar' : avisar('No hay nada que guardar.', 'error')" class="flex min-h-12 flex-col items-center justify-center gap-0.5 rounded-lg border border-anil-200 text-[0.6875rem] font-semibold text-anil-800 active:bg-anil-100 lg:min-h-11 lg:flex-row lg:gap-2 lg:text-sm">
                        <x-phosphor-pause-bold class="size-5" /> Espera <span class="hidden font-mono text-anil-500 lg:inline">F3</span>
                    </button>
                    <button type="button" x-on:click="abrirEsperas()" class="flex min-h-12 flex-col items-center justify-center gap-0.5 rounded-lg border border-anil-200 text-[0.6875rem] font-semibold text-anil-800 active:bg-anil-100 lg:min-h-11 lg:flex-row lg:gap-2 lg:text-sm">
                        <x-phosphor-clock-counter-clockwise-bold class="size-5" /> Recuperar <span class="hidden font-mono text-anil-500 lg:inline">F4</span>
                    </button>
                    <button type="button" x-on:click="abrirDescuentoGeneral()" x-show="cfg.puedeDescuento" class="flex min-h-12 flex-col items-center justify-center gap-0.5 rounded-lg border border-anil-200 text-[0.6875rem] font-semibold text-anil-800 active:bg-anil-100 lg:min-h-11 lg:flex-row lg:gap-2 lg:text-sm">
                        <x-phosphor-percent-bold class="size-5" /> Descuento <span class="hidden font-mono text-anil-500 lg:inline">F6</span>
                    </button>
                    <button type="button" x-on:click="abrirClientes()" x-show="cfg.puedeCliente" :class="cliente ? 'border-rosa-300 bg-rosa-50 text-rosa-700' : 'border-anil-200 text-anil-800'" class="flex min-h-12 flex-col items-center justify-center gap-0.5 rounded-lg border text-[0.6875rem] font-semibold active:bg-anil-100 lg:min-h-11 lg:flex-row lg:gap-2 lg:text-sm">
                        <x-phosphor-user-circle-bold class="size-5" /> Cliente <span class="hidden font-mono text-anil-500 lg:inline">F7</span>
                    </button>
                </div>

                <div x-show="cliente" x-cloak class="mx-2 mt-2 flex items-center justify-between gap-2 rounded-lg bg-rosa-50 px-3 py-2 text-sm lg:col-start-2 lg:row-start-2 lg:mx-0 lg:mt-0 lg:rounded-none lg:border-l lg:border-anil-100 lg:px-4">
                    <div class="min-w-0">
                        <p class="truncate font-semibold text-rosa-700" x-text="cliente?.nombre"></p>
                        <p class="text-xs text-anil-700">
                            <span x-text="'Precio ' + (cliente?.lista || 1)"></span>
                            <span x-show="cliente?.credito"> · Crédito disponible <strong x-text="cliente ? dinero(Math.round(parseFloat(cliente.disponible) * 100)) : ''"></strong></span>
                        </p>
                    </div>
                    <button type="button" x-on:click="quitarCliente()" class="grid size-9 shrink-0 place-items-center rounded-lg text-anil-600 hover:bg-white" aria-label="Quitar cliente"><x-phosphor-x-bold class="size-4" /></button>
                </div>

                <div class="flex items-end justify-between gap-3 px-4 pb-1 pt-3 lg:col-start-2 lg:row-start-4 lg:flex-col lg:items-stretch lg:gap-1 lg:border-l lg:border-t lg:border-anil-100 lg:bg-superficie lg:px-5 lg:pt-4">
                    <dl class="hidden space-y-1 text-sm text-anil-700 lg:block">
                        <div class="flex justify-between"><dt>Artículos</dt><dd class="font-mono" x-text="lineas.length + ' (' + (Math.round(piezas * 1000) / 1000) + ' pzas)'"></dd></div>
                        <div class="flex justify-between" x-show="descuentoTotal > 0" x-cloak><dt>Descuento</dt><dd class="font-mono text-emerald-700" x-text="'−' + dinero(descuentoTotal)"></dd></div>
                    </dl>
                    <div class="flex items-baseline justify-between lg:mt-2">
                        <p class="rotulo">Total</p>
                        <p class="font-display text-4xl font-extrabold leading-none tracking-tight text-anil-900 lg:text-5xl [font-stretch:112%]" x-text="dinero(total)" aria-live="polite"></p>
                    </div>
                </div>
                <div class="flex items-center gap-2 px-4 pb-3 lg:col-start-2 lg:row-start-5 lg:flex-col-reverse lg:items-stretch lg:border-l lg:border-anil-100 lg:bg-superficie lg:px-5 lg:pb-5">
                    <button type="button" x-on:click="vaciar()" x-show="lineas.length" x-cloak aria-label="Vaciar la venta" class="inline-flex min-h-11 shrink-0 items-center justify-center gap-1.5 rounded-lg px-3 text-sm font-semibold text-peligro hover:bg-red-50">
                        <x-phosphor-trash-bold class="size-4" /> <span class="hidden sm:inline lg:inline">Vaciar</span>
                    </button>
                    <button type="button" x-on:click="abrirCobro()" :disabled="!lineas.length"
                            class="inline-flex min-h-14 flex-1 items-center justify-center gap-3 rounded-xl bg-rosa-500 active:bg-rosa-700 px-6 font-display text-lg font-extrabold uppercase tracking-wide text-white transition [font-stretch:112%] hover:bg-rosa-600 disabled:pointer-events-none disabled:opacity-40">
                        Cobrar <span class="hidden rounded bg-white/20 px-2 py-0.5 font-mono text-xs lg:inline">F8</span>
                    </button>
                </div>
            </aside>
        </div>

        {{-- ═══ Ventanas ═══ --}}
        <div x-show="modal" x-cloak class="fixed inset-0 z-50 flex items-end justify-center sm:items-center sm:p-4" role="dialog" aria-modal="true">
            <div class="absolute inset-0 bg-anil-950/70" x-on:click="modal !== 'exito' && (modal = null, enfocar())"></div>

            {{-- Buscar por descripción --}}
            <div x-show="modal === 'buscar'" x-cloak class="relative flex max-h-[92dvh] w-full flex-col rounded-t-2xl bg-white shadow-2xl sm:max-w-2xl sm:rounded-2xl">
                <header class="flex items-center justify-between border-b border-anil-100 px-5 py-4">
                    <h2 class="text-lg font-extrabold">Buscar artículo</h2>
                    <button type="button" x-on:click="modal = null; enfocar()" class="grid size-10 place-items-center rounded-lg text-anil-600 hover:bg-anil-50" aria-label="Cerrar"><x-phosphor-x-bold class="size-5" /></button>
                </header>
                <div class="flex gap-2 border-b border-anil-100 p-4">
                    <input x-ref="buscarTexto" x-model="busqueda.texto" x-on:input.debounce.250ms="buscarTexto()" type="search" placeholder="Nombre o clave del artículo" autocomplete="off"
                           x-on:keydown.arrow-down.prevent="busqueda.enfocado = Math.min(busqueda.enfocado + 1, busqueda.resultados.length - 1)"
                           x-on:keydown.arrow-up.prevent="busqueda.enfocado = Math.max(busqueda.enfocado - 1, 0)"
                           x-on:keydown.enter.prevent="busqueda.resultados[busqueda.enfocado] && elegirResultado(busqueda.resultados[busqueda.enfocado])"
                           class="block w-full min-w-0 rounded-lg border border-anil-200 px-3.5 py-3 text-base focus:border-anil-500 focus:ring-4 focus:ring-anil-500/15 focus:outline-none">
                    <x-boton-camara destino="pos-buscar" />
                </div>
                <ul class="min-h-0 flex-1 divide-y divide-anil-50 overflow-y-auto">
                    <template x-for="(a, i) in busqueda.resultados" :key="a.id">
                        <li>
                            <button type="button" x-on:click="elegirResultado(a)" :class="busqueda.enfocado === i ? 'bg-rosa-50' : ''" class="flex min-h-14 w-full items-center justify-between gap-3 px-5 py-2.5 text-left hover:bg-anil-50">
                                <span class="min-w-0">
                                    <span class="block truncate font-semibold" x-text="a.descripcion"></span>
                                    <span class="block font-mono text-xs text-anil-600" x-text="a.clave"></span>
                                </span>
                                <span class="shrink-0 text-right">
                                    <span class="block font-display text-base font-extrabold" x-text="dinero(Math.round(parseFloat(a.precios[0]) * 100))"></span>
                                    <span class="block text-xs text-anil-600" x-show="a.inventariable" x-text="'Existencia ' + (Math.round(parseFloat(a.existencia) * 1000) / 1000)"></span>
                                </span>
                            </button>
                        </li>
                    </template>
                    <li x-show="!busqueda.resultados.length && busqueda.texto.trim().length >= 2 && !busqueda.cargando" class="px-5 py-8 text-center text-sm text-anil-700">
                        No se encontró nada.
                        <button type="button" x-show="cfg.puedeAlta" x-on:click="abrirAlta(busqueda.texto)" class="font-semibold text-rosa-600 underline">Dar de alta este artículo</button>
                    </li>
                    <li x-show="busqueda.texto.trim().length < 2" class="px-5 py-8 text-center text-sm text-anil-600">Escribe al menos 2 letras.</li>
                </ul>
            </div>

            {{-- Cámara: escanear códigos con el teléfono --}}
            <div x-show="modal === 'camara'" x-cloak role="document" aria-label="Escanear con la cámara" class="zona-fija relative flex max-h-[96dvh] w-full flex-col overflow-hidden rounded-t-2xl bg-anil-950 text-white shadow-2xl sm:max-w-md sm:rounded-2xl">
                <header class="flex items-center justify-between px-4 py-3">
                    <h2 class="text-lg font-extrabold">Escanear con la cámara</h2>
                    <button type="button" x-on:click="modal = null; enfocar()" class="grid size-10 place-items-center rounded-lg text-anil-200 hover:bg-anil-800" aria-label="Cerrar la cámara"><x-phosphor-x-bold class="size-5" /></button>
                </header>
                <div class="relative aspect-[4/3] max-h-[50dvh] min-h-0 w-full bg-black">
                    <video x-ref="video" class="size-full object-cover" playsinline muted></video>
                    <div x-show="!camara.error" class="pointer-events-none absolute inset-x-[12%] top-1/2 h-[34%] -translate-y-1/2 rounded-xl border-2 border-rosa-500/90 shadow-[0_0_0_9999px_rgb(0_0_0/0.35)]"></div>
                    <p x-show="camara.iniciando" aria-live="polite" class="absolute inset-0 grid place-items-center text-sm text-anil-200">Abriendo la cámara…</p>
                    <p x-show="camara.error" x-text="camara.error" x-cloak class="absolute inset-0 grid place-items-center px-6 text-center text-sm font-medium text-red-200" role="alert"></p>
                    <button type="button" x-show="camara.hayLinterna" x-cloak x-on:click="alternarLinterna()" :aria-pressed="camara.linterna" aria-label="Linterna"
                            :class="camara.linterna ? 'bg-rosa-500 active:bg-rosa-700 text-white' : 'bg-black/50 text-white'"
                            class="absolute bottom-3 right-3 grid size-11 place-items-center rounded-full">
                        <x-phosphor-flashlight-bold class="size-5" />
                    </button>
                </div>
                <div class="min-h-16 px-4 py-3 text-sm" aria-live="polite">
                    <p x-show="ultimoCodigo" x-cloak class="mb-1 text-xs text-anil-300">Código leído: <span class="font-mono font-bold text-white" x-text="ultimoCodigo"></span></p>
                    <p x-show="aviso" x-text="aviso" x-cloak
                       :class="{ 'text-red-300 font-semibold': avisoTipo === 'error', 'text-emerald-300 font-semibold': avisoTipo === 'ok', 'text-anil-200': avisoTipo === 'info' }"></p>
                    <p x-show="!aviso && ultimoLeido" x-cloak class="flex items-start gap-2 font-semibold text-emerald-300">
                        <x-phosphor-check-circle-bold class="mt-0.5 size-5 shrink-0" />
                        <span class="min-w-0">Agregado: <span x-text="ultimoLeido?.descripcion"></span> · <span x-text="ultimoLeido?.cantidad"></span> <span x-text="ultimoLeido?.unidad"></span> en la venta</span>
                    </p>
                    <p x-show="!aviso && !ultimoLeido" class="text-anil-200">Apunta al código de barras. Puedes escanear varios artículos seguidos.</p>
                    <button type="button" x-show="codigoSinAlta" x-cloak x-on:click="abrirAlta(codigoSinAlta)"
                            class="mt-2 inline-flex min-h-9 items-center gap-1.5 rounded-lg bg-rosa-500 active:bg-rosa-700 px-3 text-sm font-semibold text-white">
                        <x-phosphor-plus-bold class="size-4" /> Dar de alta «<span x-text="codigoSinAlta"></span>»
                    </button>
                </div>
                <div class="flex shrink-0 items-center justify-between gap-3 border-t border-anil-800 px-4 py-3">
                    <p class="text-sm text-anil-200"><span class="font-bold text-white" x-text="piezas"></span> en la venta · <span class="font-bold text-white" x-text="dinero(total)"></span></p>
                    <button type="button" x-on:click="modal = null; enfocar()" class="min-h-11 rounded-lg bg-rosa-500 active:bg-rosa-700 px-5 font-extrabold uppercase tracking-wide text-white">Listo</button>
                </div>
            </div>

            {{-- Peso (granel) --}}
            {{-- Granel (decisión 89): el precio es el de la base y no se edita; el peso calcula el importe y el importe calcula el peso --}}
            <div x-show="modal === 'peso'" x-cloak class="relative w-full rounded-t-2xl bg-white p-5 shadow-2xl sm:max-w-sm sm:rounded-2xl">
                <h2 class="text-lg font-extrabold" x-text="peso.articulo?.descripcion"></h2>
                <p class="text-sm text-anil-700">Escribe el peso o cuánto va a pagar el cliente: lo otro se calcula solo.</p>
                <p class="mt-2 text-sm text-anil-700">Precio: <span class="font-mono font-bold text-anil-900" x-text="dinero(pesoPrecio) + ' por ' + (peso.articulo?.unidad ?? '')"></span></p>
                <label for="peso_valor" class="mt-4 block text-xs font-semibold uppercase tracking-wide text-anil-600">Peso <span x-text="peso.articulo ? '(' + peso.articulo.unidad + ')' : ''"></span></label>
                <input id="peso_valor" x-model="peso.valor" x-on:input="pesoCambio()" x-on:keydown.enter.prevent="confirmarPeso()" x-on:focus="$event.target.select()" x-effect="modal === 'peso' && $nextTick(() => $el.focus())" type="text" inputmode="decimal" autocomplete="off"
                       class="mt-1 block w-full rounded-lg border-2 border-anil-200 px-4 py-3 text-center font-mono text-3xl focus:border-rosa-500 focus:ring-4 focus:ring-rosa-500/15 focus:outline-none" placeholder="0.000">
                <label for="peso_importe" class="mt-3 block text-xs font-semibold uppercase tracking-wide text-anil-600">Paga el cliente ($)</label>
                <input id="peso_importe" x-model="peso.importe" x-on:input="importePesoCambio()" x-on:keydown.enter.prevent="confirmarPeso()" x-on:focus="$event.target.select()" type="text" inputmode="decimal" autocomplete="off" placeholder="0.00"
                       class="mt-1 block w-full rounded-lg border-2 border-anil-200 px-4 py-3 text-center font-mono text-2xl focus:border-rosa-500 focus:ring-4 focus:ring-rosa-500/15 focus:outline-none">
                <p class="mt-3 flex items-baseline justify-between gap-3 rounded-lg bg-anil-50 px-3 py-2 text-sm text-anil-700">
                    <span>Se cobra</span>
                    <span class="font-display text-xl font-extrabold text-anil-900" x-text="dinero(pesoCobro)"></span>
                </p>
                <button type="button" x-show="'serial' in navigator" x-cloak x-on:click="leerBascula()" :disabled="pesoLeyendo"
                        class="mt-3 inline-flex min-h-10 w-full items-center justify-center gap-2 rounded-lg border border-dashed border-anil-300 text-sm font-semibold text-anil-700 hover:bg-anil-50 disabled:opacity-50">
                    <x-phosphor-scales-bold class="size-4" /> <span x-text="pesoLeyendo ? 'Leyendo…' : 'Leer de la báscula'"></span>
                </button>
                <p x-show="pesoError" x-text="pesoError" x-cloak class="mt-2 text-sm font-medium text-peligro" role="alert"></p>
                <div class="mt-4 flex justify-end gap-3">
                    <x-secondary-button x-on:click="modal = null; enfocar()">Cancelar</x-secondary-button>
                    <x-primary-button type="button" x-on:click="confirmarPeso()"><span x-text="peso.indice >= 0 ? 'Guardar' : 'Agregar'">Agregar</span></x-primary-button>
                </div>
            </div>

            {{-- Cliente --}}
            <div x-show="modal === 'cliente'" x-cloak class="relative flex max-h-[92dvh] w-full flex-col rounded-t-2xl bg-white shadow-2xl sm:max-w-lg sm:rounded-2xl">
                <header class="flex items-center justify-between border-b border-anil-100 px-5 py-4">
                    <h2 class="text-lg font-extrabold">Elegir cliente</h2>
                    <button type="button" x-on:click="modal = null; enfocar()" class="grid size-10 place-items-center rounded-lg text-anil-600 hover:bg-anil-50" aria-label="Cerrar"><x-phosphor-x-bold class="size-5" /></button>
                </header>
                <div class="border-b border-anil-100 p-4">
                    <input x-ref="clienteTexto" x-model="clientes.texto" x-on:input.debounce.250ms="buscarClientes()" type="search" placeholder="Nombre o teléfono del cliente" autocomplete="off"
                           class="block w-full rounded-lg border border-anil-200 px-3.5 py-3 text-base focus:border-anil-500 focus:ring-4 focus:ring-anil-500/15 focus:outline-none">
                </div>
                <ul class="min-h-0 flex-1 divide-y divide-anil-50 overflow-y-auto">
                    <template x-for="c in clientes.resultados" :key="c.id">
                        <li>
                            <button type="button" x-on:click="elegirCliente(c)" class="flex min-h-14 w-full items-center justify-between gap-3 px-5 py-2.5 text-left hover:bg-anil-50">
                                <span class="min-w-0">
                                    <span class="block truncate font-semibold" x-text="c.nombre"></span>
                                    <span class="block text-xs text-anil-600" x-text="(c.telefono || 'Sin teléfono') + ' · Precio ' + c.lista"></span>
                                </span>
                                <span class="shrink-0 text-right text-xs" x-show="c.credito">
                                    <span class="block text-anil-600">Disponible</span>
                                    <span class="block font-display text-sm font-extrabold" x-text="dinero(Math.round(parseFloat(c.disponible) * 100))"></span>
                                </span>
                            </button>
                        </li>
                    </template>
                    <li x-show="!clientes.resultados.length && clientes.texto.trim().length >= 2 && !clientes.cargando" class="px-5 py-8 text-center text-sm text-anil-700">No se encontró ningún cliente.</li>
                    <li x-show="clientes.texto.trim().length < 2" class="px-5 py-8 text-center text-sm text-anil-600">Escribe al menos 2 letras.</li>
                </ul>
                <footer class="border-t border-anil-100 p-3" x-show="cliente">
                    <button type="button" x-on:click="quitarCliente()" class="min-h-11 w-full rounded-lg text-sm font-semibold text-peligro hover:bg-red-50">Quitar el cliente de esta venta</button>
                </footer>
            </div>

            {{-- Descuento general --}}
            <div x-show="modal === 'descuento'" x-cloak class="relative w-full rounded-t-2xl bg-white p-5 shadow-2xl sm:max-w-sm sm:rounded-2xl">
                <h2 class="text-lg font-extrabold">Descuento a toda la venta</h2>
                <div class="mt-4 grid grid-cols-2 gap-2">
                    <button type="button" x-on:click="descGlobal.tipo = 'pct'" :class="descGlobal.tipo === 'pct' ? 'border-rosa-500 bg-rosa-50 text-rosa-700' : 'border-anil-200'" class="min-h-11 rounded-lg border font-semibold">Porcentaje %</button>
                    <button type="button" x-on:click="descGlobal.tipo = 'monto'" :class="descGlobal.tipo === 'monto' ? 'border-rosa-500 bg-rosa-50 text-rosa-700' : 'border-anil-200'" class="min-h-11 rounded-lg border font-semibold">Monto $</button>
                </div>
                <input x-ref="descValor" x-model="descGlobal.valor" x-on:keydown.enter.prevent="aplicarDescuentoGeneral()" type="text" inputmode="decimal" autocomplete="off" placeholder="0"
                       class="mt-3 block w-full rounded-lg border-2 border-anil-200 px-4 py-3 text-center font-mono text-2xl focus:border-rosa-500 focus:ring-4 focus:ring-rosa-500/15 focus:outline-none">
                <p class="mt-2 text-sm text-anil-700" x-show="descuentoGeneral > 0">Se descuentan <strong x-text="dinero(descuentoGeneral)"></strong> del total.</p>
                <div class="mt-4 flex flex-wrap justify-end gap-3">
                    <button type="button" x-on:click="quitarDescuentoGeneral()" class="mr-auto min-h-11 rounded-lg px-3 text-sm font-semibold text-peligro hover:bg-red-50">Quitar descuento</button>
                    <x-secondary-button x-on:click="modal = null; enfocar()">Cancelar</x-secondary-button>
                    <x-primary-button type="button" x-on:click="aplicarDescuentoGeneral()">Aplicar</x-primary-button>
                </div>
            </div>

            {{-- Descuento de una partida --}}
            <div x-show="modal === 'descLinea'" x-cloak class="relative w-full rounded-t-2xl bg-white p-5 shadow-2xl sm:max-w-sm sm:rounded-2xl">
                <h2 class="text-lg font-extrabold">Descuento al artículo</h2>
                <p class="truncate text-sm text-anil-700" x-text="lineas[descLinea.indice]?.descripcion"></p>
                <div class="mt-4 grid grid-cols-2 gap-2">
                    <button type="button" x-on:click="descLinea.tipo = 'pct'" :class="descLinea.tipo === 'pct' ? 'border-rosa-500 bg-rosa-50 text-rosa-700' : 'border-anil-200'" class="min-h-11 rounded-lg border font-semibold">Porcentaje %</button>
                    <button type="button" x-on:click="descLinea.tipo = 'monto'" :class="descLinea.tipo === 'monto' ? 'border-rosa-500 bg-rosa-50 text-rosa-700' : 'border-anil-200'" class="min-h-11 rounded-lg border font-semibold">Monto $</button>
                </div>
                <input x-ref="descLineaValor" x-model="descLinea.valor" x-on:keydown.enter.prevent="aplicarDescuentoLinea()" type="text" inputmode="decimal" autocomplete="off" placeholder="0"
                       class="mt-3 block w-full rounded-lg border-2 border-anil-200 px-4 py-3 text-center font-mono text-2xl focus:border-rosa-500 focus:ring-4 focus:ring-rosa-500/15 focus:outline-none">
                <div class="mt-4 flex justify-end gap-3">
                    <x-secondary-button x-on:click="modal = null; enfocar()">Cancelar</x-secondary-button>
                    <x-primary-button type="button" x-on:click="aplicarDescuentoLinea()">Aplicar</x-primary-button>
                </div>
                <p class="mt-2 text-xs text-anil-600">Deja el valor vacío o en 0 para quitar el descuento.</p>
            </div>

            {{-- Guardar en espera --}}
            <div x-show="modal === 'espera-guardar'" x-cloak class="relative w-full rounded-t-2xl bg-white p-5 shadow-2xl sm:max-w-sm sm:rounded-2xl">
                <h2 class="text-lg font-extrabold">Dejar esta venta en espera</h2>
                <p class="text-sm text-anil-700">Atiende a otro cliente y recupérala después con <kbd class="rounded bg-anil-100 px-1.5 py-0.5 font-mono text-xs">F4</kbd>.</p>
                <input x-model="esperas.nombre" x-on:keydown.enter.prevent="guardarEnEspera()" x-effect="modal === 'espera-guardar' && $nextTick(() => $el.focus())" type="text" maxlength="60" autocomplete="off" placeholder="Nombre o seña del cliente (opcional)"
                       class="mt-4 block w-full rounded-lg border border-anil-200 px-3.5 py-3 text-base focus:border-anil-500 focus:ring-4 focus:ring-anil-500/15 focus:outline-none">
                <div class="mt-4 flex justify-end gap-3">
                    <x-secondary-button x-on:click="modal = null; enfocar()">Cancelar</x-secondary-button>
                    <x-primary-button type="button" x-on:click="guardarEnEspera()">Guardar en espera</x-primary-button>
                </div>
            </div>

            {{-- Ventas en espera --}}
            <div x-show="modal === 'esperas'" x-cloak class="relative flex max-h-[92dvh] w-full flex-col rounded-t-2xl bg-white shadow-2xl sm:max-w-lg sm:rounded-2xl">
                <header class="flex items-center justify-between border-b border-anil-100 px-5 py-4">
                    <h2 class="text-lg font-extrabold">Ventas en espera</h2>
                    <button type="button" x-on:click="modal = null; enfocar()" class="grid size-10 place-items-center rounded-lg text-anil-600 hover:bg-anil-50" aria-label="Cerrar"><x-phosphor-x-bold class="size-5" /></button>
                </header>
                <ul class="min-h-0 flex-1 divide-y divide-anil-50 overflow-y-auto">
                    <template x-for="e in esperas.lista" :key="e.id">
                        <li class="flex items-center gap-2 px-5 py-3">
                            <button type="button" x-on:click="recuperarEspera(e.id)" class="min-h-12 min-w-0 flex-1 text-left">
                                <span class="block truncate font-semibold" x-text="e.nombre || 'Sin nombre'"></span>
                                <span class="text-xs text-anil-600" x-text="e.piezas + ' artículos · ' + e.hora + ' · ' + (e.usuario || '')"></span>
                            </button>
                            <button type="button" x-on:click="recuperarEspera(e.id)" class="rounded-lg bg-fuerte active:opacity-80 px-3 py-2 text-sm font-semibold text-white">Recuperar</button>
                            <button type="button" x-on:click="descartarEspera(e.id)" class="grid size-10 place-items-center rounded-lg text-anil-500 hover:bg-red-50 hover:text-red-700" aria-label="Descartar"><x-phosphor-trash-bold class="size-4" /></button>
                        </li>
                    </template>
                    <li x-show="!esperas.lista.length && !esperas.cargando" class="px-5 py-10 text-center text-sm text-anil-700">No hay ventas en espera.</li>
                    <li x-show="esperas.cargando" class="px-5 py-10 text-center text-sm text-anil-600">Cargando…</li>
                </ul>
            </div>

            {{-- Ventas cobradas sin internet que esperan enviarse (decisión 95) --}}
            <div x-show="modal === 'envios'" x-cloak class="relative flex max-h-[92dvh] w-full flex-col rounded-t-2xl bg-white shadow-2xl sm:max-w-lg sm:rounded-2xl">
                <header class="flex items-center justify-between border-b border-anil-100 px-5 py-4">
                    <h2 class="text-lg font-extrabold">Ventas guardadas sin internet</h2>
                    <button type="button" x-on:click="modal = null; enfocar()" class="grid size-10 place-items-center rounded-lg text-anil-600 hover:bg-anil-50" aria-label="Cerrar"><x-phosphor-x-bold class="size-5" /></button>
                </header>
                <div class="min-h-0 flex-1 overflow-y-auto">
                    <p x-show="ventasLocales.detenido === 'sesion'" x-cloak class="m-4 rounded-lg bg-red-50 px-3 py-2.5 text-sm font-medium text-red-800 ring-1 ring-red-200" role="alert">
                        Tu sesión caducó. Las ventas siguen guardadas: inicia sesión de nuevo y se enviarán solas.
                    </p>
                    <p x-show="ventasLocales.detenido === 'turno'" x-cloak class="m-4 rounded-lg bg-red-50 px-3 py-2.5 text-sm font-medium text-red-800 ring-1 ring-red-200" role="alert">
                        No hay un turno abierto en esta caja (quizá se cerró desde otro aparato). Las ventas siguen guardadas: abre tu turno en <strong>Mi caja</strong>, vuelve a Venta y se enviarán solas.
                    </p>
                    <ul class="divide-y divide-anil-50">
                        <template x-for="v in ventasLocales.lista" :key="v.uuid">
                            <li class="flex items-start gap-3 px-5 py-3">
                                <div class="min-w-0 flex-1">
                                    <p class="font-mono text-sm font-semibold" x-text="v.folio"></p>
                                    <p class="text-xs text-anil-600" x-text="v.hora + ' · ' + dinero(v.total)"></p>
                                    <p x-show="v.estado === 'error'" x-text="v.error" class="mt-1 text-xs font-medium text-peligro"></p>
                                </div>
                                <div class="flex shrink-0 flex-col items-end gap-1.5">
                                    <span x-show="v.estado !== 'error'" class="pt-0.5 text-xs font-semibold text-anil-600" x-text="ventasLocales.enviando ? 'Enviando…' : 'Por enviar'"></span>
                                    <button type="button" x-show="v.estado === 'error'" x-on:click="reintentarVentaLocal(v.uuid)" class="min-h-10 rounded-lg bg-fuerte px-3 text-sm font-semibold text-white active:opacity-80">Reintentar</button>
                                    <button type="button" x-show="v.ticket" x-on:click="imprimirTicketProvisional(v.ticket)" class="min-h-9 rounded-lg border border-anil-200 px-3 text-xs font-semibold text-anil-800 hover:bg-anil-50">Ticket provisional</button>
                                    <button type="button" x-show="v.estado === 'error'" x-on:click="descartarVentaLocal(v.uuid)" class="min-h-9 text-xs font-semibold text-peligro underline">Descartar</button>
                                </div>
                            </li>
                        </template>
                        <li x-show="!ventasLocales.lista.length" class="px-5 py-10 text-center text-sm text-anil-700">No hay ventas por enviar.</li>
                    </ul>
                    <div x-show="ventasLocales.avisos.length" x-cloak class="border-t border-anil-100 px-5 py-3">
                        <p class="rotulo mb-1">Avisos del servidor</p>
                        <template x-for="a in ventasLocales.avisos" :key="a.folio">
                            <p class="py-1 text-xs text-anil-700"><span class="font-mono font-semibold" x-text="a.folio"></span> (<span class="font-mono" x-text="a.folioProvisional"></span>): <span x-text="a.notas.join(' ')"></span></p>
                        </template>
                    </div>
                </div>
                <footer class="flex items-center justify-between gap-3 border-t border-anil-100 p-4">
                    <p class="min-w-0 text-xs text-anil-600" x-text="catalogoLocal.listo ? 'Catálogo guardado en este equipo: ' + catalogoLocal.cantidad + ' artículos.' : 'Todavía no se guarda el catálogo en este equipo.'"></p>
                    <x-secondary-button x-on:click="enviarVentasLocales()" x-bind:disabled="ventasLocales.enviando || modoLocal">Enviar ahora</x-secondary-button>
                </footer>
            </div>

            {{-- Alta rápida --}}
            <div x-show="modal === 'alta'" x-cloak class="relative flex max-h-[92dvh] w-full flex-col rounded-t-2xl bg-white shadow-2xl sm:max-w-md sm:rounded-2xl">
                <header class="flex items-center justify-between border-b border-anil-100 px-5 py-4">
                    <h2 class="text-lg font-extrabold">Alta rápida de artículo</h2>
                    <button type="button" x-on:click="modal = null; enfocar()" class="grid size-10 place-items-center rounded-lg text-anil-600 hover:bg-anil-50" aria-label="Cerrar"><x-phosphor-x-bold class="size-5" /></button>
                </header>
                <form x-on:submit.prevent="guardarAlta()" class="space-y-4 overflow-y-auto px-5 py-5">
                    <div><label class="rotulo mb-1.5 block" for="alta_clave">Clave</label>
                        <input id="alta_clave" x-model="alta.clave" type="text" maxlength="40" required autocomplete="off" class="block w-full rounded-lg border border-anil-200 px-3.5 py-2.5 font-mono text-base focus:border-anil-500 focus:ring-4 focus:ring-anil-500/15 focus:outline-none"></div>
                    <div><label class="rotulo mb-1.5 block" for="alta_desc">Descripción</label>
                        <input id="alta_desc" x-ref="altaDescripcion" x-model="alta.descripcion" type="text" maxlength="150" required autocomplete="off" class="block w-full rounded-lg border border-anil-200 px-3.5 py-2.5 text-base focus:border-anil-500 focus:ring-4 focus:ring-anil-500/15 focus:outline-none"></div>
                    <div class="grid grid-cols-2 gap-3">
                        <div><label class="rotulo mb-1.5 block" for="alta_precio">Precio al público</label>
                            <input id="alta_precio" x-model="alta.precio" type="text" inputmode="decimal" required autocomplete="off" class="block w-full rounded-lg border border-anil-200 px-3.5 py-2.5 font-mono text-base focus:border-anil-500 focus:ring-4 focus:ring-anil-500/15 focus:outline-none"></div>
                        <div><label class="rotulo mb-1.5 block" for="alta_iva">IVA</label>
                            <select id="alta_iva" x-model="alta.iva_id" class="block w-full rounded-lg border border-anil-200 py-2.5 pl-3.5 pr-9 text-base focus:border-anil-500 focus:ring-4 focus:ring-anil-500/15 focus:outline-none">
                                <option value="">Sin IVA</option>
                                @foreach ($this->ivas as $i)<option value="{{ $i->id }}">{{ $i->nombre }}</option>@endforeach
                            </select></div>
                    </div>
                    <div class="grid grid-cols-2 gap-3">
                        <div><label class="rotulo mb-1.5 block" for="alta_depto">Departamento</label>
                            <select id="alta_depto" x-model="alta.departamento_id" required class="block w-full rounded-lg border border-anil-200 py-2.5 pl-3.5 pr-9 text-base focus:border-anil-500 focus:ring-4 focus:ring-anil-500/15 focus:outline-none">
                                @foreach ($this->departamentos as $d)<option value="{{ $d->id }}">{{ $d->nombre }}</option>@endforeach
                            </select></div>
                        <div><label class="rotulo mb-1.5 block" for="alta_unidad">Unidad</label>
                            <select id="alta_unidad" x-model="alta.unidad_medida_id" required class="block w-full rounded-lg border border-anil-200 py-2.5 pl-3.5 pr-9 text-base focus:border-anil-500 focus:ring-4 focus:ring-anil-500/15 focus:outline-none">
                                @foreach ($this->unidades as $u)<option value="{{ $u->id }}">{{ $u->nombre }}</option>@endforeach
                            </select></div>
                    </div>
                    <p x-show="alta.error" x-text="alta.error" class="text-sm font-medium text-peligro" role="alert"></p>
                    <div class="flex justify-end gap-3">
                        <x-secondary-button x-on:click="modal = null; enfocar()">Cancelar</x-secondary-button>
                        <x-primary-button x-bind:disabled="alta.guardando">Crear y agregar</x-primary-button>
                    </div>
                </form>
            </div>

            {{-- Cobro --}}
            <div x-show="modal === 'cobro'" x-cloak class="relative flex max-h-[96dvh] w-full flex-col rounded-t-2xl bg-white shadow-2xl sm:max-w-lg sm:rounded-2xl">
                <header class="flex items-center justify-between border-b border-anil-100 px-5 py-3">
                    <h2 class="text-lg font-extrabold">Cobrar</h2>
                    <button type="button" x-on:click="modal = null; enfocar()" class="grid size-10 place-items-center rounded-lg text-anil-600 hover:bg-anil-50" aria-label="Cerrar"><x-phosphor-x-bold class="size-5" /></button>
                </header>

                <div class="overflow-y-auto px-5 py-4">
                    <p class="rotulo text-center">Total a cobrar</p>
                    <p class="text-center font-display text-5xl font-extrabold tracking-tight text-anil-900 [font-stretch:112%]" x-text="dinero(totalCobro)"></p>
                    <p x-show="descuentoTotal > 0 && cobro.totalServidor !== null" x-cloak class="mt-1 text-center text-xs text-anil-600">
                        Sin descuento: <span class="font-mono line-through" x-text="dinero(totalSinDescuento)"></span>
                    </p>

                    <p x-show="cobro.error" x-text="cobro.error" class="mt-3 rounded-lg bg-red-50 px-3 py-2.5 text-sm font-medium text-red-800 ring-1 ring-red-200" role="alert"></p>
                    <p x-show="cobro.local" x-cloak class="mt-3 rounded-lg bg-etiqueta px-3 py-2.5 text-sm font-semibold text-anil-950" role="status">
                        Sin internet: la venta se guarda en este equipo y se envía sola cuando vuelva la señal. Solo se puede cobrar de contado (sin crédito).
                    </p>

                    {{-- Descuento por pagar todo en efectivo: el porcentaje arranca en el de Configuración y se puede cambiar para esta venta --}}
                    <div x-show="puedeDescEfectivo && cobro.totalServidor !== null" x-cloak class="mt-4 rounded-xl border p-3" :class="descEfectivoActivo ? 'border-emerald-300 bg-emerald-50' : 'border-anil-200'">
                        <div class="flex items-center gap-3">
                            <button type="button" role="switch" :aria-checked="descEfectivoActivo" x-on:click="alternarDescEfectivo()"
                                    :disabled="cobro.procesando || hayOtroDescuentoGeneral || (!descEfectivoActivo && !todoEfectivo)"
                                    :class="descEfectivoActivo ? 'bg-emerald-600' : 'bg-anil-300'"
                                    class="relative h-7 w-12 shrink-0 rounded-full transition disabled:opacity-40" aria-label="Descuento por pago en efectivo">
                                <span :class="descEfectivoActivo ? 'translate-x-5' : 'translate-x-0.5'" class="absolute left-0 top-0.5 size-6 rounded-full bg-white shadow transition"></span>
                            </button>
                            <div class="min-w-0 flex-1">
                                <p class="text-sm font-semibold text-anil-900">Descuento por pago en efectivo</p>
                                <p class="text-xs text-emerald-800" x-show="descEfectivoActivo" x-text="'Se descontaron ' + dinero(descEfectivoMonto)"></p>
                            </div>
                            <label class="flex shrink-0 items-center gap-1 text-sm font-semibold text-anil-800">
                                <input x-model="pctEfectivo" x-on:change="cambiarPctEfectivo()" type="text" inputmode="decimal" autocomplete="off" aria-label="Porcentaje de descuento por pago en efectivo"
                                       class="h-10 w-16 rounded-lg border border-anil-200 bg-white px-2 text-right font-mono text-base font-bold focus:border-rosa-500 focus:ring-2 focus:ring-rosa-500/20 focus:outline-none">
                                %
                            </label>
                        </div>
                        <p x-show="hayOtroDescuentoGeneral" class="mt-2 text-xs text-anil-700">Esta venta ya tiene un descuento general: quítalo para usar el de efectivo.</p>
                        <p x-show="!hayOtroDescuentoGeneral && !todoEfectivo" class="mt-2 text-xs text-anil-700" x-text="descEfectivoActivo ? 'Solo aplica si toda la venta se paga en efectivo: vuelve a dejar solo efectivo o quita el descuento.' : 'Solo se puede dar si toda la venta se paga en efectivo.'"></p>
                    </div>

                    <div class="mt-4 space-y-3" x-show="cobro.totalServidor !== null">
                        <template x-for="(p, i) in cobro.pagos" :key="i">
                            <div class="rounded-xl border border-anil-200 p-3">
                                <div class="flex items-center gap-2">
                                    <select x-model="p.forma" x-on:change="p.auto = false; sincronizarEfectivo()" class="rounded-lg border border-anil-200 py-2 pl-3 pr-8 text-sm font-semibold focus:border-anil-500 focus:ring-2 focus:ring-anil-500/20" aria-label="Forma de pago">
                                        <option value="efectivo">Efectivo</option>
                                        <option value="tarjeta">Tarjeta</option>
                                        <option value="transferencia">Transferencia</option>
                                        <option value="credito" x-show="cliente?.credito && !cobro.local" :disabled="!cliente?.credito || cobro.local">A crédito</option>
                                    </select>
                                    <input x-ref="montoCobro" x-model="p.monto" x-on:input="p.forma === 'efectivo' ? (p.auto = false) : sincronizarEfectivo()" type="text" inputmode="decimal" autocomplete="off" aria-label="Monto"
                                           class="min-w-0 flex-1 rounded-lg border-2 border-anil-200 px-3 py-2 text-right font-mono text-xl font-bold focus:border-rosa-500 focus:ring-4 focus:ring-rosa-500/15 focus:outline-none">
                                    <button type="button" x-show="cobro.pagos.length > 1" x-on:click="quitarPago(i)" class="grid size-10 shrink-0 place-items-center rounded-lg text-anil-500 hover:bg-red-50 hover:text-red-700" aria-label="Quitar este pago"><x-phosphor-x-bold class="size-4" /></button>
                                </div>
                                <div class="mt-2 flex flex-wrap gap-1.5" x-show="p.forma === 'efectivo'">
                                    <button type="button" x-on:click="fijarEfectivo(efectivoNecesario)" class="min-h-9 rounded-lg bg-anil-100 px-3 text-sm font-semibold text-anil-800 active:bg-anil-200">Exacto</button>
                                    <template x-for="b in billetes" :key="b">
                                        <button type="button" x-on:click="fijarEfectivo(b)" class="min-h-9 rounded-lg bg-anil-100 px-3 font-mono text-sm font-semibold text-anil-800 active:bg-anil-200" x-text="dinero(b).replace('.00', '')"></button>
                                    </template>
                                </div>
                                <input x-show="p.forma !== 'efectivo'" x-model="p.referencia" type="text" maxlength="60" placeholder="Referencia o autorización (opcional)" autocomplete="off"
                                       class="mt-2 block w-full rounded-lg border border-anil-200 px-3 py-2 text-sm focus:border-anil-500 focus:ring-2 focus:ring-anil-500/20">
                            </div>
                        </template>

                        <div class="flex flex-wrap gap-2">
                            <button type="button" x-on:click="agregarPago('tarjeta')" class="min-h-10 rounded-lg border border-dashed border-anil-300 px-3 text-sm font-semibold text-anil-700 hover:bg-anil-50">+ Tarjeta</button>
                            <button type="button" x-on:click="agregarPago('transferencia')" class="min-h-10 rounded-lg border border-dashed border-anil-300 px-3 text-sm font-semibold text-anil-700 hover:bg-anil-50">+ Transferencia</button>
                            <button type="button" x-on:click="agregarPago('credito')" x-show="cliente?.credito && !cobro.local && !cobro.pagos.some(p => p.forma === 'credito')" class="min-h-10 rounded-lg border border-dashed border-rosa-300 px-3 text-sm font-semibold text-rosa-700 hover:bg-rosa-50">+ A crédito</button>
                            <button type="button" x-on:click="agregarPago('efectivo')" x-show="!cobro.pagos.some(p => p.forma === 'efectivo')" class="min-h-10 rounded-lg border border-dashed border-anil-300 px-3 text-sm font-semibold text-anil-700 hover:bg-anil-50">+ Efectivo</button>
                        </div>

                        <div class="rounded-xl px-4 py-3" :class="faltante > 0 ? 'bg-red-50' : 'bg-emerald-50'">
                            <template x-if="faltante > 0">
                                <p class="flex items-baseline justify-between font-semibold text-red-800"><span>Falta</span><span class="font-display text-2xl font-extrabold" x-text="dinero(faltante)"></span></p>
                            </template>
                            <template x-if="faltante === 0 && sinEfectivo <= totalCobro">
                                <p class="flex items-baseline justify-between font-semibold text-emerald-900"><span>Cambio</span><span class="font-display text-3xl font-extrabold" x-text="dinero(cambio)"></span></p>
                            </template>
                            <p x-show="sinEfectivo > totalCobro" class="text-sm font-semibold text-red-800">Los pagos con tarjeta, transferencia o crédito no pueden pasar del total.</p>
                            <p x-show="creditoUsado > (cobro.disponible || 0)" class="text-sm font-semibold text-red-800">Excede el crédito disponible del cliente (<span x-text="dinero(cobro.disponible || 0)"></span>).</p>
                            <p x-show="efectivoNecesario === 0 && efectivoRecibido > 0" class="text-sm font-semibold text-red-800">El total ya está cubierto: quita el efectivo.</p>
                        </div>
                    </div>
                    <p x-show="cobro.procesando && cobro.totalServidor === null" class="mt-6 text-center text-sm text-anil-700">Calculando…</p>
                </div>

                <footer class="border-t border-anil-100 p-4">
                    <button type="button" x-on:click="confirmarCobro()" :disabled="!puedeConfirmar"
                            class="inline-flex min-h-14 w-full items-center justify-center gap-2 rounded-xl bg-rosa-500 active:bg-rosa-700 font-display text-lg font-extrabold uppercase tracking-wide text-white transition [font-stretch:112%] hover:bg-rosa-600 disabled:pointer-events-none disabled:opacity-40">
                        <span x-show="!cobro.procesando">Confirmar cobro</span>
                        <span x-show="cobro.procesando">Procesando…</span>
                    </button>
                </footer>
            </div>

            {{-- Venta lista --}}
            <div x-show="modal === 'exito'" x-cloak class="relative w-full rounded-t-2xl bg-white p-6 text-center shadow-2xl sm:max-w-sm sm:rounded-2xl">
                <div class="mx-auto grid size-14 place-items-center rounded-full bg-emerald-100 text-emerald-700"><x-phosphor-check-bold class="size-8" /></div>
                <h2 class="mt-3 font-display text-2xl font-extrabold" x-text="exito?.local ? 'Venta guardada' : 'Venta registrada'"></h2>
                <p class="font-mono text-sm text-anil-700" x-text="exito?.folio"></p>
                <p x-show="exito?.local" x-cloak class="mt-2 rounded-lg bg-etiqueta px-3 py-2 text-sm font-semibold text-anil-950">
                    Se cobró sin internet. Se enviará sola cuando vuelva la señal; el folio definitivo se asigna al enviarla.
                </p>
                <template x-if="exito && parseFloat(exito.cambio) > 0">
                    <div class="mt-4 rounded-xl bg-emerald-50 px-4 py-3">
                        <p class="rotulo !text-emerald-800">Entrega de cambio</p>
                        <p class="font-display text-5xl font-extrabold text-emerald-900" x-text="dinero(Math.round(parseFloat(exito.cambio) * 100))"></p>
                    </div>
                </template>
                <p class="mt-3 text-sm text-anil-700">Total <strong x-text="exito ? dinero(Math.round(parseFloat(exito.total) * 100)) : ''"></strong></p>
                <div class="mt-5 grid gap-2">
                    <x-primary-button type="button" x-on:click="nuevaVenta()" class="w-full">Nueva venta <span class="font-mono text-xs opacity-80">Enter</span></x-primary-button>
                    {{-- El ticket sale del servidor: sin internet queda para cuando se envíe la venta --}}
                    <x-secondary-button x-show="exito?.local" x-cloak x-on:click="imprimirTicketProvisional(exito.ticket)" class="w-full"><x-phosphor-printer-bold class="size-4" /> Imprimir ticket provisional</x-secondary-button>
                    <div x-show="!exito?.local" class="grid gap-2">
                    <x-secondary-button x-on:click="imprimirTicket(exito.id)" x-bind:aria-busy="impresionTicket === 'imprimiendo'"
                                        x-bind:class="impresionTicket === 'listo' && '!border-emerald-300 !bg-emerald-50 !text-emerald-800'" class="w-full">
                        <span x-show="!impresionTicket" class="inline-flex items-center gap-2"><x-phosphor-printer-bold class="size-4" /> Imprimir ticket</span>
                        <span x-show="impresionTicket === 'imprimiendo'" x-cloak class="inline-flex items-center gap-2"><x-phosphor-circle-notch-bold class="size-4 animate-spin" /> Imprimiendo…</span>
                        <span x-show="impresionTicket === 'listo'" x-cloak class="inline-flex items-center gap-2"><x-phosphor-check-circle-bold class="size-4" /> Enviado a la impresora</span>
                    </x-secondary-button>
                    <x-secondary-button x-show="!imprimeAqui && !imprimeRawbt && !imprimeBt" x-cloak x-on:click="pedirImpresionEnCaja(exito.id)" class="w-full"><x-phosphor-printer-bold class="size-4" /> Imprimir en la caja</x-secondary-button>
                    <x-secondary-button x-on:click="compartirTicket(exito.id, exito.folio)" class="w-full"><x-phosphor-share-network-bold class="size-4" /> Compartir ticket</x-secondary-button>
                    <x-secondary-button x-on:click="compartirPdfDelTicket(exito.id, exito.folio)" class="w-full"><x-phosphor-file-pdf-bold class="size-4" /> Compartir PDF</x-secondary-button>
                    </div>
                    <p x-show="aviso" x-text="aviso" x-cloak :class="avisoTipo === 'error' ? 'text-red-700' : 'text-emerald-700'" class="text-sm font-semibold" role="status"></p>
                </div>
            </div>

            {{-- Atajos --}}
            {{-- Cabecera fija con el botón de cerrar; el contenido se desplaza (en el teléfono no cabe completo). --}}
            <div x-show="modal === 'atajos'" x-cloak class="relative flex max-h-[92dvh] w-full flex-col rounded-t-2xl bg-white shadow-2xl sm:max-w-md sm:rounded-2xl">
                <div class="flex shrink-0 items-center justify-between border-b border-anil-100 px-5 py-3">
                    <h2 class="text-lg font-extrabold">Atajos de teclado</h2>
                    <button type="button" x-on:click="modal = null; enfocar()" class="grid size-10 place-items-center rounded-lg text-anil-600 hover:bg-anil-50" aria-label="Cerrar"><x-phosphor-x-bold class="size-5" /></button>
                </div>
                <div class="min-h-0 flex-1 overflow-y-auto overscroll-contain px-5 pb-5 pt-2">
                <dl class="divide-y divide-anil-50 text-sm">
                    @foreach ([
                        ['Enter', 'Agregar el artículo escaneado o escrito'],
                        ['5*  y luego el código', 'Vender 5 piezas del artículo (o escribe 5*código)'],
                        ['F2', 'Buscar un artículo por nombre'],
                        ['F3', 'Dejar la venta en espera'],
                        ['F4', 'Recuperar una venta en espera'],
                        ['F6', 'Descuento a toda la venta'],
                        ['F7', 'Elegir cliente (su lista de precios y su crédito)'],
                        ['F8  o  Ctrl+Enter', 'Cobrar'],
                        ['↑  ↓', 'Moverte entre los artículos'],
                        ['+  y  −', 'Subir o bajar la cantidad seleccionada'],
                        ['Supr', 'Quitar el artículo seleccionado'],
                        ['Esc', 'Cerrar una ventana o borrar el multiplicador'],
                    ] as [$tecla, $texto])
                        <div class="flex items-center justify-between gap-4 py-2"><dt class="shrink-0 rounded bg-anil-100 px-2 py-1 font-mono text-xs font-bold text-anil-900">{{ $tecla }}</dt><dd class="text-right text-anil-800">{{ $texto }}</dd></div>
                    @endforeach
                </dl>

                <div class="mt-4 flex items-start gap-3 rounded-xl border border-anil-200 p-3">
                    <button type="button" role="switch" :aria-checked="imprimeAqui" x-on:click="alternarImprimeAqui()" aria-label="Esta pantalla imprime los tickets pedidos desde otros equipos"
                            :class="imprimeAqui ? 'bg-emerald-600' : 'bg-anil-300'" class="relative mt-0.5 h-7 w-12 shrink-0 rounded-full transition">
                        <span :class="imprimeAqui ? 'translate-x-5' : 'translate-x-0.5'" class="absolute left-0 top-0.5 size-6 rounded-full bg-white shadow transition"></span>
                    </button>
                    <div class="min-w-0 text-sm">
                        <p class="font-semibold text-anil-900">Imprimir los tickets que pidan desde otros equipos</p>
                        <p class="mt-0.5 text-xs text-anil-600">Actívalo solo en la PC que tiene la impresora de tickets. Los pedidos del teléfono llegan aquí y salen en la impresora.</p>
                    </div>
                </div>

                <div class="mt-3 flex items-start gap-3 rounded-xl border border-anil-200 p-3">
                    <button type="button" role="switch" :aria-checked="imprimeRawbt" x-on:click="alternarRawbt()" aria-label="Imprimir directo con RawBT"
                            :class="imprimeRawbt ? 'bg-emerald-600' : 'bg-anil-300'" class="relative mt-0.5 h-7 w-12 shrink-0 rounded-full transition">
                        <span :class="imprimeRawbt ? 'translate-x-5' : 'translate-x-0.5'" class="absolute left-0 top-0.5 size-6 rounded-full bg-white shadow transition"></span>
                    </button>
                    <div class="min-w-0 text-sm">
                        <p class="font-semibold text-anil-900">Imprimir directo con RawBT (Android)</p>
                        <p class="mt-0.5 text-xs text-anil-600">En el teléfono o la tablet con la app RawBT y la térmica vinculada: «Imprimir ticket» sale de un toque, sin el cuadro de impresión.</p>
                    </div>
                </div>

                <div class="mt-3 flex items-start gap-3 rounded-xl border border-anil-200 p-3">
                    <button type="button" role="switch" :aria-checked="imprimeBt" x-on:click="alternarBt()" aria-label="Imprimir por Bluetooth directo"
                            :class="imprimeBt ? 'bg-emerald-600' : 'bg-anil-300'" class="relative mt-0.5 h-7 w-12 shrink-0 rounded-full transition">
                        <span :class="imprimeBt ? 'translate-x-5' : 'translate-x-0.5'" class="absolute left-0 top-0.5 size-6 rounded-full bg-white shadow transition"></span>
                    </button>
                    <div class="min-w-0 text-sm">
                        <p class="font-semibold text-anil-900">Imprimir por Bluetooth directo (Chrome)</p>
                        <p class="mt-0.5 text-xs text-anil-600">Sin apps: eliges la impresora una vez y cada ticket sale de un toque. Arriba aparece la impresora: punto verde, conectada; rojo, tócala para conectarla.</p>
                        <p x-show="imprimeBt" x-cloak class="mt-1 text-xs font-semibold" :class="impresoraBt.conectada ? 'text-emerald-700' : 'text-red-700'"
                           x-text="impresoraBt.conectada ? 'Conectada: ' + impresoraBt.nombre : 'Sin conectar'"></p>
                    </div>
                </div>
                </div>
            </div>
        </div>
        <x-escaner-camara />
    @endif
</div>
