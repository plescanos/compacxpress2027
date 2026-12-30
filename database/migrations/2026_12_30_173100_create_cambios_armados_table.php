<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Historial de los armados y de las excepciones por SKU, para auditar qué regla valía en cada fecha.
        Schema::create('cambios_armados', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            // Copia de ese momento: el nombre y el cargo de la persona pueden cambiar después.
            $table->string('nombre');
            $table->text('cargo')->nullable();
            $table->string('tipo', 20)->index()->comment('armado o sku');
            $table->string('referencia', 45)->index()->comment('Terminación del armado o código del SKU');
            $table->string('accion', 20);
            $table->json('cambios')->comment('Lista de dato, antes y despues');
            $table->timestamp('created_at')->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cambios_armados');
    }
};
