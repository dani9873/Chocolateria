<?php

use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia as Assert;

function rutasDelGlosario(): array
{
    preg_match_all("/ruta: '([^']+)'/", file_get_contents(resource_path('js/data/glosario.js')), $m);

    return array_values(array_unique($m[1]));
}

it('muestra el glosario a los usuarios con sesión y lo protege de los invitados', function () {
    $this->get('/glosario')->assertRedirect('/login');

    iniciarSesion();
    $this->get('/glosario')->assertOk()->assertInertia(fn (Assert $p) => $p->component('Glosario'));
});

it('todos los enlaces «Ir a esta pantalla» del glosario apuntan a rutas que existen', function () {
    $rutas = rutasDelGlosario();

    expect($rutas)->not->toBeEmpty();
    foreach ($rutas as $ruta) {
        expect(Route::has($ruta))->toBeTrue("La ruta «{$ruta}» del glosario no existe");
    }
});

it('el glosario explica cada módulo del menú (si agregas una pantalla nueva, agrégala al glosario)', function () {
    $obligatorias = ['dashboard', 'ventas.index', 'clientes', 'cupones.index', 'productos', 'materiasPrimas.index', 'produccion.index',
        'conteos.index', 'compras.index', 'ordenes-compra.index', 'proveedores.index', 'gastos.index', 'metas.index', 'reportes.index'];

    expect(array_diff($obligatorias, rutasDelGlosario()))->toBe([]);
});

it('cada término del glosario tiene identificador único y una explicación', function () {
    $js = file_get_contents(resource_path('js/data/glosario.js'));
    preg_match_all("/^\s+id: '([^']+)',\n\s+termino: /m", $js, $m);

    expect($m[1])->not->toBeEmpty()
        ->and(count($m[1]))->toBe(count(array_unique($m[1])), 'Hay identificadores de término repetidos')
        ->and(substr_count($js, 'termino:'))->toBe(substr_count($js, 'definicion:') - 0);
});
