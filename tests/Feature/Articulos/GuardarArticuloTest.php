<?php

use App\Actions\Articulos\GuardarArticulo;
use App\Enums\Rol;
use App\Enums\TipoMovimiento;
use App\Models\Articulo;
use App\Models\Departamento;
use App\Models\HistorialPrecio;
use App\Models\Impuesto;
use App\Models\Proveedor;
use App\Models\UnidadMedida;
use App\Models\User;
use Database\Seeders\RolesYPermisosSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;

beforeEach(function () {
    Storage::fake('public');
    $this->depto = Departamento::factory()->create();
    $this->pieza = UnidadMedida::factory()->create();
    $this->kilo = UnidadMedida::factory()->decimal()->create();
    $this->iva = Impuesto::factory()->iva('16')->create();
    $this->guardar = app(GuardarArticulo::class);
});

function datosArticulo(array $extra = []): array
{
    return array_merge([
        'clave' => '7501',
        'descripcion' => 'REFRESCO COLA 600 ML',
        'departamento_id' => test()->depto->id,
        'unidad_medida_id' => test()->pieza->id,
        'costo' => '10',
        'precio_1' => '15',
        'inventariable' => true,
        'granel' => false,
        'activo' => true,
        'impuestos' => [],
        'claves_alternas' => [],
    ], $extra);
}

it('crea un artículo con impuestos y claves alternas', function () {
    $articulo = ($this->guardar)(null, datosArticulo([
        'impuestos' => [$this->iva->id],
        'claves_alternas' => ['ALT-1', 'ALT-2'],
        'precio_2' => '14', 'precio_3' => '',
    ]));

    expect($articulo->clave)->toBe('7501')
        ->and($articulo->impuestos)->toHaveCount(1)
        ->and($articulo->clavesAlternas->pluck('clave')->all())->toEqualCanonicalizing(['ALT-1', 'ALT-2'])
        ->and($articulo->precio_2)->toBe('14.00')
        ->and($articulo->precio_3)->toBeNull();
});

it('rechaza una clave repetida de otro artículo', function () {
    Articulo::factory()->create(['clave' => '7501']);

    expect(fn () => ($this->guardar)(null, datosArticulo()))->toThrow(ValidationException::class);
});

it('rechaza una clave principal que ya es clave alterna de otro artículo', function () {
    ($this->guardar)(null, datosArticulo(['clave' => 'A', 'claves_alternas' => ['COMUN']]));

    try {
        ($this->guardar)(null, datosArticulo(['clave' => 'COMUN']));
        $this->fail('Debió fallar');
    } catch (ValidationException $e) {
        expect($e->errors())->toHaveKey('clave');
    }
});

it('rechaza una clave alterna que ya es clave principal o alterna de otro artículo', function () {
    Articulo::factory()->create(['clave' => 'EXISTE']);
    ($this->guardar)(null, datosArticulo(['clave' => 'B', 'claves_alternas' => ['OCUPADA']]));

    foreach (['EXISTE', 'OCUPADA'] as $clave) {
        expect(fn () => ($this->guardar)(null, datosArticulo(['clave' => 'C'.$clave, 'claves_alternas' => [$clave]])))
            ->toThrow(ValidationException::class);
    }
});

it('rechaza claves alternas repetidas o iguales a la principal', function () {
    expect(fn () => ($this->guardar)(null, datosArticulo(['claves_alternas' => ['X', 'x']])))->toThrow(ValidationException::class)
        ->and(fn () => ($this->guardar)(null, datosArticulo(['claves_alternas' => ['7501']])))->toThrow(ValidationException::class);
});

it('no considera la clave alterna propia como duplicada al editar', function () {
    $articulo = ($this->guardar)(null, datosArticulo(['claves_alternas' => ['MIA']]));

    $editado = ($this->guardar)($articulo, datosArticulo(['descripcion' => 'OTRO NOMBRE', 'claves_alternas' => ['MIA', 'NUEVA']]));

    expect($editado->descripcion)->toBe('OTRO NOMBRE')
        ->and($editado->clavesAlternas->pluck('clave')->all())->toEqualCanonicalizing(['MIA', 'NUEVA']);
});

