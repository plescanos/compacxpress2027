<?php

use App\Support\Access;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('roles', function (Blueprint $table) {
            $table->string('etiqueta')->nullable()->after('name');
            $table->string('descripcion')->nullable()->after('etiqueta');
        });

        // Roles que ya existían: nombre visible y descripción iniciales.
        foreach (DB::table('roles')->get(['id', 'name']) as $role) {
            DB::table('roles')->where('id', $role->id)->update([
                'etiqueta' => Access::ROLE_INFO[$role->name]['etiqueta'] ?? Str::headline($role->name),
                'descripcion' => Access::ROLE_INFO[$role->name]['descripcion'] ?? null,
            ]);
        }
    }

    public function down(): void
    {
        Schema::table('roles', function (Blueprint $table) {
            $table->dropColumn(['etiqueta', 'descripcion']);
        });
    }
};
