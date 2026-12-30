<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Quién descargó o actualizó la base de clientes.
        Schema::create('registros_clientes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            // Copia de ese momento: el nombre y el cargo de la persona pueden cambiar después.
            $table->string('nombre');
            $table->text('cargo');
            $table->string('accion', 50)->index();
            $table->string('archivo');
            $table->unsignedInteger('clientes')->comment('Cuántos clientes se descargaron o se actualizaron');
            $table->timestamp('created_at')->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('registros_clientes');
    }
};