it('quita las claves alternas que ya no vienen', function () {
    $articulo = ($this->guardar)(null, datosArticulo(['claves_alternas' => ['A1', 'A2']]));

    $editado = ($this->guardar)($articulo, datosArticulo(['claves_alternas' => ['A2']]));

    expect($editado->clavesAlternas->pluck('clave')->all())->toBe(['A2']);
});

it('reserva la clave de un artículo eliminado', function () {
    $articulo = ($this->guardar)(null, datosArticulo());
    $articulo->delete();

    expect(fn () => ($this->guardar)(null, datosArticulo()))->toThrow(ValidationException::class);
});

it('exige unidad con decimales para artículos a granel', function () {
    expect(fn () => ($this->guardar)(null, datosArticulo(['granel' => true])))->toThrow(ValidationException::class);

    $ok = ($this->guardar)(null, datosArticulo(['granel' => true, 'unidad_medida_id' => $this->kilo->id]));
    expect($ok->granel)->toBeTrue();
});

it('valida que la existencia máxima no sea menor que la mínima', function () {
    expect(fn () => ($this->guardar)(null, datosArticulo(['existencia_minima' => '10', 'existencia_maxima' => '5'])))
        ->toThrow(ValidationException::class);
});

it('rechaza costos o precios negativos y departamentos inexistentes', function () {
    expect(fn () => ($this->guardar)(null, datosArticulo(['precio_1' => '-1'])))->toThrow(ValidationException::class)
        ->and(fn () => ($this->guardar)(null, datosArticulo(['costo' => '-5'])))->toThrow(ValidationException::class)
        ->and(fn () => ($this->guardar)(null, datosArticulo(['departamento_id' => 9999])))->toThrow(ValidationException::class);
});

it('registra el historial solo de lo que cambia', function () {
    $usuario = User::factory()->create();
    $articulo = ($this->guardar)(null, datosArticulo(), $usuario);

    // Alta: costo y precio 1 distintos de cero
    expect(HistorialPrecio::where('articulo_id', $articulo->id)->pluck('campo')->all())
        ->toEqualCanonicalizing(['costo', 'precio_1']);

    ($this->guardar)($articulo, datosArticulo(['precio_1' => '18', 'precio_2' => '17']), $usuario);

    $cambios = HistorialPrecio::where('articulo_id', $articulo->id)->latest('id')->take(2)->get()->keyBy('campo');

    expect($cambios)->toHaveKeys(['precio_1', 'precio_2'])
        ->and($cambios['precio_1']->valor_anterior)->toBe('15.0000')
        ->and($cambios['precio_1']->valor_nuevo)->toBe('18.0000')
        ->and($cambios['precio_2']->valor_anterior)->toBeNull()
        ->and($cambios['precio_1']->user_id)->toBe($usuario->id)
        ->and(HistorialPrecio::where('articulo_id', $articulo->id)->count())->toBe(4);
});

it('no genera historial si los precios no cambian', function () {
    $articulo = ($this->guardar)(null, datosArticulo());
    $antes = HistorialPrecio::count();

    ($this->guardar)($articulo, datosArticulo(['descripcion' => 'SOLO NOMBRE', 'costo' => '10.0000', 'precio_1' => '15.00']));

    expect(HistorialPrecio::count())->toBe($antes);
});

it('ignora costo y precios cuando el usuario no tiene permiso', function () {
    $articulo = ($this->guardar)(null, datosArticulo());

    $editado = ($this->guardar)($articulo, datosArticulo(['precio_1' => '999', 'costo' => '500', 'descripcion' => 'NUEVO']), puedePrecios: false);

    expect($editado->descripcion)->toBe('NUEVO')
        ->and($editado->precio_1)->toBe('15.00')
        ->and($editado->costo)->toBe('10.0000')
        ->and(HistorialPrecio::count())->toBe(2);
});

