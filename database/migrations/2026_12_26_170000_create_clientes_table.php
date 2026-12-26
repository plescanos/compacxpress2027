<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Datos comerciales del cliente. Los de acceso (nombre, correo, estado, tipo, ciudad) siguen en `users`.
        Schema::create('clientes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained('users')->cascadeOnDelete();
            $table->string('codigo', 45)->nullable()->index();
            $table->string('nombre_comercial')->nullable()->index();
            $table->string('ruc', 45)->nullable()->index();
            $table->text('direccion')->nullable();
            $table->string('telefono', 45)->nullable();
            $table->string('referencia', 200)->nullable();
            $table->text('notas')->nullable();
            $table->foreignId('asesor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedInteger('orden_minima')->nullable();
            $table->unsignedInteger('cupo_mensual')->nullable()->comment('usuarios.orden_max del extranet antiguo');
            $table->decimal('flete_por_kilo', 8, 3)->nullable();
            $table->timestamps();
        });

        // Clientes que ya existían como usuarios.
        DB::table('users')->where('tipo_usuario', 'cliente')->orderBy('id')->chunk(500, function ($users): void {
            DB::table('clientes')->insert($users->map(fn (object $user): array => [
                'user_id' => $user->id,
                'created_at' => now(),
                'updated_at' => now(),
            ])->all());
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('clientes');
    }
};
