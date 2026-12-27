<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Lo que alguien decidió sobre un texto con símbolos dañados: cómo queda, o que se deje igual. Vale para todas las cargas. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reparaciones_de_texto', function (Blueprint $table) {
            $table->id();
            $table->char('clave', 40)->unique()->comment('sha1 del texto original: distingue tildes y mayúsculas en cualquier base');
            $table->text('original');
            $table->text('reparado');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('reparaciones_de_texto');
    }
};
