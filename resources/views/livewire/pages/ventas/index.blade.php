<?php

use App\Models\Caja;
use App\Models\User;
use App\Models\Venta;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Volt\Component;
use Livewire\WithPagination;

new #[Layout('layouts.app')] class extends Component
{
    use WithPagination;

    #[Url(as: 'q', except: '')]
    public string $buscar = '';

    #[Url(except: '')]
    public string $desde = '';

    #[Url(except: '')]
    public string $hasta = '';

    #[Url(except: '')]
    public string $caja = '';

    #[Url(except: '')]
    public string $cajero = '';

    #[Url(except: '')]
    public string $estado = '';

    public function mount(): void
    {
        abort_unless(auth()->user()->canAny(['ventas.cobrar', 'ventas.ver_todas']), 403);

        if ($this->desde === '' && $this->hasta === '') {
            $this->desde = $this->hasta = now()->toDateString();
        }
    }

    public function updating(): void
    {
        $this->resetPage();
    }

    #[Computed]
    public function veTodas(): bool
    {
        return auth()->user()->can('ventas.ver_todas');
    }

    /** Ventas cobradas sin internet con avisos sin revisar (de todo el sistema, no solo del periodo filtrado). */
    #[Computed]
    public function avisosPorRevisar(): int
    {
        return $this->veTodas ? Venta::query()->conAvisosPorRevisar()->count() : 0;
    }

    #[Computed]
    public function cajas()
    {
        return Caja::query()->withTrashed()->orderBy('nombre')->get(['id', 'nombre']);
    }

    #[Computed]
    public function cajeros()
    {
        return $this->veTodas ? User::query()->orderBy('name')->get(['id', 'name']) : collect();
    }

    private function consulta()
    {
        return Venta::query()
            ->when(! $this->veTodas, fn ($q) => $q->where('user_id', auth()->id()))
            ->when($this->buscar !== '', fn ($q) => $q->where(fn ($q) => $q->where('folio', 'like', '%'.addcslashes($this->buscar, '%_\\').'%')
                ->orWhere('folio_provisional', 'like', '%'.addcslashes($this->buscar, '%_\\').'%')))
            ->when(\App\Support\Fecha::inicio($this->desde), fn ($q, $d) => $q->where('created_at', '>=', $d))
            ->when(\App\Support\Fecha::fin($this->hasta), fn ($q, $h) => $q->where('created_at', '<=', $h))
            ->when($this->caja !== '', fn ($q) => $q->where('caja_id', $this->caja))
            ->when($this->veTodas && $this->cajero !== '', fn ($q) => $q->where('user_id', $this->cajero))
            ->when($this->estado === 'avisos' && $this->veTodas, fn ($q) => $q->conAvisosPorRevisar())
            ->when($this->estado !== '' && $this->estado !== 'avisos', fn ($q) => $q->where('estado', $this->estado));
    }

    #[Computed]
    public function resumen(): array
    {
        $base = $this->consulta();

        return [
            'ventas' => (clone $base)->where('estado', 'completada')->count(),
            'total' => (string) ((clone $base)->where('estado', 'completada')->sum('total')),
            'canceladas' => (clone $base)->where('estado', 'cancelada')->count(),
        ];
    }

    #[Computed]
    public function ventas()
    {
        return $this->consulta()->with(['caja:id,nombre', 'cajero:id,name'])->withCount('partidas')
            ->withExists(['devoluciones as cancelada_tarde' => fn ($q) => $q->where('es_cancelacion', true)]) // cancelada con devolución total (turno ya cerrado)
            ->latest()->paginate(20);
    }
}; ?>

