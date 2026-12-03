<?php

use App\Actions\Ventas\RegistrarVenta;
use App\Actions\Ventas\SincronizarVentaDiferida;
use App\Enums\Rol;
use App\Models\Articulo;
use App\Models\Caja;
use App\Models\Configuracion;
use App\Models\Departamento;
use App\Models\HistorialPrecio;
use App\Models\Impuesto;
use App\Models\MovimientoInventario;
use App\Models\Turno;
use App\Models\UnidadMedida;
use App\Models\User;
use App\Models\Venta;
use Database\Seeders\RolesYPermisosSeeder;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

// Ventas cobradas en la caja sin internet y enviadas después (decisión 95).

beforeEach(function () {
    $this->seed(RolesYPermisosSeeder::class);
    $this->caja = Caja::factory()->create(['serie' => 'A']);
    $this->vendedor = User::factory()->conRol(Rol::Vendedor)->create();
    $this->encargado = User::factory()->conRol(Rol::Encargado)->create();
    // El turno lleva días abierto: lo cobrado «hace un rato» cae dentro de él.
    abrirTurno($this->caja, $this->vendedor)->forceFill(['abierto_at' => now()->subDays(2)])->save();

    $depto = Departamento::factory()->create();
    $pieza = UnidadMedida::factory()->create();
    $this->leche = Articulo::factory()->create([
        'clave' => 'LECHE', 'descripcion' => 'LECHE 1L', 'departamento_id' => $depto->id, 'unidad_medida_id' => $pieza->id,
        'costo' => '15', 'precio_1' => '25', 'existencia' => '10',
    ]);
    $this->refresco = Articulo::factory()->create([
        'clave' => 'COLA', 'descripcion' => 'COLA 600', 'departamento_id' => $depto->id, 'unidad_medida_id' => $pieza->id,
        'costo' => '10', 'precio_1' => '116', 'existencia' => '5',
    ]);
    $this->refresco->impuestos()->sync([Impuesto::factory()->iva('16')->create()->id]);

    $this->sincronizar = app(SincronizarVentaDiferida::class);
});

/** Lo que manda la caja al enviar una venta cobrada sin internet. */
function ventaDiferida(array $cambios = []): array
{
    return array_replace([
        'uuid' => (string) Str::uuid(),
        'caja_id' => test()->caja->id,
        'vendida_en' => now()->subMinutes(30)->toIso8601String(),
        'folio_provisional' => 'P-A-000001',
        'lineas' => [['articulo_id' => test()->leche->id, 'cantidad' => '2', 'precio' => '25.00']],
        'pagos' => [['forma' => 'efectivo', 'monto' => '100']],
    ], $cambios);
}

it('registra la venta con sus precios, la hora real, el folio definitivo y el provisional', function () {
    $hora = now()->subHours(3)->startOfMinute();
    $datos = ventaDiferida(['vendida_en' => $hora->copy()->utc()->toIso8601String()]);

    ['venta' => $venta, 'nueva' => $nueva] = ($this->sincronizar)($this->vendedor, $datos);

    expect($nueva)->toBeTrue()
        ->and($venta->origen)->toBe('diferida')
        ->and($venta->uuid)->toBe($datos['uuid'])
        ->and($venta->folio)->toBe('A-000001')
        ->and($venta->folio_provisional)->toBe('P-A-000001')
        ->and($venta->total)->toBe('50.00')
        ->and($venta->cambio)->toBe('50.00')
        ->and($venta->user_id)->toBe($this->vendedor->id)
        ->and($venta->diferencias)->toBeNull()
        ->and($venta->created_at->equalTo($hora))->toBeTrue()
        ->and($venta->vendida_en->equalTo($hora))->toBeTrue()
        ->and($this->leche->fresh()->existencia)->toBe('8.000');
});

it('enviar dos veces la misma venta no la duplica ni descuenta dos veces el inventario', function () {
    $datos = ventaDiferida();

    $primera = ($this->sincronizar)($this->vendedor, $datos);
    $segunda = ($this->sincronizar)($this->vendedor, $datos);

    expect($primera['nueva'])->toBeTrue()
        ->and($segunda['nueva'])->toBeFalse()
        ->and($segunda['venta']->id)->toBe($primera['venta']->id)
        ->and(Venta::query()->count())->toBe(1)
        ->and(MovimientoInventario::query()->where('articulo_id', $this->leche->id)->count())->toBe(1)
        ->and($this->leche->fresh()->existencia)->toBe('8.000');
});

