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

    Route::get('/compras', [CompraController::class, 'index'])->name('compras.index');
    Route::post('/compras', [CompraController::class, 'store'])->name('compras.store');
    Route::put('/compras/{compra}', [CompraController::class, 'update'])->name('compras.update');
    Route::delete('/compras/{compra}', [CompraController::class, 'destroy'])->name('compras.destroy');

    Route::get('/ventas', [VentaController::class, 'index'])->name('ventas.index');
    Route::post('/ventas', [VentaController::class, 'store'])->name('ventas.store');
    Route::put('/ventas/{venta}', [VentaController::class, 'update'])->name('ventas.update');
    Route::put('/ventas/{id}/estado', [VentaController::class, 'updateEstado'])->name('ventas.updateEstado');
    Route::delete('/ventas/{venta}', [VentaController::class, 'destroy'])->name('ventas.destroy');
    Route::post('/ventas/{venta}/convertir', [VentaController::class, 'convertir'])->name('ventas.convertir');
    Route::post('/ventas/{venta}/pagos', [VentaController::class, 'storePago'])->name('ventas.pagos.store');
    Route::delete('/ventas/{venta}/pagos/{pago}', [VentaController::class, 'destroyPago'])->name('ventas.pagos.destroy');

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
