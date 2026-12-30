<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cliente_sku', function (Blueprint $table) {
            $table->boolean('permitido')->default(false)->comment('Lo compra aunque no sea para su tipo de cliente: no se avisa');
            $table->string('motivo')->nullable()->comment('Por qué se le permite');
        });
    }

    public function down(): void
    {
        Schema::table('cliente_sku', function (Blueprint $table) {
            $table->dropColumn(['permitido', 'motivo']);
        });
    }
};