it('otro usuario no puede reclamar una venta que ya registró alguien más', function () {
    $datos = ventaDiferida();
    ($this->sincronizar)($this->vendedor, $datos);

    expect(fn () => ($this->sincronizar)($this->encargado, $datos))
        ->toThrow(ValidationException::class, 'otro usuario');
});

it('respeta el precio con el que cobró la caja aunque ya no sea el vigente y lo anota', function () {
    // La caja cobró a $25; el dueño bajó la leche a $22 mientras no había internet.
    $this->leche->forceFill(['precio_1' => '22'])->save();

    $venta = ($this->sincronizar)($this->vendedor, ventaDiferida())['venta'];

    expect($venta->total)->toBe('50.00')
        ->and($venta->partidas->first()->precio_unitario)->toBe('25.00')
        ->and($venta->diferencias)->toHaveCount(1)
        ->and($venta->diferencias[0])->toContain('LECHE 1L')->toContain('$25.00')->toContain('$22.00');
});

it('rechaza cobrar menos que el precio vigente a quien no puede dar descuentos', function () {
    $this->leche->forceFill(['precio_1' => '30'])->save();

    expect(fn () => ($this->sincronizar)($this->vendedor, ventaDiferida()))
        ->toThrow(ValidationException::class, 'no tienes permiso para dar descuentos');

    expect(Venta::query()->count())->toBe(0)
        ->and($this->leche->fresh()->existencia)->toBe('10.000');
});

it('acepta el precio más bajo si el artículo lo tenía hace poco (lo subieron mientras no había internet)', function () {
    $this->leche->forceFill(['precio_1' => '30'])->save();
    HistorialPrecio::query()->create([
        'articulo_id' => $this->leche->id, 'campo' => 'precio_1', 'valor_anterior' => '25', 'valor_nuevo' => '30', 'origen' => 'manual',
    ]);

    $venta = ($this->sincronizar)($this->vendedor, ventaDiferida())['venta'];

    expect($venta->total)->toBe('50.00')
        ->and(collect($venta->diferencias)->join(' | '))->toBe('«LECHE 1L» se cobró a $25.00 y el precio vigente es $30.00.');
});

it('quien puede dar descuentos puede enviar un precio menor al vigente', function () {
    $cajaEncargado = Caja::factory()->create(['serie' => 'E']);
    abrirTurno($cajaEncargado, $this->encargado)->forceFill(['abierto_at' => now()->subDays(2)])->save();
    $this->leche->forceFill(['precio_1' => '30'])->save();

    $venta = ($this->sincronizar)($this->encargado, ventaDiferida(['caja_id' => $cajaEncargado->id]))['venta'];

    expect($venta->total)->toBe('50.00')
        ->and(collect($venta->diferencias)->join(' | '))->toBe('«LECHE 1L» se cobró a $25.00 y el precio vigente es $30.00.');
});

it('vende aunque no alcance la existencia: la mercancía ya salió, queda negativa y se avisa', function () {
    Configuracion::actual()->update(['vender_sin_existencia' => false]);
    $this->leche->forceFill(['existencia' => '1'])->save();

    $venta = ($this->sincronizar)($this->vendedor, ventaDiferida())['venta'];

    expect($venta->estado)->toBe('completada')
        ->and($this->leche->fresh()->existencia)->toBe('-1.000')
        ->and($venta->diferencias)->toHaveCount(1)
        ->and($venta->diferencias[0])->toContain('sin existencia suficiente')->toContain('LECHE 1L');
});

it('si la tienda permite vender sin existencia, la venta diferida no lo anota como diferencia', function () {
    $this->leche->forceFill(['existencia' => '1'])->save();

    $venta = ($this->sincronizar)($this->vendedor, ventaDiferida())['venta'];

    expect($venta->diferencias)->toBeNull()->and($this->leche->fresh()->existencia)->toBe('-1.000');
});

