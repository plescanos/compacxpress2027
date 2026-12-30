<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Las partes de un armado pasan de columnas fijas a un catálogo: cada componente es de un tipo (envase, tapa,
 * accesorio...) y los dos se amplían desde la pantalla. Conserva lo que ya se haya cambiado en `armados`.
 */
return new class extends Migration
{
    /** slug => singular, plural, obligatorio, admite varios */
    private const TIPOS = [
        'envase' => ['Envase', 'Envases', true, false],
        'tapa' => ['Tapa', 'Tapas', false, false],
        'accesorio' => ['Accesorio', 'Accesorios', false, true],
        'etiqueta' => ['Etiqueta del envase', 'Etiquetas del envase', false, false],
        'sello' => ['Sello', 'Sellos', false, false],
    ];

    /** Código del cartel de la fábrica => tipo, nombre, capacidad en kg, nota */
    private const COMPONENTES = [
        'C1' => ['envase', 'Caneca blanca de 20 kg', 20, 'En el cartel: ENVALPRI.'],
        'C2' => ['envase', 'Caneca azul reciclada de 30 kg', 30, 'Con respirador es la C3 del cartel.'],
        'C4' => ['envase', 'Caneca azul reciclada de 35 kg', 35, null],
        'C5' => ['envase', 'Caneca reciclada de 60 kg', 60, null],
        'C6' => ['envase', 'Caneca reciclada de 220 kg', 220, null],
        'T3' => ['tapa', 'Tapa para caneca de 20 kg', null, 'En el cartel: ENVALPRI.'],
        'T5' => ['tapa', 'Tapa reciclada para caneca de 30 kg', null, 'Con accesorio es la T4 del cartel.'],
        'T6' => ['tapa', 'Tapa reciclada para caneca de 35 kg', null, null],
        'T7' => ['tapa', 'Tapa reciclada para caneca de 60 kg', null, null],
        'T8' => ['tapa', 'Tapa reciclada para caneca de 220 kg', null, null],
        'E1' => ['etiqueta', 'Etiqueta genérica', null, 'En el cartel: etiqueta azul genérica.'],
        'E2' => ['etiqueta', 'Etiqueta comercial', null, null],
    ];

    /** Terminación => código de su tapa en el cartel, sin contar el accesorio */
    private const TAPAS = [
        '001' => 'T3', '002' => 'T5', '003' => 'T5', '004' => 'T5', '005' => 'T5', '006' => 'T5',
        '007' => 'T6', '008' => 'T6', '009' => 'T7', '010' => 'T8',
    ];

    private const RESPIRADOR = 'Respirador';

    private const ACCESORIO_TAPA = 'Accesorio de la tapa';

    private const SELLO = 'Sello rojo de plástico';

    public function up(): void
    {
        Schema::create('tipos_componente', function (Blueprint $table) {
            $table->id();
            $table->string('slug', 60)->unique()->comment('Lo que guarda el componente; no cambia');
            $table->string('nombre', 60);
            $table->string('plural', 60);
            $table->boolean('obligatorio')->default(false)->comment('Todo armado debe llevar uno');
            $table->boolean('varios')->default(false)->comment('Un armado puede llevar más de uno');
            $table->unsignedInteger('orden');
            $table->timestamps();
        });

        Schema::create('componentes', function (Blueprint $table) {
            $table->id();
            $table->string('tipo', 60)->comment('tipos_componente.slug');
            $table->string('nombre', 100);
            $table->string('codigo', 20)->nullable()->unique()->comment('El del cartel de armado: C2, T5');
            $table->decimal('capacidad_kg', 10, 3)->nullable()->comment('Solo en envases: lo que cabe, no lo que trae el SKU');
            $table->string('nota')->nullable();
            $table->boolean('activo')->default(true)->comment('Inactivo: no se ofrece en armados nuevos; los que lo usan lo conservan');
            $table->timestamps();
            $table->unique(['tipo', 'nombre']);
            $table->foreign('tipo')->references('slug')->on('tipos_componente')->restrictOnDelete();
        });

        Schema::create('armado_componente', function (Blueprint $table) {
            $table->foreignId('armado_id')->constrained('armados')->cascadeOnDelete();
            $table->foreignId('componente_id')->constrained('componentes')->restrictOnDelete();
            $table->primary(['armado_id', 'componente_id']);
        });

        Schema::table('cambios_armados', function (Blueprint $table) {
            // Ahora también guarda nombres de componentes y "cliente · SKU".
            $table->string('referencia', 160)->comment('Terminación del armado, código del SKU, o nombre del componente o tipo')->change();
        });

        $orden = 0;
        foreach (self::TIPOS as $slug => [$nombre, $plural, $obligatorio, $varios]) {
            DB::table('tipos_componente')->insert([
                'slug' => $slug, 'nombre' => $nombre, 'plural' => $plural, 'obligatorio' => $obligatorio, 'varios' => $varios,
                'orden' => $orden += 10, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        $ids = [];
        foreach (self::COMPONENTES as $codigo => [$tipo, $nombre, $capacidad, $nota]) {
            $ids[$codigo] = $this->componente($tipo, $nombre, ['codigo' => $codigo, 'capacidad_kg' => $capacidad, 'nota' => $nota]);
        }
        $respirador = $this->componente('accesorio', self::RESPIRADOR);
        $accesorioTapa = $this->componente('accesorio', self::ACCESORIO_TAPA, ['nota' => 'El cartel dice "tapa con accesorios" y no indica cuál.']);
        $sello = $this->componente('sello', self::SELLO);

        foreach (DB::table('armados')->get() as $armado) {
            $capacidad = $armado->capacidad_kg === null ? null : (float) $armado->capacidad_kg;

            $partes = [
                $this->componente('envase', self::nombreEnvase($armado->envase, $capacidad), ['capacidad_kg' => $capacidad]),
                $sello,
                isset(self::TAPAS[$armado->terminacion]) ? $ids[self::TAPAS[$armado->terminacion]] : null,
                $armado->respirador ? $respirador : null,
                $armado->tapa_con_accesorio ? $accesorioTapa : null,
                blank($armado->etiqueta) ? null : $this->componente('etiqueta', self::nombreEtiqueta($armado->etiqueta)),
            ];

            foreach (array_filter($partes) as $id) {
                DB::table('armado_componente')->insert(['armado_id' => $armado->id, 'componente_id' => $id]);
            }
        }

        Schema::table('armados', function (Blueprint $table) {
            $table->dropColumn(['envase', 'capacidad_kg', 'respirador', 'tapa_con_accesorio', 'etiqueta']);
        });
    }

    public function down(): void
    {
        Schema::table('armados', function (Blueprint $table) {
            $table->string('envase', 100)->default('');
            $table->decimal('capacidad_kg', 10, 3)->nullable()->comment('Lo que cabe en el envase, no lo que trae el SKU');
            $table->boolean('respirador')->nullable()->comment('Nulo: no se indica');
            $table->boolean('tapa_con_accesorio')->nullable()->comment('Nulo: no se indica');
            $table->string('etiqueta', 100)->nullable();
        });

        foreach (DB::table('armados')->pluck('id') as $id) {
            $partes = DB::table('componentes')->whereIn('id', DB::table('armado_componente')->where('armado_id', $id)->select('componente_id'))->get();
            $envase = $partes->firstWhere('tipo', 'envase');

            DB::table('armados')->where('id', $id)->update([
                'envase' => preg_replace('/ de [\d.]+ kg$/', '', (string) $envase?->nombre),
                'capacidad_kg' => $envase?->capacidad_kg,
                'respirador' => $partes->contains('nombre', self::RESPIRADOR),
                'tapa_con_accesorio' => $partes->contains('nombre', self::ACCESORIO_TAPA),
                'etiqueta' => ($etiqueta = $partes->firstWhere('tipo', 'etiqueta')) === null ? null : Str::ucfirst(preg_replace('/^Etiqueta /', '', $etiqueta->nombre)),
            ]);
        }

        // `referencia` se queda ancha: acortarla podría cortar el historial.
        Schema::dropIfExists('armado_componente');
        Schema::dropIfExists('componentes');
        Schema::dropIfExists('tipos_componente');
    }

    /** Id del que ya existe con ese nombre, o el de uno nuevo. */
    private function componente(string $tipo, string $nombre, array $datos = []): int
    {
        // Se compara aquí porque cada base trata distinto las mayúsculas y las tildes.
        $igual = DB::table('componentes')->where('tipo', $tipo)->get(['id', 'nombre'])
            ->first(fn (object $otro): bool => Str::slug($otro->nombre) === Str::slug($nombre));

        return $igual->id ?? DB::table('componentes')->insertGetId([
            'tipo' => $tipo, 'nombre' => $nombre, 'created_at' => now(), 'updated_at' => now(), ...$datos,
        ]);
    }

    private static function nombreEnvase(string $envase, ?float $capacidad): string
    {
        $tamano = $capacidad === null ? '' : " de {$capacidad} kg";

        return Str::limit(Str::squish($envase), 100 - strlen($tamano), '').$tamano;
    }

    private static function nombreEtiqueta(string $etiqueta): string
    {
        return Str::limit(Str::startsWith(Str::lower($etiqueta), 'etiqueta') ? $etiqueta : 'Etiqueta '.Str::lower($etiqueta), 100, '');
    }
};
