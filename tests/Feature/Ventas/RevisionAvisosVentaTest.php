<?php

use App\Actions\Ventas\RevisarDiferenciasVenta;
use App\Actions\Ventas\SincronizarVentaDiferida;
use App\Enums\Rol;
use App\Models\Articulo;
use App\Models\Caja;
use App\Models\Configuracion;
use App\Models\Departamento;
use App\Models\UnidadMedida;
use App\Models\User;
use App\Models\Venta;
use Database\Seeders\RolesYPermisosSeeder;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Volt\Volt;

// Bandeja de avisos de las ventas cobradas sin internet (decisión 95): el supervisor las revisa y queda constancia.

beforeEach(function () {
    $this->seed(RolesYPermisosSeeder::class);
    Configuracion::actual()->update(['vender_sin_existencia' => false]);
    $this->caja = Caja::factory()->create(['serie' => 'A']);
    $this->vendedor = User::factory()->conRol(Rol::Vendedor)->create();
    $this->encargado = User::factory()->conRol(Rol::Encargado)->create();
    abrirTurno($this->caja, $this->vendedor)->forceFill(['abierto_at' => now()->subDays(2)])->save();

    $this->leche = Articulo::factory()->create([
        'clave' => 'LECHE', 'descripcion' => 'LECHE 1L', 'costo' => '15', 'precio_1' => '25', 'existencia' => '1',
        'departamento_id' => Departamento::factory()->create()->id, 'unidad_medida_id' => UnidadMedida::factory()->create()->id,
    ]);

    $enviar = fn (string $cantidad) => app(SincronizarVentaDiferida::class)($this->vendedor, [
        'uuid' => (string) Str::uuid(), 'caja_id' => $this->caja->id, 'vendida_en' => now()->subHour()->toIso8601String(),
        'folio_provisional' => 'P-A-000001',
        'lineas' => [['articulo_id' => $this->leche->id, 'cantidad' => $cantidad, 'precio' => '25.00']],
        'pagos' => [['forma' => 'efectivo', 'monto' => '100']],
    ])['venta'];

    $this->conAviso = $enviar('2');       // pide 2 y hay 1: sin existencia suficiente
    $this->limpia = $enviar('1');          // ya no queda nada, pero esta anota aviso también…
    $this->limpia->forceFill(['diferencias' => null])->save(); // …así que se deja sin avisos para el contraste
});

it('una venta con avisos queda por revisar y una sin avisos no', function () {
    expect($this->conAviso->tieneAvisosPorRevisar())->toBeTrue()
        ->and($this->limpia->tieneAvisosPorRevisar())->toBeFalse()
        ->and(Venta::conAvisosPorRevisar()->pluck('id')->all())->toBe([$this->conAviso->id]);
});

it('el supervisor marca los avisos como revisados y queda quién y cuándo', function () {
    app(RevisarDiferenciasVenta::class)($this->conAviso, $this->encargado);

    $v = $this->conAviso->fresh();
    expect($v->diferencias_revisadas_por)->toBe($this->encargado->id)->and($v->diferencias_revisadas_en)->not->toBeNull()
        ->and($v->tieneAvisosPorRevisar())->toBeFalse()->and(Venta::conAvisosPorRevisar()->count())->toBe(0)
        ->and($v->diferencias)->toHaveCount(1); // los avisos se conservan
});

it('revisar dos veces no cambia quién la revisó primero', function () {
    $otro = User::factory()->conRol(Rol::Administrador)->create();
    app(RevisarDiferenciasVenta::class)($this->conAviso, $this->encargado);
    $primera = $this->conAviso->fresh()->diferencias_revisadas_en;

    app(RevisarDiferenciasVenta::class)($this->conAviso->fresh(), $otro);

    expect($this->conAviso->fresh()->diferencias_revisadas_por)->toBe($this->encargado->id)
        ->and($this->conAviso->fresh()->diferencias_revisadas_en->equalTo($primera))->toBeTrue();
});

it('un vendedor no puede revisar avisos y una venta sin avisos no se revisa', function () {
    expect(fn () => app(RevisarDiferenciasVenta::class)($this->conAviso, $this->vendedor))
        ->toThrow(ValidationException::class, 'No tienes permiso');
    expect(fn () => app(RevisarDiferenciasVenta::class)($this->limpia, $this->encargado))
        ->toThrow(ValidationException::class, 'no tiene avisos');
});

it('la pantalla de Ventas avisa al supervisor y filtra las ventas con avisos', function () {
    $this->actingAs($this->encargado);

    Volt::test('pages.ventas.index')->set('desde', '')->set('hasta', '')
        ->assertSee('1 venta cobrada sin internet llegó con avisos')
        ->set('estado', 'avisos')
        ->assertSee($this->conAviso->folio)->assertDontSee($this->limpia->folio);
});

it('el vendedor no ve la bandeja de avisos ni puede filtrarla', function () {
    $this->actingAs($this->vendedor);

    Volt::test('pages.ventas.index')->set('desde', '')->set('hasta', '')
        ->assertDontSee('llegó con avisos')->assertDontSee('Con avisos por revisar')
        ->set('estado', 'avisos')->assertSee($this->conAviso->folio)->assertSee($this->limpia->folio); // el filtro se ignora
});

it('el detalle muestra los avisos y el supervisor los marca desde ahí', function () {
    $this->actingAs($this->encargado);

    Volt::test('pages.ventas.ver', ['venta' => $this->conAviso])
        ->assertSee('Cobrada sin internet')->assertSee('P-A-000001')->assertSee('sin existencia suficiente')
        ->call('revisarDiferencias')
        ->assertSee('Avisos marcados como revisados.')->assertSee('Revisado por '.$this->encargado->name);

    expect($this->conAviso->fresh()->tieneAvisosPorRevisar())->toBeFalse();
});

it('el vendedor ve los avisos de su venta pero no puede marcarlos', function () {
    $this->actingAs($this->vendedor);

    Volt::test('pages.ventas.ver', ['venta' => $this->conAviso])
        ->assertSee('Un supervisor revisará estos avisos.')->assertDontSee('Marcar avisos como revisados')
        ->call('revisarDiferencias')->assertHasErrors('diferencias');

    expect($this->conAviso->fresh()->diferencias_revisadas_en)->toBeNull();
});

it('el buscador de Ventas encuentra una venta por su folio provisional', function () {
    $this->actingAs($this->encargado);

    Volt::test('pages.ventas.index')->set('desde', '')->set('hasta', '')->set('buscar', 'P-A-000001')
        ->assertSee($this->conAviso->folio)->assertSee($this->limpia->folio)
        ->set('buscar', 'P-Z-999')->assertDontSee($this->conAviso->folio);
});