it('guarda la imagen y borra la anterior al reemplazarla', function () {
    $articulo = ($this->guardar)(null, datosArticulo(), imagen: UploadedFile::fake()->image('a.png'));
    $primera = $articulo->imagen_ruta;
    Storage::disk('public')->assertExists($primera);

    $articulo = ($this->guardar)($articulo, datosArticulo(), imagen: UploadedFile::fake()->image('b.png'));

    Storage::disk('public')->assertMissing($primera);
    Storage::disk('public')->assertExists($articulo->imagen_ruta);

    $articulo = ($this->guardar)($articulo, datosArticulo(), quitarImagen: true);
    expect($articulo->imagen_ruta)->toBeNull();
});

it('busca por clave, clave alterna o descripción', function () {
    $a = ($this->guardar)(null, datosArticulo(['clave' => 'AAA111', 'descripcion' => 'LECHE ENTERA', 'claves_alternas' => ['LECHE-ALT']]));
    ($this->guardar)(null, datosArticulo(['clave' => 'BBB222', 'descripcion' => 'PAN BLANCO']));

    expect(Articulo::buscar('aaa')->pluck('id')->all())->toBe([$a->id])
        ->and(Articulo::buscar('leche-alt')->pluck('id')->all())->toBe([$a->id])
        ->and(Articulo::buscar('blanco')->count())->toBe(1)
        ->and(Articulo::buscar('')->count())->toBe(2)
        ->and(Articulo::buscar('100%')->count())->toBe(0);
});

it('encuentra por clave exacta, principal o alterna', function () {
    $a = ($this->guardar)(null, datosArticulo(['clave' => 'AAA111', 'claves_alternas' => ['ZZZ9']]));

    expect(Articulo::porClave('AAA111')?->id)->toBe($a->id)
        ->and(Articulo::porClave('ZZZ9')?->id)->toBe($a->id)
        ->and(Articulo::porClave('AAA'))->toBeNull()
        ->and(Articulo::porClave(''))->toBeNull();
});

it('calcula margen y precio sin impuestos del artículo', function () {
    $a = ($this->guardar)(null, datosArticulo(['costo' => '100', 'precio_1' => '150.80', 'impuestos' => [$this->iva->id]]));

    expect($a->tasaImpuestos())->toBe('16.0000')
        ->and($a->margen())->toBe('33.69') // (150.80 − 100) ÷ 150.80, con impuestos en ambos
        ->and($a->precioSinImpuestos())->toBe('130.0000');
});

it('al crear con existencia inicial deja la existencia y la anota en el historial', function () {
    $this->seed(RolesYPermisosSeeder::class);
    $admin = User::factory()->conRol(Rol::Administrador)->create();

    $articulo = ($this->guardar)(null, datosArticulo(['existencia_inicial' => '24']), $admin);

    $movimiento = $articulo->movimientos()->first();
    expect($articulo->refresh()->existencia)->toBe('24.000')
        ->and($articulo->movimientos()->count())->toBe(1)
        ->and($movimiento->tipo)->toBe(TipoMovimiento::Inicial)
        ->and($movimiento->cantidad)->toBe('24.000')
        ->and($movimiento->user_id)->toBe($admin->id);
});

it('acepta decimales en existencia inicial solo si la unidad lo permite', function () {
    $kilo = ($this->guardar)(null, datosArticulo(['clave' => 'K1', 'unidad_medida_id' => $this->kilo->id, 'granel' => true, 'existencia_inicial' => '12.5']));
    expect($kilo->refresh()->existencia)->toBe('12.500');

    expect(fn () => ($this->guardar)(null, datosArticulo(['clave' => 'P1', 'existencia_inicial' => '2.5'])))->toThrow(ValidationException::class);
    expect(fn () => ($this->guardar)(null, datosArticulo(['clave' => 'P2', 'existencia_inicial' => '-3'])))->toThrow(ValidationException::class);
});