it('sigue rechazando por existencia las ventas normales, sin cambios', function () {
    Configuracion::actual()->update(['vender_sin_existencia' => false]);
    $this->leche->forceFill(['existencia' => '1'])->save();

    expect(fn () => app(RegistrarVenta::class)($this->caja, $this->vendedor, [['articulo_id' => $this->leche->id, 'cantidad' => '2']], [['forma' => 'efectivo', 'monto' => '100']]))
        ->toThrow(ValidationException::class, 'No hay suficiente existencia');
});

it('registra la venta aunque el artículo se haya desactivado o eliminado mientras no había internet', function () {
    $this->leche->forceFill(['activo' => false])->save();
    $this->refresco->delete();

    $venta = ($this->sincronizar)($this->vendedor, ventaDiferida([
        'lineas' => [
            ['articulo_id' => $this->leche->id, 'cantidad' => '1', 'precio' => '25'],
            ['articulo_id' => $this->refresco->id, 'cantidad' => '1', 'precio' => '116'],
        ],
        'pagos' => [['forma' => 'efectivo', 'monto' => '200']],
    ]))['venta'];

    expect($venta->total)->toBe('141.00')->and($venta->partidas)->toHaveCount(2);
});

it('calcula los impuestos igual que una venta normal', function () {
    $venta = ($this->sincronizar)($this->vendedor, ventaDiferida([
        'lineas' => [['articulo_id' => $this->refresco->id, 'cantidad' => '1', 'precio' => '116']],
        'pagos' => [['forma' => 'efectivo', 'monto' => '116']],
    ]))['venta'];

    expect($venta->total)->toBe('116.00')->and($venta->impuestos)->toBe('16.00')->and($venta->subtotal)->toBe('100.00');
});

it('no admite ventas a crédito sin internet', function () {
    expect(fn () => ($this->sincronizar)($this->vendedor, ventaDiferida(['pagos' => [['forma' => 'credito', 'monto' => '50']]])))
        ->toThrow(ValidationException::class);

    expect(Venta::query()->count())->toBe(0);
});

it('exige el precio de cada línea y rechaza fechas en el futuro', function () {
    expect(fn () => ($this->sincronizar)($this->vendedor, ventaDiferida(['lineas' => [['articulo_id' => $this->leche->id, 'cantidad' => '1']]])))
        ->toThrow(ValidationException::class, 'Falta el precio');

    expect(fn () => ($this->sincronizar)($this->vendedor, ventaDiferida(['vendida_en' => now()->addHours(5)->toIso8601String()])))
        ->toThrow(ValidationException::class, 'futuro');
});

it('sin turno abierto no registra nada y deja la venta para revisarla', function () {
    $sinTurno = User::factory()->conRol(Rol::Vendedor)->create();

    expect(fn () => ($this->sincronizar)($sinTurno, ventaDiferida()))
        ->toThrow(ValidationException::class, 'Abre tu turno');

    expect(Venta::query()->count())->toBe(0);
});

it('avisa si la venta es anterior a la apertura del turno', function () {
    $venta = ($this->sincronizar)($this->vendedor, ventaDiferida(['vendida_en' => now()->subDays(3)->toIso8601String()]))['venta'];

    expect($venta->diferencias)->toHaveCount(1)->and($venta->diferencias[0])->toContain('antes de abrir este turno');
});

it('una venta normal no lleva marcas de venta diferida', function () {
    $venta = app(RegistrarVenta::class)($this->caja, $this->vendedor, [['articulo_id' => $this->leche->id, 'cantidad' => '1']], [['forma' => 'efectivo', 'monto' => '25']]);

    expect($venta->uuid)->toBeNull()->and($venta->origen)->toBe('caja')->and($venta->esDiferida())->toBeFalse()->and($venta->diferencias)->toBeNull();
});

// ─── Rutas ───────────────────────────────────────────────────────────────────

it('la ruta de sincronizar responde con el folio y es idempotente', function () {
    $datos = ventaDiferida();

    $r1 = $this->actingAs($this->vendedor)->postJson(route('pos.sincronizar'), $datos)->assertOk()
        ->assertJson(['ok' => true, 'nueva' => true, 'folio' => 'A-000001', 'folio_provisional' => 'P-A-000001', 'total' => '50.00']);
    $this->actingAs($this->vendedor)->postJson(route('pos.sincronizar'), $datos)->assertOk()
        ->assertJson(['ok' => true, 'nueva' => false, 'id' => $r1->json('id')]);

    expect(Venta::query()->count())->toBe(1);
});

