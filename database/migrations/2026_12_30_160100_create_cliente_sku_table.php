<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Excepciones de cada cliente a su lista de productos. Sin filas, el cliente sigue su lista tal cual. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cliente_sku', function (Blueprint $table) {
            $table->foreignId('cliente_id')->constrained('clientes')->cascadeOnDelete();
            $table->foreignId('sku_id')->constrained('skus')->cascadeOnDelete();
            $table->string('excepcion', 20)->nullable()->comment('agregado o quitado. Nulo: está en su lista y solo cambia el factor');
            $table->decimal('factor_flete', 6, 3)->nullable()->comment('Reemplaza al de la lista y al del SKU. Nulo: usa el de ellos');
            $table->timestamps();
            $table->primary(['cliente_id', 'sku_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cliente_sku');
    }
};
