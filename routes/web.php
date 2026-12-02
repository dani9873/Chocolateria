<?php

use Illuminate\Support\Facades\Route;
use Inertia\Inertia;
use App\Http\Controllers\ProductoController;
use App\Http\Controllers\MateriaPrimaController;
use App\Http\Controllers\ClienteController;
use App\Http\Controllers\CompraController;
use App\Http\Controllers\VentaController;
use App\Http\Controllers\KPIController;
use App\Http\Controllers\CuponController;
use App\Http\Controllers\ProveedorController;
use App\Http\Controllers\OrdenCompraController;
use App\Http\Controllers\ProduccionController;
use App\Http\Controllers\ConteoController;
use App\Http\Controllers\GastoController;
use App\Http\Controllers\MetaController;
use App\Http\Controllers\ReporteController;

Route::get('/', function () {
    return Inertia::render('Welcome', [
        'canLogin' => Route::has('login'),
        'canRegister' => Route::has('register'),
    ]);
});

Route::middleware([
    'auth:sanctum',
    config('jetstream.auth_session'),
    'verified',
])->group(function () {
    Route::get('/dashboard', function () {
        return Inertia::render('Dashboard');
    })->name('dashboard');

    Route::get('/api/kpi-data', [KPIController::class, 'getKPIData'])->name('api.kpi-data');

    Route::get('/clientes/exportar', [ClienteController::class, 'exportar'])->name('clientes.exportar');
    Route::get('/clientes', [ClienteController::class, 'index'])->name('clientes');
    Route::post('/clientes', [ClienteController::class, 'store'])->name('clientes.store');
    Route::put('/clientes/{id}', [ClienteController::class, 'update'])->name('clientes.update');
    Route::delete('/clientes/{id}', [ClienteController::class, 'destroy'])->name('clientes.destroy');

    Route::get('/productos', [ProductoController::class, 'index'])->name('productos');
    Route::post('/productos', [ProductoController::class, 'store'])->name('productos.store');
    Route::post('/productos/materia-prima', [ProductoController::class, 'agregarMateriaPrima'])->name('producto.materia-prima.store');
    Route::delete('/productos/{producto}/materia-prima/{materiaPrima}', [ProductoController::class, 'eliminarMateriaPrima'])->name('producto.materia-prima.destroy');
    Route::put('/productos/{id}', [ProductoController::class, 'update'])->name('productos.update');
    Route::delete('/productos/{id}', [ProductoController::class, 'destroy'])->name('productos.destroy');

    Route::get('/materiasPrimas', [MateriaPrimaController::class, 'index'])->name('materiasPrimas.index');
    Route::post('/materiasPrimas', [MateriaPrimaController::class, 'store'])->name('materiasPrimas.store');
    Route::put('/materiasPrimas/{id}', [MateriaPrimaController::class, 'update'])->name('materiasPrimas.update');
    Route::delete('/materiasPrimas/{id}', [MateriaPrimaController::class, 'destroy'])->name('materiasPrimas.destroy');
    Route::post('/materias-primas/add-product-relation', [MateriaPrimaController::class, 'addProductRelation'])->name('materiasPrimas.add-product-relation');
    Route::delete('/materias-primas/{materiaPrima}/remove-product-relation/{producto}', [MateriaPrimaController::class, 'removeProductRelation'])->name('materiasPrimas.remove-product-relation');
    Route::post('/materias-primas/update-inventory', [MateriaPrimaController::class, 'updateInventory'])->name('materiasPrimas.update-inventory');

    Route::get('/compras/exportar', [CompraController::class, 'exportar'])->name('compras.exportar');
    Route::get('/compras', [CompraController::class, 'index'])->name('compras.index');
    Route::post('/compras', [CompraController::class, 'store'])->name('compras.store');
    Route::put('/compras/{compra}', [CompraController::class, 'update'])->name('compras.update');
    Route::delete('/compras/{compra}', [CompraController::class, 'destroy'])->name('compras.destroy');

    Route::get('/ventas/exportar', [VentaController::class, 'exportar'])->name('ventas.exportar');
    Route::get('/ventas', [VentaController::class, 'index'])->name('ventas.index');
    Route::post('/ventas', [VentaController::class, 'store'])->name('ventas.store');
    Route::put('/ventas/{venta}', [VentaController::class, 'update'])->name('ventas.update');
    Route::put('/ventas/{id}/estado', [VentaController::class, 'updateEstado'])->name('ventas.updateEstado');
    Route::delete('/ventas/{venta}', [VentaController::class, 'destroy'])->name('ventas.destroy');
    Route::post('/ventas/{venta}/convertir', [VentaController::class, 'convertir'])->name('ventas.convertir');
    Route::post('/ventas/{venta}/pagos', [VentaController::class, 'storePago'])->name('ventas.pagos.store');
    Route::delete('/ventas/{venta}/pagos/{pago}', [VentaController::class, 'destroyPago'])->name('ventas.pagos.destroy');

    Route::get('/materiasPrimas/{materiaPrima}/precios', [MateriaPrimaController::class, 'historialPrecios'])->name('materiasPrimas.precios');

    Route::get('/proveedores', [ProveedorController::class, 'index'])->name('proveedores.index');
    Route::post('/proveedores', [ProveedorController::class, 'store'])->name('proveedores.store');
    Route::put('/proveedores/{proveedor}', [ProveedorController::class, 'update'])->name('proveedores.update');
    Route::delete('/proveedores/{proveedor}', [ProveedorController::class, 'destroy'])->name('proveedores.destroy');

    Route::get('/ordenes-compra', [OrdenCompraController::class, 'index'])->name('ordenes-compra.index');
    Route::post('/ordenes-compra', [OrdenCompraController::class, 'store'])->name('ordenes-compra.store');
    Route::put('/ordenes-compra/{orden}', [OrdenCompraController::class, 'update'])->name('ordenes-compra.update');
    Route::post('/ordenes-compra/{orden}/recibir', [OrdenCompraController::class, 'recibir'])->name('ordenes-compra.recibir');
    Route::post('/ordenes-compra/{orden}/pagar', [OrdenCompraController::class, 'pagar'])->name('ordenes-compra.pagar');
    Route::post('/ordenes-compra/{orden}/cancelar', [OrdenCompraController::class, 'cancelar'])->name('ordenes-compra.cancelar');
    Route::delete('/ordenes-compra/{orden}', [OrdenCompraController::class, 'destroy'])->name('ordenes-compra.destroy');

    Route::get('/produccion', [ProduccionController::class, 'index'])->name('produccion.index');
    Route::post('/produccion', [ProduccionController::class, 'store'])->name('produccion.store');
    Route::delete('/produccion/{produccion}', [ProduccionController::class, 'destroy'])->name('produccion.destroy');

    Route::get('/conteos', [ConteoController::class, 'index'])->name('conteos.index');
    Route::post('/conteos', [ConteoController::class, 'store'])->name('conteos.store');
    Route::put('/conteos/{conteo}', [ConteoController::class, 'guardar'])->name('conteos.guardar');
    Route::post('/conteos/{conteo}/aplicar', [ConteoController::class, 'aplicar'])->name('conteos.aplicar');
    Route::delete('/conteos/{conteo}', [ConteoController::class, 'destroy'])->name('conteos.destroy');

    Route::get('/gastos/exportar', [GastoController::class, 'exportar'])->name('gastos.exportar');
    Route::get('/gastos', [GastoController::class, 'index'])->name('gastos.index');
    Route::post('/gastos', [GastoController::class, 'store'])->name('gastos.store');
    Route::put('/gastos/{gasto}', [GastoController::class, 'update'])->name('gastos.update');
    Route::delete('/gastos/{gasto}', [GastoController::class, 'destroy'])->name('gastos.destroy');

    Route::get('/metas', [MetaController::class, 'index'])->name('metas.index');
    Route::post('/metas', [MetaController::class, 'guardar'])->name('metas.guardar');

    Route::get('/glosario', fn () => Inertia::render('Glosario'))->name('glosario');

    Route::get('/reportes', [ReporteController::class, 'index'])->name('reportes.index');
    Route::get('/api/reportes', [ReporteController::class, 'datos'])->name('api.reportes');

    Route::get('/cupones', [CuponController::class, 'index'])->name('cupones.index');
    Route::post('/cupones', [CuponController::class, 'store'])->name('cupones.store');
    Route::put('/cupones/{cupon}', [CuponController::class, 'update'])->name('cupones.update');
    Route::delete('/cupones/{cupon}', [CuponController::class, 'destroy'])->name('cupones.destroy');

    Route::get('{any}', function () {
        return redirect()->route('dashboard');
    })->where('any', '.*');
});

Route::middleware('guest')->group(function () {
    Route::get('/login', function () {
        return Inertia::render('Auth/Login');
    })->name('login');
    Route::get('/register', function () {
        return Inertia::render('Auth/Register');
    })->name('register');
});

Route::get('{any}', function () {
    return redirect()->route('login');
})->where('any', '.*');
