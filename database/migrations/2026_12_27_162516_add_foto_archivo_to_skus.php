<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Nombre del archivo de foto que trae la carga (img_file), para ubicar las fotos que faltan. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('skus', function (Blueprint $table) {
            $table->string('foto_archivo')->nullable()->after('foto')->comment('Nombre del archivo en el extranet antiguo');
        });
    }

    public function down(): void
    {
        Schema::table('skus', function (Blueprint $table) {
            $table->dropColumn('foto_archivo');
        });
    }
};