it('sin existencia inicial, o al editar, no se mueve el inventario', function () {
    $articulo = ($this->guardar)(null, datosArticulo(['existencia_inicial' => '']));
    expect($articulo->refresh()->existencia)->toBe('0.000')->and($articulo->movimientos()->count())->toBe(0);

    ($this->guardar)($articulo, datosArticulo(['existencia_inicial' => '50', 'descripcion' => 'OTRO NOMBRE']));
    expect($articulo->refresh()->existencia)->toBe('0.000');
});

it('sin permiso de inventario no se puede capturar existencia inicial', function () {
    $this->seed(RolesYPermisosSeeder::class);
    $cajero = User::factory()->conRol(Rol::Vendedor)->create();

    expect(fn () => ($this->guardar)(null, datosArticulo(['existencia_inicial' => '5']), $cajero))->toThrow(HttpException::class);
});

it('guarda el proveedor principal, lo valida y no lo cambia si el dato no viene', function () {
    $proveedor = Proveedor::factory()->create();
    $guardar = app(GuardarArticulo::class);
    $base = ['clave' => 'PROV-1', 'descripcion' => 'CON PROVEEDOR', 'departamento_id' => Departamento::factory()->create()->id, 'unidad_medida_id' => UnidadMedida::factory()->create()->id, 'costo' => '1', 'precio_1' => '2'];

    $a = $guardar(null, $base + ['proveedor_id' => (string) $proveedor->id]);
    expect($a->fresh()->proveedor_id)->toBe($proveedor->id);

    $a = $guardar($a, array_diff_key($base, ['proveedor_id' => 1]) + ['descripcion' => 'RENOMBRADO']); // sin la clave proveedor_id
    expect($a->fresh()->proveedor_id)->toBe($proveedor->id);

    $a = $guardar($a, $base + ['proveedor_id' => '']);
    expect($a->fresh()->proveedor_id)->toBeNull();

    expect(fn () => $guardar($a, $base + ['proveedor_id' => '99999']))->toThrow(ValidationException::class);
});

it('encuentra un artículo aunque el lector mande su UPC-A como EAN-13 con un cero al frente, y al revés', function () {
    $upc = Articulo::factory()->create(['clave' => '756702133248']);          // UPC-A guardado con 12 dígitos
    $ean = Articulo::factory()->create(['clave' => '0070847035916']);         // guardado como EAN-13 con cero
    $alterna = Articulo::factory()->create(['clave' => 'INTERNA-1']);
    $alterna->clavesAlternas()->create(['clave' => '123456789012']);

    expect(Articulo::porClave('0756702133248')?->id)->toBe($upc->id)
        ->and(Articulo::porClave('756702133248')?->id)->toBe($upc->id)
        ->and(Articulo::porClave('070847035916')?->id)->toBe($ean->id)
        ->and(Articulo::porClave('0123456789012')?->id)->toBe($alterna->id)
        ->and(Articulo::porClave('7501055363057'))->toBeNull()          // 13 dígitos sin cero al frente: no hay variante
        ->and(Articulo::porClave('0000000000000'))->toBeNull()
        ->and(Articulo::porClave('abc'))->toBeNull();
});

it('no deja dar de alta el mismo código de barras escrito con o sin el cero al frente', function () {
    $existente = Articulo::factory()->create(['clave' => '756702133248', 'descripcion' => 'TOSTADAS CASERAS']);
    $guardar = app(GuardarArticulo::class);
    $base = ['descripcion' => 'OTRO', 'departamento_id' => Departamento::factory()->create()->id, 'unidad_medida_id' => UnidadMedida::factory()->create()->id, 'costo' => '1', 'precio_1' => '2'];

    expect(fn () => $guardar(null, $base + ['clave' => '0756702133248']))->toThrow(ValidationException::class, 'TOSTADAS CASERAS');

    // El propio artículo se puede guardar con su clave sin que choque consigo mismo.
    expect($guardar($existente, array_merge($base, ['clave' => '756702133248', 'descripcion' => 'TOSTADAS CASERAS 2']))->descripcion)->toBe('TOSTADAS CASERAS 2');
});
