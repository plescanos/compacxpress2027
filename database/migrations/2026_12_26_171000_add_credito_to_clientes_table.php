<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Crédito del cliente: datos opcionales que no existían en el extranet antiguo. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('clientes', function (Blueprint $table) {
            $table->decimal('limite_credito', 12, 2)->nullable();
            $table->unsignedSmallInteger('plazo_pago_dias')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('clientes', function (Blueprint $table) {
            $table->dropColumn(['limite_credito', 'plazo_pago_dias']);
        });
    }
};
