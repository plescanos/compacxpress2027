<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('listas_precios', function (Blueprint $table) {
            $table->id();
            $table->string('nombre', 100)->unique();
            $table->string('ciudad', 100)->nullable()->index();
            $table->decimal('flete_por_kilo', 8, 3)->nullable()->comment('Se multiplica por el volumen del SKU. Nulo: por definir');
            $table->string('estado', 20)->default('activa')->index();
            $table->timestamps();
        });

        Schema::create('lista_precio_sku', function (Blueprint $table) {
            $table->foreignId('lista_precio_id')->constrained('listas_precios')->cascadeOnDelete();
            $table->foreignId('sku_id')->constrained('skus')->cascadeOnDelete();
            $table->timestamps();
            $table->primary(['lista_precio_id', 'sku_id']);
        });

        // Primera lista: Quito, con todos los SKU activos y el flete por definir.
        $ahora = now();
        $quito = DB::table('listas_precios')->insertGetId([
            'nombre' => 'Quito', 'ciudad' => 'quito', 'estado' => 'activa', 'created_at' => $ahora, 'updated_at' => $ahora,
        ]);

        DB::table('skus')->where('estado', 'activo')->pluck('id')->chunk(200)->each(
            fn ($ids) => DB::table('lista_precio_sku')->insert($ids->map(fn (int $id): array => [
                'lista_precio_id' => $quito, 'sku_id' => $id, 'created_at' => $ahora, 'updated_at' => $ahora,
            ])->values()->all()),
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('lista_precio_sku');
        Schema::dropIfExists('listas_precios');
    }
};
