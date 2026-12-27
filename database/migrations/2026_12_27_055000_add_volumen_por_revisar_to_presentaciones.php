<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** En la tabla antigua su volumen era 1 aunque traen más de un galón: 5000 ml, 20Kg. Sellado y los Industriales. */
    private const POR_REVISAR = [7, 9, 19, 22, 23, 26];

    public function up(): void
    {
        Schema::table('presentaciones', function (Blueprint $table) {
            $table->boolean('volumen_por_revisar')->default(false)->comment('Falta confirmar el volumen con el que se cobra el flete');
        });

        DB::table('presentaciones')->whereIn('legacy_id', self::POR_REVISAR)->where('contenido', '>', 1)->update(['volumen_por_revisar' => true]);
    }

    public function down(): void
    {
        Schema::table('presentaciones', function (Blueprint $table) {
            $table->dropColumn('volumen_por_revisar');
        });
    }
};
