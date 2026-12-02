<?php

namespace Database\Seeders;

use App\Models\Cliente;
use App\Models\Compra;
use App\Models\EstadoVenta;
use App\Models\MateriaPrima;
use App\Models\Producto;
use App\Models\User;
use App\Models\Venta;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * Datos de demostración: php artisan db:seed --class=DemoSeeder
 * Solo corre si todavía no hay ventas, para no mezclarse con datos reales.
 */
class DemoSeeder extends Seeder
{
    public function run(): void
    {
        if (Venta::exists()) {
            $this->command?->warn('Ya hay ventas registradas; no se cargan datos de demostración.');
            return;
        }

        mt_srand(2026); // mismos datos en cada ejecución
        $hoy = Carbon::today();
        $desde = Carbon::create($hoy->year - 1, 1, 1); // 1 de enero del año anterior (2025)
        $mesesAtras = (int) $desde->diffInMonths($hoy->copy()->startOfMonth());

        DB::transaction(function () use ($hoy, $desde, $mesesAtras) {
            $this->call(EstadoVentaSeeder::class);
            $estados = EstadoVenta::pluck('id', 'nombre');

            // ---- Usuarios ----
            $admin = User::first() ?? User::factory()->create(['name' => 'Daniel', 'email' => 'danielescobar.987@gmail.com']);
            $vendedora = User::firstOrCreate(
                ['email' => 'mariana.lopez@example.com'],
                ['name' => 'Mariana López', 'password' => Hash::make('Demo.1234')]
            );
            $usuarios = [$admin->id, $vendedora->id];

            // ---- Clientes ----
            $clientes = collect([
                ['Ana Lucía Morales', 'ana.morales@example.com', '5512-3401'],
                ['Carlos Méndez', 'carlos.mendez@example.com', '5523-7782'],
                ['Café La Antigua', 'compras@cafelaantigua.example.com', '7832-1100'],
                ['Sofía Hernández', 'sofia.hernandez@example.com', '4455-9023'],
                ['Hotel Casa Santo Domingo', 'proveeduria@casasd.example.com', '7820-1220'],
                ['Luis Pérez', null, '3098-4417'],
                ['María Fernanda Castillo', 'mafe.castillo@example.com', '5701-6638'],
                ['Pastelería El Trigal', 'pedidos@eltrigal.example.com', '2334-8890'],
                ['José Ramírez', 'jose.ramirez@example.com', '4120-5571'],
                ['Valeria Estrada', 'valeria.estrada@example.com', '5588-2146'],
                ['Eventos Bella Vista', 'info@bellavista.example.com', '2440-7712'],
                ['Diego Alvarado', null, '3345-1029'],
            ])->map(fn ($c, $i) => Cliente::create([
                'nombre' => $c[0], 'email' => $c[1], 'telefono' => $c[2],
                // Los clientes se fueron registrando poco a poco desde 2025.
                'created_at' => $desde->copy()->addDays(3 + $i * 38),
                'updated_at' => $desde->copy()->addDays(3 + $i * 38),
            ]));

            // ---- Materias primas (stock final, costo por unidad en Q) ----
            $mps = collect([
                'cacao'    => ['Cacao en grano', 18.5, 8, 'kg', 62.00],
                'manteca'  => ['Manteca de cacao', 6.2, 4, 'kg', 95.00],
                'azucar'   => ['Azúcar', 42.0, 15, 'kg', 7.50],
                'leche'    => ['Leche en polvo', 3.1, 5, 'kg', 48.00],
                'crema'    => ['Crema de leche', 9.0, 4, 'L', 28.00],
                'almendra' => ['Almendras', 7.4, 3, 'kg', 85.00],
                'cafe'     => ['Café de Antigua molido', 5.5, 2, 'kg', 70.00],
                'vainilla' => ['Esencia de vainilla', 1.2, 0.5, 'L', 180.00],
                'cajas'    => ['Cajas de empaque', 160, 60, 'unidad', 4.50],
            ])->map(fn ($m) => MateriaPrima::create([
                'nombre' => $m[0], 'cantidadDisponible' => $m[1], 'stock_minimo' => $m[2],
                'unidadMedida' => $m[3], 'costoUnitario' => $m[4],
            ]));

            // ---- Productos con receta: [nombre, categoría, precio, stock, stock mín., receta] ----
            $defs = [
                ['Barra de chocolate 70% 100g', 'Barras', 28.00, 64, 20, ['cacao' => 0.07, 'azucar' => 0.02, 'manteca' => 0.01, 'cajas' => 1]],
                ['Barra de chocolate con leche 100g', 'Barras', 26.00, 48, 20, ['cacao' => 0.05, 'leche' => 0.02, 'azucar' => 0.03, 'cajas' => 1]],
                ['Barra con almendras 100g', 'Barras', 32.00, 12, 20, ['cacao' => 0.06, 'almendra' => 0.03, 'azucar' => 0.02, 'cajas' => 1]],
                ['Caja de trufas x12', 'Bombones', 95.00, 22, 10, ['cacao' => 0.12, 'crema' => 0.08, 'azucar' => 0.03, 'cajas' => 1]],
                ['Bombones surtidos x24', 'Bombones', 165.00, 9, 8, ['cacao' => 0.2, 'crema' => 0.1, 'almendra' => 0.05, 'cajas' => 1]],
                ['Chocolate caliente 250g', 'Bebidas', 45.00, 35, 15, ['cacao' => 0.15, 'azucar' => 0.08, 'leche' => 0.03]],
                ['Chocolate con café 100g', 'Barras', 34.00, 27, 15, ['cacao' => 0.06, 'cafe' => 0.02, 'azucar' => 0.02, 'cajas' => 1]],
                ['Tableta de cacao puro 200g', 'Cacao', 58.00, 3, 10, ['cacao' => 0.2]],
                ['Cobertura para repostería 1kg', 'Repostería', 120.00, 14, 6, ['cacao' => 0.45, 'manteca' => 0.15, 'azucar' => 0.3, 'vainilla' => 0.01]],
                ['Caja de regalo premium', 'Regalos', 210.00, 8, 5, ['cacao' => 0.25, 'crema' => 0.1, 'almendra' => 0.08, 'vainilla' => 0.005, 'cajas' => 2]],
            ];
            $productos = collect($defs)->map(function ($d) use ($mps) {
                $p = Producto::create([
                    'nombre' => $d[0], 'categoria' => $d[1], 'precio' => $d[2],
                    'cantidadDisponible' => $d[3], 'stock_minimo' => $d[4],
                ]);
                foreach ($d[5] as $clave => $cantidad) {
                    $p->materiasPrimas()->attach($mps[$clave]->id, ['cantidad_por_unidad' => $cantidad]);
                }
                return $p;
            });

            // ---- Compras de materia prima: una por mes y materia, desde enero del año anterior ----
            $proveedores = ['Cooperativa Cacao Maya', 'Distribuidora La Pradera', 'Importadora Gourmet GT', 'Finca El Quetzal'];
            foreach ($mps->values() as $i => $mp) {
                for ($mes = $mesesAtras; $mes >= 0; $mes--) {
                    $dia = $mes === 0 ? 1 + ($i % 2) : min(3 + $i * 2, 27);
                    $fecha = $hoy->copy()->subMonths($mes)->day($dia);
                    if ($fecha->gt($hoy)) continue;
                    $cantidad = round(max(2, $mp->stock_minimo * (2 + mt_rand(0, 15) / 10)), 1);
                    Compra::create([
                        'tipoTransaccion' => 'compra',
                        'monto' => round($cantidad * $mp->costoUnitario, 2),
                        'descripcion' => 'Factura ' . $proveedores[($i + $mes) % 4] . ' #' . (1000 + $i * 10 + $mes),
                        'fecha' => $fecha->toDateString(),
                        'categoria' => $mp->unidadMedida === 'unidad' ? 'Empaque' : 'Materia prima',
                        'usuario_id' => $usuarios[($i + $mes) % 2],
                        'materia_prima_id' => $mp->id,
                        'cantidad' => $cantidad,
                    ]);
                }
            }
            // Un ajuste por merma.
            Compra::create([
                'tipoTransaccion' => 'ajuste', 'monto' => round(0.8 * 85, 2),
                'descripcion' => 'Merma por humedad en almacén', 'fecha' => $hoy->copy()->subDays(12)->toDateString(),
                'categoria' => 'Inventario', 'usuario_id' => $admin->id,
                'materia_prima_id' => $mps['almendra']->id, 'cantidad' => -0.8,
            ]);

            // ---- Ventas: ~1-2 por día laborable, más en diciembre y días previos ----
            for ($dia = $desde->copy(); $dia->lte($hoy); $dia->addDay()) {
                $temporada = $dia->month === 12 || ($dia->month === 11 && $dia->day > 20) ? 2 : 1;
                // El negocio fue creciendo: el año anterior vendía menos días y con menos pedidos.
                $n = $dia->year < $hoy->year
                    ? (mt_rand(1, 100) <= 55 ? mt_rand(1, 2) : 0) * $temporada
                    : mt_rand(0, 2) * $temporada;
                for ($k = 0; $k < $n; $k++) {
                    $this->crearVenta($dia->copy(), $hoy, $clientes, $productos, $usuarios, $estados);
                }
            }
            // Garantiza ventas hoy para que el modo "Hoy" también muestre datos.
            $this->crearVenta($hoy->copy(), $hoy, $clientes, $productos, $usuarios, $estados, 'Completada');
        });

        $this->command?->info(sprintf(
            'Demo cargada: %d clientes, %d materias primas, %d productos, %d compras/ajustes, %d ventas.',
            Cliente::count(), MateriaPrima::count(), Producto::count(), Compra::count(), Venta::count()
        ));
    }

