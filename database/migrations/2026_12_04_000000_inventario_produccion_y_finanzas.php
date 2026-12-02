<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('proveedores', function (Blueprint $table) {
            $table->id();
            $table->string('nombre')->index();
            $table->string('contacto')->nullable();
            $table->string('telefono', 30)->nullable();
            $table->string('email')->nullable();
            $table->string('nit', 30)->nullable();
            $table->string('direccion')->nullable();
            $table->unsignedSmallInteger('dias_credito')->default(0);
            $table->text('condiciones')->nullable();
            $table->text('notas')->nullable();
            $table->boolean('activo')->default(true);
            $table->timestamps();
        });

        Schema::create('ordenes_compra', function (Blueprint $table) {
            $table->id();
            $table->string('numero', 20)->unique();
            $table->foreignId('proveedor_id')->constrained('proveedores')->restrictOnDelete();
            $table->date('fecha');
            $table->date('fecha_esperada')->nullable();
            $table->string('estado', 12)->default('pedida'); // pedida | recibida | cancelada
            $table->date('fecha_recepcion')->nullable();
            $table->date('pagada_at')->nullable();
            $table->string('metodo_pago', 20)->nullable();
            $table->decimal('total', 12, 2)->default(0);
            $table->text('notas')->nullable();
            $table->foreignId('usuario_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index('fecha');
        });

        Schema::create('orden_compra_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('orden_compra_id')->constrained('ordenes_compra')->cascadeOnDelete();
            $table->foreignId('materia_prima_id')->constrained('materia_primas')->restrictOnDelete();
            $table->decimal('cantidad', 10, 2);
            $table->decimal('costo_unitario', 10, 2);
            $table->date('fecha_vencimiento')->nullable();
            $table->timestamps();
        });

        Schema::table('compras', function (Blueprint $table) {
            $table->foreignId('proveedor_id')->nullable()->after('materia_prima_id')->constrained('proveedores')->nullOnDelete();
            $table->foreignId('orden_compra_id')->nullable()->after('proveedor_id')->constrained('ordenes_compra')->nullOnDelete();
            $table->date('fecha_vencimiento')->nullable()->after('orden_compra_id');
        });

        Schema::table('productos', function (Blueprint $table) {
            $table->string('sku', 40)->nullable()->unique()->after('nombre');
            $table->string('codigo_barras', 40)->nullable()->after('sku');
            $table->string('imagen')->nullable()->after('codigo_barras');
            $table->decimal('costo_adicional', 10, 2)->default(0)->after('precio'); // mano de obra y gastos por unidad
            $table->unsignedSmallInteger('vida_util_dias')->nullable()->after('costo_adicional');
        });

        Schema::create('producciones', function (Blueprint $table) {
            $table->id();
            $table->foreignId('producto_id')->constrained('productos')->cascadeOnDelete();
            $table->unsignedInteger('cantidad');
            $table->date('fecha');
            $table->string('lote', 40);
            $table->date('fecha_vencimiento')->nullable();
            $table->decimal('costo_materia', 12, 2)->default(0);
            $table->json('consumo')->nullable(); // [{materia_prima_id, cantidad}] para poder revertir
            $table->text('notas')->nullable();
            $table->foreignId('usuario_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index('fecha');
        });

        Schema::create('gastos', function (Blueprint $table) {
            $table->id();
            $table->date('fecha');
            $table->string('categoria', 60);
            $table->string('descripcion');
            $table->decimal('monto', 12, 2);
            $table->foreignId('proveedor_id')->nullable()->constrained('proveedores')->nullOnDelete();
            $table->foreignId('usuario_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index('fecha');
        });

        Schema::create('metas', function (Blueprint $table) {
            $table->id();
            $table->unsignedSmallInteger('anio');
            $table->unsignedTinyInteger('mes');
            $table->decimal('monto', 12, 2);
            $table->timestamps();
            $table->unique(['anio', 'mes']);
        });

        Schema::create('conteos', function (Blueprint $table) {
            $table->id();
            $table->string('tipo', 14); // producto | materia_prima
            $table->date('fecha');
            $table->string('estado', 10)->default('borrador'); // borrador | aplicado
            $table->text('notas')->nullable();
            $table->foreignId('usuario_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('aplicado_at')->nullable();
            $table->timestamps();
        });

        Schema::create('conteo_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('conteo_id')->constrained('conteos')->cascadeOnDelete();
            $table->unsignedBigInteger('item_id');
            $table->string('item_nombre');
            $table->string('unidad', 20)->nullable();
            $table->decimal('cantidad_sistema', 10, 2);
            $table->decimal('cantidad_contada', 10, 2)->nullable();
            $table->decimal('valor_unitario', 10, 2)->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('conteo_items');
        Schema::dropIfExists('conteos');
        Schema::dropIfExists('metas');
        Schema::dropIfExists('gastos');
        Schema::dropIfExists('producciones');

        Schema::table('productos', function (Blueprint $table) {
            $table->dropUnique(['sku']);
            $table->dropColumn(['sku', 'codigo_barras', 'imagen', 'costo_adicional', 'vida_util_dias']);
        });

        Schema::table('compras', function (Blueprint $table) {
            $table->dropForeign(['proveedor_id']);
            $table->dropForeign(['orden_compra_id']);
            $table->dropColumn(['proveedor_id', 'orden_compra_id', 'fecha_vencimiento']);
        });

        Schema::dropIfExists('orden_compra_items');
        Schema::dropIfExists('ordenes_compra');
        Schema::dropIfExists('proveedores');
    }
};
