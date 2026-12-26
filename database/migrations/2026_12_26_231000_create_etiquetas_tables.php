<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Etiquetas de los SKU ("Promoción", "Envases"): un SKU puede tener varias. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('etiquetas', function (Blueprint $table) {
            $table->id();
            $table->string('nombre', 100);
            $table->string('slug', 120)->unique();
            $table->timestamps();
        });

        Schema::create('etiqueta_sku', function (Blueprint $table) {
            $table->foreignId('sku_id')->constrained('skus')->cascadeOnDelete();
            $table->string('etiqueta', 120)->comment('Slug de la etiqueta');
            $table->foreign('etiqueta')->references('slug')->on('etiquetas')->cascadeOnUpdate()->cascadeOnDelete();
            $table->primary(['sku_id', 'etiqueta']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('etiqueta_sku');
        Schema::dropIfExists('etiquetas');
    }
};
