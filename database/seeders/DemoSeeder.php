<?php

namespace Database\Seeders;

use App\Models\Cliente;
use App\Models\Compra;
use App\Models\Conteo;
use App\Models\Cupon;
use App\Models\Gasto;
use App\Models\Meta;
use App\Models\OrdenCompra;
use App\Models\Produccion;
use App\Models\Proveedor;
use App\Models\EstadoVenta;
use App\Models\MateriaPrima;
use App\Models\Pago;
use App\Models\Producto;
use App\Models\User;
use App\Models\Venta;
use App\Support\CalculoVenta;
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
    private array $cupones = [];
    private array $direcciones = [
        'Zona 10, 6a avenida 12-45, Ciudad de Guatemala',
        'Zona 14, Boulevard Los Próceres 18-20',
        '4a calle poniente No. 8, Antigua Guatemala',
        'Zona 15, Vista Hermosa II, casa 14',
        'Carretera a El Salvador km 14.5, Condado Concepción',
        'Zona 1, 5a avenida 10-22, Quetzaltenango',
    ];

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
            $admin = User::first() ?? User::factory()->create(['name' => 'Daniel', 'email' => 'daniel@example.com']);
            $vendedora = User::firstOrCreate(
                ['email' => 'mariana.lopez@example.com'],
                ['name' => 'Mariana López', 'password' => Hash::make('Demo.1234')]
            );
            $usuarios = [$admin->id, $vendedora->id];

            // ---- Clientes: [nombre, email, teléfono, tipo, cumpleaños MM-DD, preferencias, notas, % desc., días crédito] ----
            $cumpleProximo = fn (int $dias) => $hoy->copy()->addDays($dias)->format('m-d');
            $clientes = collect([
                ['Ana Lucía Morales', 'ana.morales@example.com', '5512-3401', 'consumidor_final', $cumpleProximo(3), 'Sin lactosa', 'Compra para regalos de oficina. Prefiere pagar por transferencia.', 0, 0],
                ['Carlos Méndez', 'carlos.mendez@example.com', '5523-7782', 'consumidor_final', '03-22', null, null, 0, 0],
                ['Café La Antigua', 'compras@cafelaantigua.example.com', '7832-1100', 'restaurante_hotel', null, 'Chocolate con café y cobertura 1kg', 'Pedido semanal los lunes. Contacto: Sra. Rivas.', 8, 15],
                ['Sofía Hernández', 'sofia.hernandez@example.com', '4455-9023', 'consumidor_final', $cumpleProximo(18), 'Alérgica a frutos secos', 'Evitar barras con almendras y bombones surtidos.', 0, 0],
                ['Hotel Casa Santo Domingo', 'proveeduria@casasd.example.com', '7820-1220', 'restaurante_hotel', null, 'Cajas de regalo para huéspedes VIP', 'Facturar a 30 días. Enviar a la entrada de servicio.', 10, 30],
                ['Luis Pérez', null, '3098-4417', 'consumidor_final', '11-09', null, null, 0, 0],
                ['María Fernanda Castillo', 'mafe.castillo@example.com', '5701-6638', 'consumidor_final', '07-30', 'Prefiere chocolate amargo 70%', null, 0, 0],
                ['Pastelería El Trigal', 'pedidos@eltrigal.example.com', '2334-8890', 'revendedor', null, 'Cobertura para repostería', 'Revende nuestras barras en su mostrador. Precio especial.', 15, 15],
                ['José Ramírez', 'jose.ramirez@example.com', '4120-5571', 'consumidor_final', $cumpleProximo(27), 'Diabético: prefiere sin azúcar añadida', null, 0, 0],
                ['Valeria Estrada', 'valeria.estrada@example.com', '5588-2146', 'consumidor_final', '01-15', null, 'Cliente frecuente de trufas.', 0, 0],
                ['Eventos Bella Vista', 'info@bellavista.example.com', '2440-7712', 'empresa', null, 'Souvenirs para bodas y eventos corporativos', 'Pedidos por encargo con 3 semanas de anticipación. Anticipo del 50%.', 5, 30],
                ['Diego Alvarado', null, '3345-1029', 'consumidor_final', '09-04', null, null, 0, 0],
            ])->map(function ($c, $i) use ($desde) {
                $creado = $desde->copy()->addDays(3 + $i * 38);
                return Cliente::create([
                    'nombre' => $c[0], 'email' => $c[1], 'telefono' => $c[2], 'tipo_cliente' => $c[3],
                    'fecha_nacimiento' => $c[4] ? (1980 + ($i * 3) % 20) . '-' . $c[4] : null,
                    'preferencias' => $c[5], 'notas' => $c[6], 'descuento_habitual' => $c[7], 'dias_credito' => $c[8],
                    // Los clientes se fueron registrando poco a poco desde 2025.
                    'created_at' => $creado, 'updated_at' => $creado,
                ]);
            });

            // ---- Cupones ----
            $anio = $hoy->year;
            foreach ([
                ['BIENVENIDA10', 'Descuento de bienvenida', 'porcentaje', 10, 100, null, null, null, true],
                ['CUMPLE15', 'Regalo de cumpleaños', 'porcentaje', 15, 0, null, null, null, true],
                ['NAVIDAD25', 'Navidad: Q25 de descuento', 'monto', 25, 150, null, "$anio-11-15", "$anio-12-31", true],
                ['VERANO2025', 'Promoción de verano 2025', 'porcentaje', 10, 80, 60, ($anio - 1) . '-03-01', ($anio - 1) . '-04-30', false],
                ['EVENTO5', 'Pedidos para eventos (máx. 5 usos)', 'porcentaje', 5, 500, 5, null, null, true],
            ] as $c) {
                $this->cupones[$c[0]] = Cupon::create([
                    'codigo' => $c[0], 'descripcion' => $c[1], 'tipo' => $c[2], 'valor' => $c[3], 'monto_minimo' => $c[4],
                    'usos_maximos' => $c[5], 'vigente_desde' => $c[6], 'vigente_hasta' => $c[7], 'activo' => $c[8],
                ]);
            }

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
                static $n = 0;
                $n++;
                $vida = ['Barras' => 180, 'Bombones' => 45, 'Bebidas' => 240, 'Cacao' => 365, 'Repostería' => 270, 'Regalos' => 90][$d[1]];
                $p = Producto::create([
                    'nombre' => $d[0], 'categoria' => $d[1], 'precio' => $d[2],
                    'sku' => 'CHOC-' . str_pad((string) $n, 3, '0', STR_PAD_LEFT),
                    'codigo_barras' => '74010001' . str_pad((string) ($n * 7), 5, '0', STR_PAD_LEFT),
                    'costo_adicional' => $d[2] > 100 ? 12.00 : 3.00, // mano de obra por unidad
                    'vida_util_dias' => $vida,
                    'cantidadDisponible' => $d[3], 'stock_minimo' => $d[4],
                ]);
                foreach ($d[5] as $clave => $cantidad) {
                    $p->materiasPrimas()->attach($mps[$clave]->id, ['cantidad_por_unidad' => $cantidad]);
                }
                return $p;
            });

            // ---- Compras de materia prima: una por mes y materia, desde enero del año anterior ----
            $proveedoresDef = [
                ['Cooperativa Cacao Maya', 'Rosa Tzoc', '7765-4410', 'ventas@cacaomaya.example.com', '1234567-8', 'Cobán, Alta Verapaz', 15, 'Pago a 15 días. Pedido mínimo 20 kg de cacao.'],
                ['Distribuidora La Pradera', 'Jorge Ordóñez', '2234-5566', 'pedidos@lapradera.example.com', '2345678-9', 'Zona 12, Ciudad de Guatemala', 30, 'Crédito a 30 días. Entrega los martes y viernes.'],
                ['Importadora Gourmet GT', 'Claudia Ríos', '2360-9087', 'cr@gourmetgt.example.com', '3456789-0', 'Zona 10, Ciudad de Guatemala', 0, 'Pago al contado. Descuento 3% por pedidos mayores a Q2,000.'],
                ['Finca El Quetzal', 'Mario Barrios', '5544-3322', 'finca@elquetzal.example.com', '4567890-1', 'Antigua Guatemala', 8, 'Café y almendras de temporada. Pago a 8 días.'],
            ];
            $provModelos = collect($proveedoresDef)->map(fn ($p) => Proveedor::create([
                'nombre' => $p[0], 'contacto' => $p[1], 'telefono' => $p[2], 'email' => $p[3], 'nit' => $p[4],
                'direccion' => $p[5], 'dias_credito' => $p[6], 'condiciones' => $p[7], 'activo' => true,
            ]));
            $proveedores = array_column($proveedoresDef, 0);
            // Días de vida útil de cada materia prima desde la compra (null = no vence).
            $vidaMp = ['Cacao en grano' => 540, 'Manteca de cacao' => 365, 'Azúcar' => 730, 'Leche en polvo' => 240, 'Crema de leche' => 14,
                'Almendras' => 270, 'Café de Antigua molido' => 150, 'Esencia de vainilla' => 720, 'Cajas de empaque' => null];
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
                        'proveedor_id' => $provModelos[($i + $mes) % 4]->id,
                        'fecha_vencimiento' => ($vidaMp[$mp->nombre] ?? null) ? $fecha->copy()->addDays($vidaMp[$mp->nombre])->toDateString() : null,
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

            // ---- Pedidos por encargo y cotizaciones recientes ----
            $this->crearEncargosYCotizaciones($hoy, $clientes, $productos, $usuarios, $estados);

            // ---- Producción, órdenes de compra, gastos, metas y conteos ----
            $this->crearOperacion($hoy, $desde, $productos, $mps, $provModelos, $usuarios);
        });

        $this->command?->info(sprintf(
            'Demo cargada: %d clientes, %d materias primas, %d productos, %d cupones, %d compras/ajustes, %d ventas/pedidos/cotizaciones, %d pagos.',
            Cliente::count(), MateriaPrima::count(), Producto::count(), Cupon::count(), Compra::count(), Venta::count(), Pago::count()
        ));
    }

    private function crearOperacion(Carbon $hoy, Carbon $desde, $productos, $mps, $proveedores, array $usuarios): void
    {
        // Producciones (lotes): cada producto cada ~3 semanas durante los últimos 6 meses.
        // Los productos casi vencidos se fuerzan para que las alertas tengan algo que mostrar.
        $ultimaProduccion = ['Bombones surtidos x24' => 38, 'Caja de trufas x12' => 20];
        foreach ($productos as $i => $p) {
            $p->load('materiasPrimas');
            $dias = $ultimaProduccion[$p->nombre] ?? mt_rand(3, 25);
            for (; $dias <= 180; $dias += mt_rand(17, 26)) {
                $fecha = $hoy->copy()->subDays($dias);
                $cantidad = $p->precio > 100 ? mt_rand(12, 30) : mt_rand(40, 120);
                $consumo = $p->materiasPrimas->map(fn ($mp) => [
                    'materia_prima_id' => $mp->id, 'cantidad' => round($mp->pivot->cantidad_por_unidad * $cantidad, 3),
                ])->all();
                Produccion::create([
                    'producto_id' => $p->id, 'cantidad' => $cantidad, 'fecha' => $fecha->toDateString(),
                    'lote' => 'L' . $fecha->format('ymd') . '-' . str_pad((string) $p->id, 2, '0', STR_PAD_LEFT),
                    'fecha_vencimiento' => $fecha->copy()->addDays($p->vida_util_dias)->toDateString(),
                    'costo_materia' => round($p->costoReceta() * $cantidad, 2),
                    'consumo' => $consumo, 'usuario_id' => $usuarios[$i % 2],
                ]);
            }
        }

        // Órdenes de compra: [proveedor, días desde hoy de la orden, estado, días de recepción, pago (días desde hoy), [materia => [cantidad, costo]]]
        $ordenes = [
            [0, -75, 'recibida', -68, -60, ['cacao' => [40, 61.5], 'manteca' => [8, 94]]],
            [1, -48, 'recibida', -45, -17, ['azucar' => [60, 7.4], 'leche' => [10, 47.5], 'cajas' => [200, 4.4]]],
            [2, -22, 'recibida', -19, null, ['almendra' => [12, 86], 'vainilla' => [2, 182]]],   // por pagar, vencida (pago de contado)
            [3, -12, 'recibida', -10, null, ['cafe' => [8, 71]]],                                  // por pagar, en plazo
            [1, -3, 'pedida', null, null, ['crema' => [20, 28.5], 'azucar' => [50, 7.5]]],        // en camino
            [0, -9, 'pedida', null, null, ['cacao' => [50, 62]]],                                  // atrasada
            [2, -30, 'cancelada', null, null, ['almendra' => [5, 90]]],
        ];
        foreach ($ordenes as $n => [$prov, $off, $estado, $recep, $pago, $items]) {
            $fecha = $hoy->copy()->addDays($off);
            $total = collect($items)->sum(fn ($v) => $v[0] * $v[1]);
            $orden = OrdenCompra::create([
                'numero' => 'OC-' . str_pad((string) ($n + 1), 4, '0', STR_PAD_LEFT), 'proveedor_id' => $proveedores[$prov]->id,
                'fecha' => $fecha->toDateString(), 'fecha_esperada' => $fecha->copy()->addDays(7)->toDateString(), 'estado' => $estado,
                'fecha_recepcion' => $recep !== null ? $hoy->copy()->addDays($recep)->toDateString() : null,
                'pagada_at' => $pago !== null ? $hoy->copy()->addDays($pago)->toDateString() : null,
                'metodo_pago' => $pago !== null ? 'transferencia' : null, 'total' => round($total, 2),
                'usuario_id' => $usuarios[$n % 2], 'notas' => $estado === 'pedida' ? 'Confirmado por teléfono.' : null,
            ]);
            foreach ($items as $clave => [$cantidad, $costo]) {
                $orden->items()->create(['materia_prima_id' => $mps[$clave]->id, 'cantidad' => $cantidad, 'costo_unitario' => $costo]);
                if ($estado === 'recibida') {
                    Compra::create([
                        'tipoTransaccion' => 'compra', 'monto' => round($cantidad * $costo, 2), 'descripcion' => 'Orden ' . $orden->numero,
                        'fecha' => $orden->fecha_recepcion->toDateString(), 'categoria' => $mps[$clave]->unidadMedida === 'unidad' ? 'Empaque' : 'Materia prima',
                        'usuario_id' => $usuarios[$n % 2], 'materia_prima_id' => $mps[$clave]->id, 'cantidad' => $cantidad,
                        'proveedor_id' => $orden->proveedor_id, 'orden_compra_id' => $orden->id,
                    ]);
                }
            }
        }

        // Gastos de operación mensuales.
        $cursor = $desde->copy()->startOfMonth();
        while ($cursor->lte($hoy)) {
            $mensuales = [
                ['Alquiler', 'Alquiler del local', 1500, 1],
                ['Servicios (luz, agua, internet)', 'Luz, agua e internet', mt_rand(330, 430), 6],
                ['Sueldos', 'Sueldo auxiliar de producción', 2200, 27],
                ['Transporte y combustible', 'Combustible y entregas', mt_rand(180, 300), 15],
            ];
            if (mt_rand(1, 100) <= 50) $mensuales[] = ['Marketing', 'Publicidad en redes sociales', mt_rand(150, 400), 10];
            if (mt_rand(1, 100) <= 25) $mensuales[] = ['Mantenimiento', 'Mantenimiento de equipo (temperadora)', mt_rand(200, 500), 20];
            foreach ($mensuales as [$categoria, $descripcion, $monto, $dia]) {
                $fecha = $cursor->copy()->day(min($dia, $cursor->daysInMonth));
                if ($fecha->gt($hoy)) continue;
                Gasto::create(['fecha' => $fecha->toDateString(), 'categoria' => $categoria, 'descripcion' => $descripcion,
                    'monto' => $monto, 'usuario_id' => $usuarios[0]]);
            }
            $cursor->addMonth();
        }

        // Metas mensuales del año anterior y del actual (más alta en diciembre).
        foreach ([$hoy->year - 1 => 9000, $hoy->year => 11000] as $anio => $base) {
            foreach (range(1, 12) as $mes) {
                Meta::create(['anio' => $anio, 'mes' => $mes, 'monto' => $mes === 12 ? $base * 1.5 : $base]);
            }
        }

        // Conteos: uno de materias primas ya aplicado y uno de productos en borrador.
        $aplicado = Conteo::create(['tipo' => 'materia_prima', 'fecha' => $hoy->copy()->subDays(30)->toDateString(), 'estado' => 'aplicado',
            'aplicado_at' => $hoy->copy()->subDays(30), 'usuario_id' => $usuarios[0], 'notas' => 'Conteo mensual de bodega.']);
        foreach ($mps->values() as $i => $mp) {
            $dif = [0, 0, -0.5, 0, -0.3, 0, 0.2, 0, -4][$i];
            $aplicado->items()->create(['item_id' => $mp->id, 'item_nombre' => $mp->nombre, 'unidad' => $mp->unidadMedida,
                'cantidad_sistema' => $mp->cantidadDisponible, 'cantidad_contada' => $mp->cantidadDisponible + $dif, 'valor_unitario' => $mp->costoUnitario]);
        }
        $borrador = Conteo::create(['tipo' => 'producto', 'fecha' => $hoy->toDateString(), 'estado' => 'borrador', 'usuario_id' => $usuarios[1],
            'notas' => 'Conteo de vitrina y bodega de producto terminado.']);
        foreach ($productos as $i => $p) {
            $borrador->items()->create(['item_id' => $p->id, 'item_nombre' => $p->nombre, 'unidad' => 'unidad', 'cantidad_sistema' => $p->cantidadDisponible,
                'cantidad_contada' => $i < 6 ? $p->cantidadDisponible - ($i === 2 ? 2 : 0) : null,
                'valor_unitario' => round($p->costoReceta() + $p->costo_adicional, 2)]);
        }
    }

    /** Precio de lista a la fecha: el año anterior los precios eran ~5% más bajos. */
    private function precioA(Producto $p, Carbon $fecha, Carbon $hoy): float
    {
        return $fecha->year < $hoy->year ? round($p->precio * 0.95, 2) : (float) $p->precio;
    }

    /** Arma las líneas de una venta: [id => cantidad, precio_unitario, descuento_porcentaje]. */
    private function lineas($productos, Carbon $fecha, Carbon $hoy, int $maxProductos = 3, int $multiplicador = 1): array
    {
        $lineas = [];
        // La tableta de cacao puro dejó de venderse hace meses (producto sin rotación).
        $vendibles = $productos->filter(fn ($p) => $p->nombre !== 'Tableta de cacao puro 200g' || $fecha->diffInDays($hoy) >= 90);
        foreach ($vendibles->shuffle()->take(mt_rand(1, $maxProductos)) as $p) {
            $p->loadMissing('materiasPrimas');
            $factor = $fecha->year < $hoy->year ? 0.95 : 1.0;
            $lineas[$p->id] = [
                'cantidad' => mt_rand(1, $p->precio > 100 ? 2 : 6) * $multiplicador,
                'precio_unitario' => $this->precioA($p, $fecha, $hoy),
                'descuento_porcentaje' => mt_rand(1, 100) <= 8 ? 10.0 : 0.0, // alguna línea con 10% de descuento
                'costo_materia' => round($p->costoReceta() * $factor, 4),
                'costo_adicional' => round((float) $p->costo_adicional * $factor, 2),
            ];
        }
        return $lineas;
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

        // Dos clientes dejaron de comprar hace tiempo (para el reporte de clientes por recuperar).
        $inactivos = ['Luis Pérez' => 70, 'Diego Alvarado' => 100];
        $cliente = $clientes->filter(fn ($c) => $c->created_at->lte($fecha) && $dias >= ($inactivos[$c->nombre] ?? 0))->whenEmpty(fn () => $clientes->take(1))->random();
        $lineas = $this->lineas($productos, $fecha, $hoy);

        // Descuento habitual del cliente y, a veces, un cupón vigente a esa fecha.
        $descuentoTipo = 'porcentaje';
        $descuentoValor = (float) $cliente->descuento_habitual;
        $cupon = null;
        if (mt_rand(1, 100) <= 14) {
            $cupon = $this->cuponPara($fecha, $cliente);
        }

        $entregaRand = mt_rand(1, 100);
        $tipoEntrega = $entregaRand <= 70 ? 'tienda' : ($entregaRand <= 90 ? 'domicilio' : 'recoger');
        $envio = $tipoEntrega === 'domicilio' ? (float) mt_rand(15, 35) : 0.0;

        $calculo = CalculoVenta::calcular($lineas, $descuentoTipo, $descuentoValor, $cupon, $envio);
        // Un cupón con compra mínima que no se cumple no se aplica.
        if ($cupon && $calculo['descuento_cupon'] > 0 && ($calculo['subtotal'] - $calculo['descuento_monto']) < $cupon->monto_minimo) {
            $cupon = null;
            $calculo = CalculoVenta::calcular($lineas, $descuentoTipo, $descuentoValor, null, $envio);
        }

        $credito = $cliente->dias_credito > 0 && mt_rand(1, 100) <= 85;
        $hora = $fecha->copy()->setTime(mt_rand(9, 18), mt_rand(0, 59));

        $venta = Venta::create([
            'tipo' => 'venta',
            'fecha' => $fecha->toDateString(),
            'hora' => $hora->format('H:i'),
            'total' => $calculo['total'],
            'subtotal' => $calculo['subtotal'],
            'descuento_tipo' => $descuentoTipo,
            'descuento_valor' => $descuentoValor,
            'descuento_monto' => $calculo['descuento_monto'],
            'cupon_id' => $cupon?->id,
            'descuento_cupon' => $calculo['descuento_cupon'],
            'tipo_entrega' => $tipoEntrega,
            'costo_envio' => $envio,
            'direccion_entrega' => $tipoEntrega === 'domicilio' ? $this->direcciones[array_rand($this->direcciones)] : null,
            'fecha_entrega' => $tipoEntrega === 'domicilio' ? $fecha->copy()->addDays(mt_rand(0, 2))->toDateString() : null,
            'forma_pago' => $credito ? 'credito' : 'contado',
            'fecha_vencimiento' => $credito ? $fecha->copy()->addDays($cliente->dias_credito)->toDateString() : null,
            'cliente_id' => $cliente->id,
            'usuario_id' => $usuarios[mt_rand(0, 1)],
            'created_at' => $hora, 'updated_at' => $hora,
        ]);

        foreach ($lineas as $id => $l) {
            $venta->productos()->attach($id, $l + ['created_at' => $hora, 'updated_at' => $hora]);
        }

        // El cambio a "Completada" ocurre unas horas después de registrar la venta.
        $horasHasta = $estado === 'Completada' ? mt_rand(2, 30) : 0;
        $venta->estados()->attach($estados[$estado], [
            'created_at' => $hora->copy()->addHours($horasHasta),
            'updated_at' => $hora->copy()->addHours($horasHasta),
        ]);

        $this->registrarPagos($venta, $estado, $dias, $credito, $usuarios, $hora);
    }

    /** Cupón que estaba vigente (y activo o ya vencido pero usado en su época) en esa fecha. */
    private function cuponPara(Carbon $fecha, Cliente $cliente): ?Cupon
    {
        $candidatos = collect($this->cupones)->filter(function (Cupon $c) use ($fecha, $cliente) {
            if ($c->codigo === 'EVENTO5') return false;
            if ($c->codigo === 'CUMPLE15' && ! $cliente->fecha_nacimiento) return false;
            $dentro = (! $c->vigente_desde || $fecha->toDateString() >= $c->vigente_desde->toDateString())
                && (! $c->vigente_hasta || $fecha->toDateString() <= $c->vigente_hasta->toDateString());
            return $dentro && $fecha->year >= (int) $c->created_at->year - 1;
        });

        return $candidatos->isEmpty() ? null : $candidatos->random();
    }

    /** Pagos coherentes con la antigüedad: contado casi siempre pagado; crédito con abonos y algunos vencidos. */
    private function registrarPagos(Venta $venta, string $estado, int $dias, bool $credito, array $usuarios, Carbon $hora): void
    {
        $this->crearPagosBase($venta, $estado, $dias, $credito, $usuarios, $hora);

        // Una venta reembolsada devuelve el dinero: pago negativo marcado como reembolso.
        $neto = round((float) $venta->pagos()->sum('monto'), 2);
        if ($estado === 'Reembolsada' && $neto > 0) {
            Pago::create([
                'venta_id' => $venta->id, 'monto' => -$neto, 'fecha' => $venta->fecha->copy()->addDays(mt_rand(1, 3))->toDateString(),
                'metodo' => 'efectivo', 'referencia' => 'Reembolso al cliente', 'es_reembolso' => true, 'usuario_id' => $usuarios[0],
            ]);
        }
    }

    private function crearPagosBase(Venta $venta, string $estado, int $dias, bool $credito, array $usuarios, Carbon $hora): void
    {
        if ($estado === 'Cancelada' || $venta->total <= 0) return;

        $metodos = ['efectivo', 'efectivo', 'tarjeta', 'transferencia', 'cheque'];
        $crear = fn (float $monto, Carbon $fecha) => Pago::create([
            'venta_id' => $venta->id, 'monto' => round($monto, 2), 'fecha' => $fecha->toDateString(),
            'metodo' => $metodos[array_rand($metodos)],
            'referencia' => mt_rand(1, 100) <= 30 ? 'REF-' . mt_rand(10000, 99999) : null,
            'usuario_id' => $usuarios[mt_rand(0, 1)], 'created_at' => $hora, 'updated_at' => $hora,
        ]);

        if (! $credito) {
            // Las ventas pendientes de los últimos días a veces aún no se cobran.
            if ($estado === 'Pendiente' && mt_rand(1, 100) <= 50) return;
            $crear($venta->total, $venta->fecha->copy());
            return;
        }

        $plazo = $venta->fecha->diffInDays($venta->fecha_vencimiento);
        if ($dias > $plazo + 10) {
            // Crédito ya vencido: la mayoría se pagó en uno o dos abonos, unos pocos quedaron debiendo.
            $r = mt_rand(1, 100);
            if ($r <= 80) {
                $crear($venta->total, $venta->fecha->copy()->addDays(mt_rand(5, $plazo)));
            } elseif ($r <= 92) {
                $primero = round($venta->total * 0.5, 2);
                $crear($primero, $venta->fecha->copy()->addDays(mt_rand(3, 12)));
                $crear($venta->total - $primero, $venta->fecha->copy()->addDays($plazo + mt_rand(0, 8)));
            } else {
                $crear($venta->total * 0.4, $venta->fecha->copy()->addDays(mt_rand(3, 12)));
            }
        } elseif (mt_rand(1, 100) <= 35) {
            $crear($venta->total * (mt_rand(30, 60) / 100), $venta->fecha->copy()->addDays(mt_rand(0, min($dias, 5))));
        }
    }

    private function crearEncargosYCotizaciones(Carbon $hoy, $clientes, $productos, array $usuarios, $estados): void
    {
        $corporativos = $clientes->filter(fn ($c) => in_array($c->tipo_cliente, ['empresa', 'restaurante_hotel', 'revendedor']))->values();

        // Pedidos por encargo: entrega en las próximas semanas, con anticipo del 50%.
        foreach ([[-6, 9, 'Pendiente'], [-3, 14, 'Procesando'], [-10, 4, 'Procesando'], [-1, 21, 'Pendiente']] as $i => [$offset, $entregaEn, $estado]) {
            $fecha = $hoy->copy()->addDays($offset);
            $cliente = $corporativos[$i % $corporativos->count()];
            $lineas = $this->lineas($productos, $fecha, $hoy, 3, 4);
            $cupon = $i === 0 ? $this->cupones['EVENTO5'] : null;
            $calculo = CalculoVenta::calcular($lineas, 'porcentaje', (float) $cliente->descuento_habitual, $cupon, 0);
            if ($cupon && ($calculo['subtotal'] - $calculo['descuento_monto']) < $cupon->monto_minimo) {
                $cupon = null;
                $calculo = CalculoVenta::calcular($lineas, 'porcentaje', (float) $cliente->descuento_habitual, null, 0);
            }

            $venta = Venta::create([
                'tipo' => 'encargo', 'fecha' => $fecha->toDateString(),
                'total' => $calculo['total'], 'subtotal' => $calculo['subtotal'],
                'descuento_tipo' => 'porcentaje', 'descuento_valor' => $cliente->descuento_habitual,
                'descuento_monto' => $calculo['descuento_monto'],
                'cupon_id' => $cupon?->id, 'descuento_cupon' => $calculo['descuento_cupon'],
                'tipo_entrega' => 'domicilio', 'costo_envio' => 35,
                'direccion_entrega' => $this->direcciones[array_rand($this->direcciones)],
                'fecha_entrega' => $hoy->copy()->addDays($entregaEn)->toDateString(),
                'forma_pago' => 'credito', 'fecha_vencimiento' => $hoy->copy()->addDays($entregaEn + 15)->toDateString(),
                'notas' => 'Pedido para evento. Empaque personalizado con tarjeta de agradecimiento.',
                'cliente_id' => $cliente->id, 'usuario_id' => $usuarios[$i % 2],
            ]);
            $venta->update(['total' => $calculo['total'] + 35]);
            foreach ($lineas as $id => $l) {
                $venta->productos()->attach($id, $l);
            }
            $venta->estados()->attach($estados[$estado]);
            Pago::create([
                'venta_id' => $venta->id, 'monto' => round($venta->total * 0.5, 2), 'fecha' => $fecha->toDateString(),
                'metodo' => 'transferencia', 'referencia' => 'ANTICIPO-' . mt_rand(1000, 9999), 'usuario_id' => $usuarios[$i % 2],
            ]);
        }

        // Cotizaciones: unas vigentes, otras ya vencidas sin convertir.
        foreach ([[-4, 11], [-9, 6], [-20, -5], [-35, -20], [-2, 13]] as $i => [$offset, $validaEn]) {
            $fecha = $hoy->copy()->addDays($offset);
            $cliente = $clientes[($i * 3 + 2) % $clientes->count()];
            $lineas = $this->lineas($productos, $fecha, $hoy, 3, 2);
            $calculo = CalculoVenta::calcular($lineas, 'porcentaje', (float) $cliente->descuento_habitual, null, 0);

            $venta = Venta::create([
                'tipo' => 'cotizacion', 'fecha' => $fecha->toDateString(),
                'total' => $calculo['total'], 'subtotal' => $calculo['subtotal'],
                'descuento_tipo' => 'porcentaje', 'descuento_valor' => $cliente->descuento_habitual,
                'descuento_monto' => $calculo['descuento_monto'],
                'tipo_entrega' => 'tienda', 'forma_pago' => 'contado',
                'valida_hasta' => $hoy->copy()->addDays($validaEn)->toDateString(),
                'notas' => 'Cotización enviada por correo. Pendiente de confirmación del cliente.',
                'cliente_id' => $cliente->id, 'usuario_id' => $usuarios[$i % 2],
            ]);
            foreach ($lineas as $id => $l) {
                $venta->productos()->attach($id, $l);
            }
        }
    }
}
