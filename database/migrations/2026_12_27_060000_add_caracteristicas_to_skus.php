<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Lo que distingue a un SKU y no tiene campo propio: "Tapa: Con dispensador". Los nombres los agrega cada usuario. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('skus', function (Blueprint $table) {
            $table->text('caracteristicas')->nullable()->after('grupo')->comment('Lista JSON de nombre y valor');
        });
    }

    public function down(): void
    {
        Schema::table('skus', function (Blueprint $table) {
            $table->dropColumn('caracteristicas');
        });
    }
};
