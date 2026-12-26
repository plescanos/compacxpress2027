<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('skus', function (Blueprint $table) {
            $table->id();
            $table->string('codigo', 45)->unique();
            $table->string('nombre')->index();
            $table->text('descripcion')->nullable();
            $table->string('tipo', 20)->default('simple');
            $table->string('estado', 20)->default('activo')->index();
            $table->string('categoria', 100)->nullable()->index();
            $table->string('presentacion', 100)->nullable();
            $table->string('marca', 100)->nullable();
            $table->string('grupo', 100)->nullable();
            $table->decimal('precio_base', 12, 3)->nullable()->comment('Sin IVA. Nulo en un kit que suma sus componentes');
            $table->string('precio_por', 20)->default('unidad')->comment('unidad, kilo o litro');
            $table->decimal('contenido', 10, 3)->nullable()->comment('Kilos o litros del envase, si el precio es por kilo o litro');
            $table->string('precio_kit', 20)->nullable()->comment('suma o propio; solo en kits');
            $table->string('iva', 20)->default('general')->comment('general o cero; el porcentaje está en config/skus.php');
            $table->decimal('pvp_base', 12, 3)->nullable()->comment('productos.pvp_sku_base del extranet antiguo');
            $table->decimal('peso_kg', 10, 3)->nullable()->comment('Nulo en un kit: se suma el de sus componentes');
            $table->string('foto')->nullable();
            // Enlace con Perseo (facturación). Lo llenará la sincronización.
            $table->string('perseo_id', 45)->nullable()->unique();
            $table->timestamp('perseo_sincronizado_at')->nullable();
            $table->unsignedBigInteger('legacy_id')->nullable()->unique();
            $table->timestamps();
        });

        Schema::create('sku_componentes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('kit_id')->constrained('skus')->cascadeOnDelete();
            $table->foreignId('componente_id')->constrained('skus')->restrictOnDelete();
            $table->unsignedInteger('cantidad')->default(1);
            $table->timestamps();
            $table->unique(['kit_id', 'componente_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sku_componentes');
        Schema::dropIfExists('skus');
    }
};
