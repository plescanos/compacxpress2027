<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Las listas de precios pasan a ser listas de productos que se asignan a los clientes, con sus mismos SKU.
 *
 * Antes, cada franquiciado usaba la lista activa de su ciudad o, si no había, la que valía para todas. Aquí se le
 * asigna esa misma, para que siga viendo los mismos productos, y la ciudad de la lista deja de hacer falta.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::rename('listas_precios', 'listas_productos');
        Schema::rename('lista_precio_sku', 'lista_producto_sku');

        Schema::table('lista_producto_sku', function (Blueprint $table) {
            $table->renameColumn('lista_precio_id', 'lista_producto_id');
        });
        Schema::table('lista_producto_sku', function (Blueprint $table) {
            $table->decimal('factor_flete', 6, 3)->nullable()->after('sku_id')->comment('Reemplaza al del SKU en esta lista. Nulo: usa el del SKU');
        });
        Schema::table('clientes', function (Blueprint $table) {
            $table->foreignId('lista_producto_id')->nullable()->comment('Productos que se le venden. Nulo: sin asignar')
                ->constrained('listas_productos')->nullOnDelete();
        });

        $this->asignar();

        Schema::table('listas_productos', function (Blueprint $table) {
            $table->dropIndex('listas_precios_ciudad_index');
        });
        Schema::table('listas_productos', function (Blueprint $table) {
            $table->dropColumn('ciudad');
        });
    }

    /** La ciudad de cada lista y los factores propios no se recuperan. */
    public function down(): void
    {
        Schema::table('clientes', function (Blueprint $table) {
            $table->dropConstrainedForeignId('lista_producto_id');
        });
        Schema::table('lista_producto_sku', function (Blueprint $table) {
            $table->dropColumn('factor_flete');
        });
        Schema::table('lista_producto_sku', function (Blueprint $table) {
            $table->renameColumn('lista_producto_id', 'lista_precio_id');
        });

        Schema::rename('lista_producto_sku', 'lista_precio_sku');
        Schema::rename('listas_productos', 'listas_precios');

        Schema::table('listas_precios', function (Blueprint $table) {
            $table->string('ciudad', 100)->nullable()->after('nombre')->index();
        });
        DB::table('listas_precios')->where('nombre', 'Quito')->update(['ciudad' => 'quito']);
    }

    private function asignar(): void
    {
        // Entre varias listas de la misma ciudad se usaba la más antigua.
        $listas = DB::table('listas_productos')->where('estado', 'activa')->orderBy('id')->get(['id', 'ciudad']);

        DB::table('clientes')
            ->join('users', 'users.id', '=', 'clientes.user_id')
            ->where('users.tipo_cliente', 'franquiciado')
            ->get(['clientes.id', 'users.ciudad'])
            ->groupBy(fn (object $cliente): int => ($listas->first(fn (object $lista): bool => $lista->ciudad !== null && $lista->ciudad === $cliente->ciudad)
                ?? $listas->firstWhere('ciudad', null))->id ?? 0)
            ->forget(0)
            ->each(fn ($clientes, int $lista) => DB::table('clientes')->whereIn('id', $clientes->pluck('id'))->update(['lista_producto_id' => $lista]));
    }
};
