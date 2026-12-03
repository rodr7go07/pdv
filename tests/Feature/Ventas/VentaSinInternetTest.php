<?php

use App\Actions\Articulos\GuardarArticulo;
use App\Actions\Ventas\SincronizarVentaDiferida;
use App\Enums\Rol;
use App\Models\Articulo;
use App\Models\Caja;
use App\Models\Departamento;
use App\Models\MovimientoInventario;
use App\Models\Turno;
use App\Models\UnidadMedida;
use App\Models\User;
use App\Models\Venta;
use Database\Seeders\CatalogosBaseSeeder;
use Database\Seeders\RolesYPermisosSeeder;
use Illuminate\Support\Str;
use Livewire\Volt\Volt;

// La caja sigue vendiendo sin internet y envía después (decisión 95): lo que toca la pantalla de Venta y el cobro.

beforeEach(function () {
    $this->seed([RolesYPermisosSeeder::class, CatalogosBaseSeeder::class]);
    $this->caja = Caja::factory()->create(['serie' => 'A', 'nombre' => 'Caja 1']);
    $this->cajero = User::factory()->conRol(Rol::Vendedor)->create();
    $this->otro = User::factory()->conRol(Rol::Vendedor)->create();
    abrirTurno($this->caja, $this->cajero);
    abrirTurno(Caja::factory()->create(['serie' => 'C']), $this->otro);
    $this->leche = Articulo::factory()->create([
        'clave' => '7501', 'descripcion' => 'LECHE ENTERA', 'precio_1' => '25', 'costo' => '15', 'existencia' => '10',
        'unidad_medida_id' => UnidadMedida::where('abreviatura', 'pza')->value('id'),
        'departamento_id' => Departamento::first()->id,
    ]);
});

it('la pantalla de Venta trae lo necesario para vender sin internet', function () {
    $this->actingAs($this->cajero)->get('/venta')->assertOk()
        // dirección del catálogo y del envío, serie para el folio provisional y de quién son las ventas guardadas
        ->assertSee('urlCatalogo', false)->assertSee('urlSincronizar', false)->assertSee('usuarioId', false)
        // la franja dice que se puede seguir vendiendo; la ventana lista lo guardado; el cobro y el éxito explican lo que pasa
        ->assertSee('Puedes seguir vendiendo', false)->assertSee('abrirVentasLocales()', false)
        ->assertSee('Ventas guardadas sin internet', false)->assertSee('Se cobró sin internet', false)
        ->assertSee('Sin internet: la venta se guarda en este equipo', false);
});

it('las demás pantallas conservan el aviso de siempre, sin prometer que se puede vender', function () {
    $this->actingAs(User::factory()->conRol(Rol::Administrador)->create())->get('/dashboard')->assertOk()
        ->assertSee('Sin internet. Espera a que vuelva la señal', false)->assertDontSee('Puedes seguir vendiendo', false);
});

it('al cobrar con un UUID la venta lo guarda como venta normal', function () {
    $uuid = (string) Str::uuid();
    $c = Volt::actingAs($this->cajero)->test('pages.pos')->instance();

    $r = $c->cobrar([['articulo_id' => $this->leche->id, 'cantidad' => '2']], [['forma' => 'efectivo', 'monto' => '100']], [], 1, null, $uuid);

    $venta = Venta::query()->first();
    expect($r)->toMatchArray(['ok' => true, 'folio' => 'A-000001'])
        ->and($venta->uuid)->toBe($uuid)->and($venta->origen)->toBe('caja')->and($venta->esDiferida())->toBeFalse();
});

it('reenviar el cobro con el mismo UUID (se perdió la respuesta) devuelve la venta sin cobrar dos veces', function () {
    $uuid = (string) Str::uuid();
    $c = Volt::actingAs($this->cajero)->test('pages.pos')->instance();
    $lineas = [['articulo_id' => $this->leche->id, 'cantidad' => '2']];
    $pagos = [['forma' => 'efectivo', 'monto' => '100']];

    $primero = $c->cobrar($lineas, $pagos, [], 1, null, $uuid);
    $segundo = $c->cobrar($lineas, $pagos, [], 1, null, $uuid);

    expect($segundo)->toBe($primero)
        ->and(Venta::count())->toBe(1)
        ->and(MovimientoInventario::query()->where('articulo_id', $this->leche->id)->count())->toBe(1)
        ->and($this->leche->fresh()->existencia)->toBe('8.000');
});

it('si el cobro se perdió y la caja lo guardó, al enviarlo el servidor reconoce la venta que ya tenía', function () {
    $uuid = (string) Str::uuid();
    $c = Volt::actingAs($this->cajero)->test('pages.pos')->instance();
    $c->cobrar([['articulo_id' => $this->leche->id, 'cantidad' => '2']], [['forma' => 'efectivo', 'monto' => '100']], [], 1, null, $uuid);

    $r = app(SincronizarVentaDiferida::class)($this->cajero, [
        'uuid' => $uuid, 'caja_id' => $this->caja->id, 'vendida_en' => now()->subMinute()->toIso8601String(), 'folio_provisional' => 'P-A-000001',
        'lineas' => [['articulo_id' => $this->leche->id, 'cantidad' => '2', 'precio' => '25.00']],
        'pagos' => [['forma' => 'efectivo', 'monto' => '100']],
    ]);

    expect($r['nueva'])->toBeFalse()->and(Venta::count())->toBe(1)->and($this->leche->fresh()->existencia)->toBe('8.000');
});

