<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** Regla para el flete: de un galón (3.785) para abajo, el volumen es 1. */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('presentaciones')->where('contenido', '<=', 3.785)->update(['contenido' => 1, 'updated_at' => now()]);
    }
};
