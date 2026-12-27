<?php

use App\Support\Mayusculas;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        foreach (DB::table('skus')->pluck('nombre', 'id') as $id => $nombre) {
            if (($nuevo = Mayusculas::texto($nombre)) !== $nombre) {
                DB::table('skus')->where('id', $id)->update(['nombre' => $nuevo]);
            }
        }
    }

    /** Cómo estaban escritos no se guarda en ninguna parte. */
    public function down(): void {}
};
