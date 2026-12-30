<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Factor de flete por SKU: el campo `mod_pvp` ("Factor Flete") de la tabla `productos` antigua.
 *
 * Los SKU que ya existen quedan en 1, el flete normal, así que ningún precio cambia al ejecutar esta migración.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('skus', function (Blueprint $table) {
            $table->decimal('factor_flete', 6, 3)->default(1)->after('peso_kg')->comment('Multiplica el flete: 0 no paga, 1 normal. Antes productos.mod_pvp');
        });
    }

    public function down(): void
    {
        Schema::table('skus', function (Blueprint $table) {
            $table->dropColumn('factor_flete');
        });
    }
};
