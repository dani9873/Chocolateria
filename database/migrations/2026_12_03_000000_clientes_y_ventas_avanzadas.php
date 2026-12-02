<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('clientes', function (Blueprint $table) {
            $table->string('tipo_cliente', 30)->default('consumidor_final')->after('telefono');
            $table->date('fecha_nacimiento')->nullable()->after('tipo_cliente');
            $table->text('preferencias')->nullable()->after('fecha_nacimiento');
            $table->text('notas')->nullable()->after('preferencias');
            $table->decimal('descuento_habitual', 5, 2)->default(0)->after('notas');
            $table->unsignedSmallInteger('dias_credito')->default(0)->after('descuento_habitual');
        });

        Schema::create('cupones', function (Blueprint $table) {
            $table->id();
            $table->string('codigo', 40)->unique();
            $table->string('descripcion')->nullable();
            $table->string('tipo', 12)->default('porcentaje'); // porcentaje | monto
            $table->decimal('valor', 10, 2);
            $table->decimal('monto_minimo', 10, 2)->default(0);
            $table->unsignedInteger('usos_maximos')->nullable();
            $table->date('vigente_desde')->nullable();
            $table->date('vigente_hasta')->nullable();
            $table->boolean('activo')->default(true);
            $table->timestamps();
        });

        Schema::table('ventas', function (Blueprint $table) {
            $table->string('tipo', 12)->default('venta')->after('id')->index(); // venta | encargo | cotizacion
            $table->decimal('subtotal', 10, 2)->default(0)->after('total');
            $table->string('descuento_tipo', 12)->default('porcentaje')->after('subtotal');
            $table->decimal('descuento_valor', 10, 2)->default(0)->after('descuento_tipo');
            $table->decimal('descuento_monto', 10, 2)->default(0)->after('descuento_valor');
            $table->foreignId('cupon_id')->nullable()->after('descuento_monto')->constrained('cupones')->nullOnDelete();
            $table->decimal('descuento_cupon', 10, 2)->default(0)->after('cupon_id');
            $table->string('tipo_entrega', 12)->default('tienda')->after('descuento_cupon'); // tienda | domicilio | recoger
            $table->decimal('costo_envio', 10, 2)->default(0)->after('tipo_entrega');
            $table->text('direccion_entrega')->nullable()->after('costo_envio');
            $table->date('fecha_entrega')->nullable()->after('direccion_entrega');
            $table->string('forma_pago', 10)->default('contado')->after('fecha_entrega'); // contado | credito
            $table->date('fecha_vencimiento')->nullable()->after('forma_pago');
            $table->date('valida_hasta')->nullable()->after('fecha_vencimiento');
            $table->text('notas')->nullable()->after('valida_hasta');
        });

        Schema::table('venta_producto', function (Blueprint $table) {
            $table->decimal('precio_unitario', 10, 2)->nullable()->after('cantidad');
            $table->decimal('descuento_porcentaje', 5, 2)->default(0)->after('precio_unitario');
        });

        Schema::create('pagos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('venta_id')->constrained('ventas')->cascadeOnDelete();
            $table->decimal('monto', 10, 2);
            $table->date('fecha');
            $table->string('metodo', 20)->default('efectivo'); // efectivo | tarjeta | transferencia | cheque
            $table->string('referencia')->nullable();
            $table->foreignId('usuario_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index('fecha');
        });

        // Datos existentes: el precio de cada línea se congela con el precio actual del producto,
        // el subtotal es el total anterior y las ventas se consideran cobradas al contado.
        DB::table('venta_producto')
            ->join('productos', 'productos.id', '=', 'venta_producto.idProducto')
            ->update(['venta_producto.precio_unitario' => DB::raw('productos.precio')]);

        DB::table('ventas')->update(['subtotal' => DB::raw('total')]);

        DB::statement(
            "INSERT INTO pagos (venta_id, monto, fecha, metodo, usuario_id, created_at, updated_at)
             SELECT id, total, fecha, 'efectivo', usuario_id, NOW(), NOW() FROM ventas WHERE total > 0"
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('pagos');

        Schema::table('venta_producto', function (Blueprint $table) {
            $table->dropColumn(['precio_unitario', 'descuento_porcentaje']);
        });

        Schema::table('ventas', function (Blueprint $table) {
            $table->dropForeign(['cupon_id']);
            $table->dropColumn([
                'tipo', 'subtotal', 'descuento_tipo', 'descuento_valor', 'descuento_monto', 'cupon_id',
                'descuento_cupon', 'tipo_entrega', 'costo_envio', 'direccion_entrega', 'fecha_entrega',
                'forma_pago', 'fecha_vencimiento', 'valida_hasta', 'notas',
            ]);
        });

        Schema::dropIfExists('cupones');

        Schema::table('clientes', function (Blueprint $table) {
            $table->dropColumn(['tipo_cliente', 'fecha_nacimiento', 'preferencias', 'notas', 'descuento_habitual', 'dias_credito']);
        });
    }
};