    private function crearVenta($fecha, $hoy, $clientes, $productos, $usuarios, $estados, ?string $estadoForzado = null): void
    {
        $dias = $fecha->diffInDays($hoy);
        $r = mt_rand(1, 100);
        $estado = $estadoForzado ?? match (true) {
            $dias <= 2 && $r <= 40 => 'Pendiente',
            $dias <= 5 && $r <= 25 => 'Procesando',
            $r <= 6 => 'Cancelada',
            $r <= 9 => 'Reembolsada',
            default => 'Completada',
        };

        $hora = $fecha->copy()->setTime(mt_rand(9, 18), mt_rand(0, 59));
        $venta = Venta::create([
            'fecha' => $fecha->toDateString(),
            'total' => 0,
            'cliente_id' => $clientes->filter(fn ($c) => $c->created_at->lte($fecha))->whenEmpty(fn () => $clientes->take(1))->random()->id,
            'usuario_id' => $usuarios[mt_rand(0, 1)],
            'created_at' => $hora, 'updated_at' => $hora,
        ]);

        $total = 0;
        foreach ($productos->shuffle()->take(mt_rand(1, 3)) as $p) {
            $cantidad = mt_rand(1, $p->precio > 100 ? 2 : 6);
            $venta->productos()->attach($p->id, ['cantidad' => $cantidad, 'created_at' => $hora, 'updated_at' => $hora]);
            $total += $p->precio * $cantidad;
        }
        $venta->forceFill(['total' => round($total, 2)])->saveQuietly();

        // El cambio a "Completada" ocurre unas horas después de registrar la venta.
        $horasHasta = $estado === 'Completada' ? mt_rand(2, 30) : 0;
        $venta->estados()->attach($estados[$estado], [
            'created_at' => $hora->copy()->addHours($horasHasta),
            'updated_at' => $hora->copy()->addHours($horasHasta),
        ]);
    }
}
