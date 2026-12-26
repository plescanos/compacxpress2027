<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/** `users.ciudad` pasa a guardar el slug con guion bajo (santo_domingo) y `ciudad_slug` deja de hacer falta. */
return new class extends Migration
{
    public function up(): void
    {
        $this->convertir(fn (string $ciudad): array => ['ciudad' => Str::slug($ciudad, '_') ?: null]);

        Schema::table('users', function (Blueprint $table) {
            $table->dropIndex(['ciudad_slug']);
            $table->dropColumn('ciudad_slug');
        });
        Schema::table('users', function (Blueprint $table) {
            $table->index('ciudad');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropIndex(['ciudad']);
            $table->string('ciudad_slug', 100)->nullable()->index();
        });

        $this->convertir(fn (string $ciudad): array => [
            'ciudad' => Str::title(str_replace('_', ' ', $ciudad)),
            'ciudad_slug' => str_replace('_', '-', $ciudad),
        ]);
    }

    /** @param  Closure(string): array<string, ?string>  $cambios */
    private function convertir(Closure $cambios): void
    {
        foreach (DB::table('users')->whereNotNull('ciudad')->distinct()->pluck('ciudad') as $ciudad) {
            DB::table('users')->where('ciudad', $ciudad)->update($cambios($ciudad));
        }
    }
};