it('la ruta de sincronizar devuelve 422 con el motivo cuando la venta no se puede registrar', function () {
    $this->actingAs($this->vendedor)->postJson(route('pos.sincronizar'), ventaDiferida(['pagos' => [['forma' => 'efectivo', 'monto' => '10']]]))
        ->assertStatus(422)
        ->assertJson(['ok' => false])
        ->assertJsonPath('mensaje', fn ($m) => str_contains($m, 'Falta dinero'));

    $this->actingAs($this->vendedor)->postJson(route('pos.sincronizar'), ['lineas' => [], 'pagos' => []])->assertStatus(422);
});

it('quien no puede cobrar no puede sincronizar ni bajar el catálogo', function () {
    $sinPermiso = User::factory()->create();

    $this->actingAs($sinPermiso)->postJson(route('pos.sincronizar'), ventaDiferida())->assertForbidden();
    $this->actingAs($sinPermiso)->getJson(route('pos.catalogo'))->assertForbidden();
});

it('sin sesión la sincronización y el catálogo piden iniciar sesión', function () {
    $this->postJson(route('pos.sincronizar'), ventaDiferida())->assertUnauthorized();
    $this->getJson(route('pos.catalogo'))->assertUnauthorized();
});

it('el catálogo completo trae los artículos activos con claves, impuestos y precios', function () {
    $this->leche->clavesAlternas()->create(['clave' => '7501000000011']);
    Articulo::factory()->create(['clave' => 'VIEJO', 'activo' => false, 'departamento_id' => $this->leche->departamento_id, 'unidad_medida_id' => $this->leche->unidad_medida_id]);

    $r = $this->actingAs($this->vendedor)->getJson(route('pos.catalogo'))->assertOk();

    $leche = collect($r->json('articulos'))->firstWhere('clave', 'LECHE');
    $cola = collect($r->json('articulos'))->firstWhere('clave', 'COLA');

    expect($r->json('articulos'))->toHaveCount(2)
        ->and($r->json('siguiente'))->toBeNull()
        ->and($r->json('ahora'))->not->toBeEmpty()
        ->and($leche['claves'])->toBe(['7501000000011'])
        ->and($leche['precios'][0])->toBe('25.00')
        ->and($leche['existencia'])->toBe('10.000')
        ->and((float) $cola['tasa'])->toBe(16.0)
        ->and($cola['impuestos'][0]['nombre'])->toBe($this->refresco->impuestos->first()->nombre);
});

it('el catálogo incremental trae solo lo que cambió, incluidos los desactivados y eliminados', function () {
    $this->travel(-2)->hours();
    $viejo = Articulo::factory()->create(['clave' => 'SINCAMBIO', 'departamento_id' => $this->leche->departamento_id, 'unidad_medida_id' => $this->leche->unidad_medida_id]);
    $this->leche->touch();
    $this->refresco->touch();
    $this->travelBack();

    $desde = now()->subHour()->toIso8601String();
    $this->leche->forceFill(['activo' => false])->save();
    $this->refresco->delete();
    $nuevo = Articulo::factory()->create(['clave' => 'NUEVO', 'departamento_id' => $this->leche->departamento_id, 'unidad_medida_id' => $this->leche->unidad_medida_id]);

    $r = $this->actingAs($this->vendedor)->getJson(route('pos.catalogo', ['desde' => $desde]))->assertOk();
    $porClave = collect($r->json('articulos'))->keyBy('clave');

    expect($porClave->keys()->sort()->values()->all())->toBe(['COLA', 'LECHE', 'NUEVO'])
        ->and($porClave['LECHE']['activo'])->toBeFalse()
        ->and($porClave['COLA']['eliminado'])->toBeTrue()
        ->and($porClave['NUEVO']['activo'])->toBeTrue()
        ->and($porClave->has($viejo->clave))->toBeFalse();
});

