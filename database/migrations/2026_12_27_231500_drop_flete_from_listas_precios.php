<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** El flete por kilo es el de cada franquiciado (clientes.flete_por_kilo), no uno propio de la lista. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('listas_precios', fn (Blueprint $table) => $table->dropColumn('flete_por_kilo'));
    }

    public function down(): void
    {
        Schema::table('listas_precios', fn (Blueprint $table) => $table->decimal('flete_por_kilo', 8, 3)->nullable()->comment('Se multiplica por el volumen del SKU. Nulo: por definir'));
    }
};
