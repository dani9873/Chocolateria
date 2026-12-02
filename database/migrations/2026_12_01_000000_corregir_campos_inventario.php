<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Las compras necesitan guardar la cantidad comprada para poder revertir
        // el inventario al editarlas o eliminarlas.
        Schema::table('compras', function (Blueprint $table) {
            $table->decimal('cantidad', 10, 2)->default(0)->after('materia_prima_id');
        });

        // La pantalla de materias primas filtra por "stock bajo", pero la tabla no tenía stock mínimo.
        Schema::table('materia_primas', function (Blueprint $table) {
            $table->decimal('stock_minimo', 10, 2)->default(0)->after('cantidadDisponible');
        });

        // Las recetas usan cantidades fraccionarias (ej. 0.25 kg de cacao); como entero se perdían.
        Schema::table('producto_materia_prima', function (Blueprint $table) {
            $table->decimal('cantidad_por_unidad', 10, 3)->change();
        });

        // El seeder original guardaba "  Reembolsada" con espacios al inicio.
        DB::table('estados_ventas')->update(['nombre' => DB::raw('TRIM(nombre)')]);
    }

    public function down(): void
    {
        Schema::table('producto_materia_prima', function (Blueprint $table) {
            $table->integer('cantidad_por_unidad')->change();
        });

        Schema::table('materia_primas', function (Blueprint $table) {
            $table->dropColumn('stock_minimo');
        });

        Schema::table('compras', function (Blueprint $table) {
            $table->dropColumn('cantidad');
        });
    }
};