it('el catálogo va en páginas por id', function () {
    Articulo::factory()->count(1002)->create(['departamento_id' => $this->leche->departamento_id, 'unidad_medida_id' => $this->leche->unidad_medida_id]);

    $primera = $this->actingAs($this->vendedor)->getJson(route('pos.catalogo'))->assertOk();
    $segunda = $this->actingAs($this->vendedor)->getJson(route('pos.catalogo', ['despues' => $primera->json('siguiente')]))->assertOk();

    expect($primera->json('articulos'))->toHaveCount(1000)
        ->and($primera->json('siguiente'))->not->toBeNull()
        ->and($segunda->json('articulos'))->toHaveCount(4)
        ->and($segunda->json('siguiente'))->toBeNull();
});

it('una fecha inválida en el catálogo se ignora y se entrega el catálogo completo', function () {
    $r = $this->actingAs($this->vendedor)->getJson(route('pos.catalogo', ['desde' => 'no-es-fecha']))->assertOk();

    expect($r->json('articulos'))->toHaveCount(2);
});

it('rechaza una venta con más de siete días sin enviarse: una fecha vieja no sirve para cobrar con un precio antiguo', function () {
    // El vendedor no puede dar descuentos y el artículo tuvo antes un precio menor: con una fecha vieja se colaría.
    HistorialPrecio::query()->create([
        'articulo_id' => $this->leche->id, 'campo' => 'precio_1', 'valor_anterior' => '10.00', 'valor_nuevo' => '25.00', 'origen' => 'manual',
    ]);

    expect(fn () => ($this->sincronizar)($this->vendedor, ventaDiferida([
        'vendida_en' => now()->subYears(2)->toIso8601String(),
        'lineas' => [['articulo_id' => $this->leche->id, 'cantidad' => '1', 'precio' => '10.00']],
    ])))->toThrow(ValidationException::class, 'más de 7 días');

    expect(Venta::query()->count())->toBe(0);
});

it('no recorta en silencio una venta con demasiados renglones o pagos: la rechaza', function () {
    $lineas = array_fill(0, 301, ['articulo_id' => $this->leche->id, 'cantidad' => '1', 'precio' => '25.00']);
    expect(fn () => ($this->sincronizar)($this->vendedor, ventaDiferida(['lineas' => $lineas])))->toThrow(ValidationException::class);

    $pagos = array_fill(0, 7, ['forma' => 'efectivo', 'monto' => '10']);
    expect(fn () => ($this->sincronizar)($this->vendedor, ventaDiferida(['pagos' => $pagos])))->toThrow(ValidationException::class);

    expect(Venta::query()->count())->toBe(0);
});

it('sin turno abierto el envío responde con el error de turno para que la caja la deje guardada', function () {
    $sinTurno = User::factory()->conRol(Rol::Vendedor)->create();

    $this->actingAs($sinTurno)->postJson(route('pos.sincronizar'), ventaDiferida())
        ->assertStatus(422)->assertJsonPath('ok', false)->assertJsonStructure(['errores' => ['turno']]);
});

it('un reloj adelantado unas horas no deja la venta atorada: se toma la hora del servidor', function () {
    $venta = ($this->sincronizar)($this->vendedor, ventaDiferida(['vendida_en' => now()->addMinutes(40)->toIso8601String()]))['venta'];

    expect($venta->vendida_en->lte(now()->addMinute()))->toBeTrue()->and($venta->created_at->lte(now()->addMinute()))->toBeTrue();
});

it('una venta cobrada en un turno que ya cerró entra en el turno abierto y avisa del efectivo', function () {
    $cerrado = Turno::query()->where('caja_id', $this->caja->id)->latest('id')->first();
    $cerrado->forceFill([
        'estado' => 'cerrado', 'abierto_at' => now()->subDays(2), 'cerrado_at' => now()->subHours(2), 'cerrado_por' => $this->vendedor->id,
        'caja_abierta_id' => null, 'usuario_abierto_id' => null,
    ])->save();
    $nuevo = abrirTurno($this->caja, $this->vendedor);

    $venta = ($this->sincronizar)($this->vendedor, ventaDiferida(['vendida_en' => now()->subHours(3)->toIso8601String()]))['venta'];

    expect($venta->turno_id)->toBe($nuevo->id)
        ->and($venta->diferencias[0])->toContain("turno #{$cerrado->id}")->toContain('ya estaba cerrado')->toContain('sobrante');
});
