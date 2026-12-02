<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Los reembolsos se registran como un pago negativo marcado, para poder deshacerlos si la venta se reactiva.
        Schema::table('pagos', function (Blueprint $table) {
            $table->boolean('es_reembolso')->default(false)->after('referencia');
        });

        // Costo de cada línea al momento de la venta: el margen de meses pasados ya no cambia si sube el cacao.
        Schema::table('venta_producto', function (Blueprint $table) {
            $table->decimal('costo_materia', 12, 4)->nullable()->after('descuento_porcentaje');
            $table->decimal('costo_adicional', 10, 2)->nullable()->after('costo_materia');
        });

        // Hora real de la venta (una venta anotada tarde ya no cuenta en la hora en que se anotó).
        Schema::table('ventas', function (Blueprint $table) {
            $table->time('hora')->nullable()->after('fecha');
        });

        // Datos existentes: el mejor dato disponible es el costo actual de la receta; la hora, la del registro.
        DB::statement(
            'UPDATE venta_producto vp SET
                vp.costo_materia = COALESCE((SELECT SUM(pm.cantidad_por_unidad * mp.costoUnitario)
                    FROM producto_materia_prima pm JOIN materia_primas mp ON mp.id = pm.idmateriaPrima
                    WHERE pm.idProducto = vp.idProducto), 0),
                vp.costo_adicional = COALESCE((SELECT p.costo_adicional FROM productos p WHERE p.id = vp.idProducto), 0)'
        );
        DB::statement('UPDATE ventas SET hora = TIME(created_at) WHERE created_at IS NOT NULL');
    }

    public function down(): void
    {
        Schema::table('ventas', fn (Blueprint $t) => $t->dropColumn('hora'));
        Schema::table('venta_producto', fn (Blueprint $t) => $t->dropColumn(['costo_materia', 'costo_adicional']));
        Schema::table('pagos', fn (Blueprint $t) => $t->dropColumn('es_reembolso'));
    }
};
