<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * "Envase" pasa a ser la combinación completa (001 = caneca + tapa + etiqueta + sello). La pieza que contiene
 * se llama por lo que es, para que la misma palabra no diga dos cosas. Un nombre ya cambiado por alguien se respeta.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('tipos_componente')->where('slug', 'envase')->where('nombre', 'Envase')
            ->update(['nombre' => 'Caneca o bidón', 'plural' => 'Canecas y bidones', 'updated_at' => now()]);
        DB::table('tipos_componente')->where('slug', 'etiqueta')->where('nombre', 'Etiqueta del envase')
            ->update(['nombre' => 'Etiqueta', 'plural' => 'Etiquetas', 'updated_at' => now()]);
    }

    public function down(): void
    {
        DB::table('tipos_componente')->where('slug', 'envase')->where('nombre', 'Caneca o bidón')
            ->update(['nombre' => 'Envase', 'plural' => 'Envases', 'updated_at' => now()]);
        DB::table('tipos_componente')->where('slug', 'etiqueta')->where('nombre', 'Etiqueta')
            ->update(['nombre' => 'Etiqueta del envase', 'plural' => 'Etiquetas del envase', 'updated_at' => now()]);
    }
};