it('un UUID mal formado se ignora: el cobro funciona como siempre', function () {
    $c = Volt::actingAs($this->cajero)->test('pages.pos')->instance();

    $r = $c->cobrar([['articulo_id' => $this->leche->id, 'cantidad' => '1']], [['forma' => 'efectivo', 'monto' => '25']], [], 1, null, 'no-es-uuid');

    expect($r['ok'])->toBeTrue()->and(Venta::first()->uuid)->toBeNull();
});

it('el UUID de una venta de otro vendedor no se entrega a quien lo pide', function () {
    $uuid = (string) Str::uuid();
    Volt::actingAs($this->cajero)->test('pages.pos')->instance()
        ->cobrar([['articulo_id' => $this->leche->id, 'cantidad' => '1']], [['forma' => 'efectivo', 'monto' => '25']], [], 1, null, $uuid);

    $r = Volt::actingAs($this->otro)->test('pages.pos')->instance()
        ->cobrar([['articulo_id' => $this->leche->id, 'cantidad' => '1']], [['forma' => 'efectivo', 'monto' => '25']], [], 1, null, $uuid);

    expect($r['ok'])->toBeFalse()->and($r['mensaje'])->toContain('otro usuario')->and(Venta::count())->toBe(1);
});

it('el módulo de venta sin internet existe y la caja lo carga', function () {
    $modulo = file_get_contents(resource_path('js/sin-internet.js'));
    $pos = file_get_contents(resource_path('js/pos.js'));

    expect($modulo)->toContain('indexedDB')->toContain('export async function enviarVentas')->toContain("'pdv-enviar-ventas'")
        ->and($pos)->toContain("from './sin-internet'")->toContain('cobrarEnLocal')->toContain('consultarLocal');
});

it('el service worker guarda la pantalla de Venta para abrirla sin internet y la olvida al cerrar sesión', function () {
    $sw = file_get_contents(public_path('sw.js'));

    expect($sw)->toContain("'/venta'")->toContain('x-data="pos(')->toContain('calentar-venta')->toContain('olvidar-venta')
        ->toContain("'/login'")->toContain('offline.html');
});

it('toda pantalla con sesión dice de quién es el equipo para leer las ventas guardadas', function () {
    $this->actingAs($this->cajero)->get('/venta')->assertOk()
        ->assertSee('<meta name="usuario-id" content="'.$this->cajero->id.'">', false);

    auth()->logout();
    $this->get('/login')->assertOk()->assertDontSee('usuario-id', false);
});

it('no se puede cerrar el turno mientras haya ventas guardadas sin internet en el equipo', function () {
    $this->actingAs($this->cajero)->get('/caja')->assertOk()
        ->assertSee('$store.sinInternet.pendientes', false)->assertSee('todavía no se envían al servidor', false);

    $this->actingAs($this->cajero)->get(route('caja.turno', Turno::abiertoDe($this->cajero)))
        ->assertOk()->assertSee('todavía no se envían al servidor', false);
});

it('el módulo avisa a las demás pantallas cuando cambian las ventas guardadas', function () {
    $modulo = file_get_contents(resource_path('js/sin-internet.js'));
    $app = file_get_contents(resource_path('js/app.js'));

    expect($modulo)->toContain('export function registrarSinInternet')->toContain("'pdv-ventas-guardadas'")
        ->and($app)->toContain('registrarSinInternet(window.Alpine)')->toContain('olvidar-venta');
});

it('la caja ofrece el ticket provisional y descartar una venta rechazada, con los datos para armarlo', function () {
    $this->actingAs($this->cajero)->get('/venta')->assertOk()
        ->assertSee('Imprimir ticket provisional', false)->assertSee('imprimirTicketProvisional(exito.ticket)', false)
        ->assertSee('descartarVentaLocal(v.uuid)', false)
        // datos del ticket que la pantalla manda a la caja: tienda, caja, quien atiende, ancho del papel y etiquetas de pago
        ->assertSee('anchoPapel', false)->assertSee('formasPago', false)->assertSee('cajaNombre', false);

    $js = file_get_contents(resource_path('js/ticket-provisional.js'));
    expect($js)->toContain('export function htmlTicketProvisional')->toContain('TICKET PROVISIONAL')->toContain('folio definitivo');
});

it('al editar solo las claves alternas el artículo llega al catálogo incremental de las cajas', function () {
    $desde = now()->subMinute()->toIso8601String();
    Articulo::whereKey($this->leche->id)->update(['updated_at' => now()->subDay()]);

    app(GuardarArticulo::class)(
        $this->leche->fresh(), [
            'clave' => '7501', 'descripcion' => 'LECHE ENTERA', 'precio_1' => '25', 'costo' => '15',
            'unidad_medida_id' => $this->leche->unidad_medida_id, 'departamento_id' => $this->leche->departamento_id,
            'claves_alternas' => ['LECHE-ALT'], 'impuestos' => [],
        ], User::factory()->conRol(Rol::Administrador)->create(),
    );

    $r = $this->actingAs($this->cajero)->getJson(route('pos.catalogo', ['desde' => $desde]))->assertOk();

    expect(collect($r->json('articulos'))->firstWhere('clave', '7501')['claves'] ?? [])->toContain('LECHE-ALT');
});