<div>
    <x-slot name="titulo">Ventas</x-slot>
    <x-slot name="acciones">
        @can('ventas.cobrar')
            <a href="{{ route('pos') }}" wire:navigate class="inline-flex min-h-11 items-center gap-2 rounded-lg bg-rosa-500 active:bg-rosa-700 px-4 text-sm font-extrabold uppercase tracking-wide text-white hover:bg-rosa-600">
                <x-phosphor-cash-register-bold class="size-4" /> Ir a caja
            </a>
        @endcan
    </x-slot>

    @php $r = $this->resumen; @endphp

    @if ($this->avisosPorRevisar > 0)
        <x-alerta tono="aviso" class="mb-5">
            <span>
                {{ $this->avisosPorRevisar }} {{ $this->avisosPorRevisar === 1 ? 'venta cobrada sin internet llegó con avisos' : 'ventas cobradas sin internet llegaron con avisos' }} por revisar (existencia insuficiente, precio distinto al vigente…).
                <button type="button" wire:click="$set('estado', 'avisos')" class="font-semibold underline">Verlas</button>
            </span>
        </x-alerta>
    @endif

    <div class="mb-6 grid grid-cols-3 gap-3">
        <x-kpi etiqueta="Ventas">{{ number_format($r['ventas']) }}</x-kpi>
        <x-kpi etiqueta="Vendido">${{ number_format((float) $r['total'], 2) }}</x-kpi>
        <x-kpi etiqueta="Canceladas">{{ number_format($r['canceladas']) }}</x-kpi>
    </div>

    <div class="mb-5 grid gap-3 sm:grid-cols-2 lg:grid-cols-6">
        <input wire:model.live.debounce.300ms="buscar" type="search" placeholder="Folio" aria-label="Folio o folio provisional" autocomplete="off"
               class="block w-full rounded-lg border border-anil-200 bg-white px-3.5 py-2.5 text-base placeholder:text-anil-300 focus:border-anil-500 focus:ring-4 focus:ring-anil-500/15 focus:outline-none">
        <input wire:model.live="desde" type="date" aria-label="Desde" class="block w-full rounded-lg border border-anil-200 bg-white px-3.5 py-2.5 text-base focus:border-anil-500 focus:ring-4 focus:ring-anil-500/15 focus:outline-none">
        <input wire:model.live="hasta" type="date" aria-label="Hasta" class="block w-full rounded-lg border border-anil-200 bg-white px-3.5 py-2.5 text-base focus:border-anil-500 focus:ring-4 focus:ring-anil-500/15 focus:outline-none">
        <x-select wire:model.live="caja" aria-label="Caja">
            <option value="">Todas las cajas</option>
            @foreach ($this->cajas as $c)<option value="{{ $c->id }}">{{ $c->nombre }}</option>@endforeach
        </x-select>
        @if ($this->veTodas)
            <x-select wire:model.live="cajero" aria-label="Vendedor">
                <option value="">Todos los vendedores</option>
                @foreach ($this->cajeros as $u)<option value="{{ $u->id }}">{{ $u->name }}</option>@endforeach
            </x-select>
        @endif
        <x-select wire:model.live="estado" aria-label="Estado">
            <option value="">Todas</option>
            <option value="completada">Completadas</option>
            <option value="cancelada">Canceladas</option>
            @if ($this->veTodas)<option value="avisos">Con avisos por revisar</option>@endif
        </x-select>
    </div>

    @php $lista = $this->ventas; @endphp

    @if ($lista->isEmpty())
        <x-empty icono="receipt" titulo="No hay ventas en este periodo" texto="Cambia las fechas o los filtros para ver otras ventas." />
    @else
        <div class="overflow-hidden rounded-xl border border-anil-100 bg-white">
            <ul class="divide-y divide-anil-50">
                @foreach ($lista as $v)
                    <li wire:key="v-{{ $v->id }}">
                        <a href="{{ route('ventas.ver', $v) }}" wire:navigate class="grid min-h-16 grid-cols-[minmax(0,1fr)_auto] items-center gap-x-4 gap-y-1 px-4 py-3 hover:bg-anil-50/60 sm:grid-cols-[7rem_minmax(0,1fr)_auto_6.5rem] sm:px-5">
                            <span class="col-start-1 row-start-1 font-mono text-sm font-semibold sm:col-auto sm:row-auto">{{ $v->folio }}</span>
                            <span class="order-last col-span-2 min-w-0 text-xs text-anil-600 sm:order-none sm:col-span-1">
                                {{ $v->created_at->format('d/m/Y H:i') }} · {{ $v->caja->nombre }} · {{ $v->cajero?->name ?? '—' }} · {{ $v->partidas_count }} {{ $v->partidas_count === 1 ? 'artículo' : 'artículos' }}
                            </span>
                            <span @class(['col-start-2 row-start-1 justify-self-end font-display text-lg font-extrabold sm:col-auto sm:row-start-auto', 'text-anil-400 line-through' => $v->estaCancelada()])>${{ number_format((float) $v->total, 2) }}</span>
                            <span class="sm:justify-self-end">
                                @if ($v->esDiferida())<x-badge :tono="$v->tieneAvisosPorRevisar() ? 'aviso' : 'gris'" class="mr-1">{{ $v->tieneAvisosPorRevisar() ? 'Sin internet · avisos' : 'Sin internet' }}</x-badge>@endif
                                <x-badge :tono="$v->estaCancelada() || $v->cancelada_tarde ? 'peligro' : 'ok'">{{ $v->estaCancelada() ? 'Cancelada' : ($v->cancelada_tarde ? 'Cancelada (devuelta)' : 'Completada') }}</x-badge>
                            </span>
                        </a>
                    </li>
                @endforeach
            </ul>
        </div>
        <div class="mt-5">{{ $lista->links() }}</div>
    @endif
</div>
