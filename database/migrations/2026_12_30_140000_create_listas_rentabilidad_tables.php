<?php

use App\Enums\ClientType;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('listas_rentabilidad', function (Blueprint $table) {
            $table->id();
            $table->string('nombre', 100)->unique();
            $table->string('tipo_cliente', 50)->nullable()->unique()->comment('Lista general de ese tipo de cliente. Nulo: solo para los clientes a los que se les asigne');
            $table->decimal('porcentaje', 5, 2)->nullable()->comment('Se descuenta del PVP sin IVA. Nulo: por definir');
            $table->string('estado', 20)->default('activa')->index();
            $table->timestamps();
        });

        Schema::create('lista_rentabilidad_sku', function (Blueprint $table) {
            $table->foreignId('lista_rentabilidad_id')->constrained('listas_rentabilidad')->cascadeOnDelete();
            $table->foreignId('sku_id')->constrained('skus')->cascadeOnDelete();
            $table->decimal('porcentaje', 5, 2)->comment('Reemplaza al general de la lista en este SKU');
            $table->timestamps();
            $table->primary(['lista_rentabilidad_id', 'sku_id']);
        });

        Schema::table('clientes', function (Blueprint $table) {
            $table->foreignId('lista_rentabilidad_id')->nullable()->comment('Nulo: la general de su tipo de cliente')
                ->constrained('listas_rentabilidad')->nullOnDelete();
        });

        // Una lista por tipo de cliente, con el porcentaje por definir.
        $ahora = now();
        DB::table('listas_rentabilidad')->insert(array_map(fn (ClientType $tipo): array => [
            'nombre' => $tipo->getLabel(), 'tipo_cliente' => $tipo->value, 'estado' => 'activa', 'created_at' => $ahora, 'updated_at' => $ahora,
        ], ClientType::cases()));
    }

    public function down(): void
    {
        Schema::table('clientes', fn (Blueprint $table) => $table->dropConstrainedForeignId('lista_rentabilidad_id'));
        Schema::dropIfExists('lista_rentabilidad_sku');
        Schema::dropIfExists('listas_rentabilidad');
    }
};
