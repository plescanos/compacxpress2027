<?php

namespace App\Console\Commands;

use App\Models\Sku;
use App\Support\LectorTabla;
use App\Support\TextoDanado;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Normalizer;
use RuntimeException;
use SplFileInfo;

/**
 * Pone a cada SKU sin foto la que le corresponde por el nombre del archivo (img_file en el extranet antiguo).
 *
 * Copia las fotos: la carpeta de origen no cambia. Se puede repetir al agregar más; las fotos que ya se ven no se tocan.
 */
class EnlazarFotosSkus extends Command
{
    protected $signature = 'skus:enlazar-fotos
        {carpeta? : Carpeta con las fotos; si no se indica, storage/app/public/images_skus}
        {--nombres= : Tabla de productos (.csv o .xlsx) de donde tomar solo img_file, si aún no se ha cargado}';

    protected $description = 'Enlaza las fotos de una carpeta con sus SKU por el nombre del archivo';

    public function handle(): int
    {
        $carpeta = $this->argument('carpeta') ?? Storage::disk(Sku::DISCO_FOTOS)->path('images_skus');

        if (! is_dir($carpeta)) {
            $this->error("No existe la carpeta de fotos {$carpeta}");

            return self::FAILURE;
        }

        try {
            if ($this->option('nombres') !== null) {
                // La consola no convierte el ~ cuando va después de un signo igual.
                $this->tomarNombres(preg_replace('/^~(?=\/)/', (string) getenv('HOME'), $this->option('nombres')));
            }
        } catch (RuntimeException $error) {
            $this->error($error->getMessage());

            return self::FAILURE;
        }

        $archivos = collect(File::allFiles($carpeta))->values();
        $porNombre = $archivos->groupBy(fn (SplFileInfo $archivo): string => $this->clave($archivo->getFilename()));
        $porNombreSinExtension = $archivos->groupBy(fn (SplFileInfo $archivo): string => $this->sinExtension($archivo->getFilename()));
        $enlazadas = 0;
        $yaTenian = 0;
        $sinNombre = 0;
        $faltan = [];

        foreach (Sku::query()->orderBy('codigo')->get() as $sku) {
            $nombre = $sku->fotoFaltante();

            if ($nombre === null) {
                blank($sku->foto) ? $sinNombre++ : $yaTenian++;

                continue;
            }

            $parecidos = $porNombre->get($this->clave($nombre)) ?? $porNombreSinExtension->get($this->sinExtension($nombre)) ?? new Collection;
            $archivo = $this->elegir($parecidos, $nombre);

            if ($archivo === null) {
                $faltan[] = [$sku->codigo, $sku->nombre, $nombre, $parecidos->isEmpty()
                    ? 'No está en la carpeta'
                    : 'Dudoso, elija usted: '.$parecidos->map(fn (SplFileInfo $parecido): string => $parecido->getFilename())->implode(' o ')];
            } elseif (! $sku->ponerFoto($archivo->getPathname())) {
                $faltan[] = [$sku->codigo, $sku->nombre, $nombre, 'No es JPG, PNG o WEBP'];
            } else {
                $enlazadas++;
            }
        }

        $usados = Sku::query()->whereNotNull('foto_archivo')->pluck('foto_archivo');
        $claves = $usados->map($this->clave(...))->merge($usados->map($this->sinExtension(...)))->flip();
        $sobran = $archivos->reject(fn (SplFileInfo $archivo): bool => $claves->has($this->clave($archivo->getFilename())) || $claves->has($this->sinExtension($archivo->getFilename())));

        $this->mostrar($archivos->count(), $enlazadas, $yaTenian, $faltan, $sinNombre, $sobran);

        return self::SUCCESS;
    }

    /** Guarda en cada SKU solo el nombre de su foto; el resto de la tabla no se toma. */
    private function tomarNombres(string $tabla): void
    {
        if (! is_file($tabla)) {
            throw new RuntimeException("No existe el archivo {$tabla}");
        }
        if (array_intersect(['img_file', 'foto'], LectorTabla::columnas($tabla)) === []) {
            throw new RuntimeException('El archivo de productos no tiene la columna img_file.');
        }

        $skus = Sku::query()->get();
        $porId = $skus->whereNotNull('legacy_id')->keyBy('legacy_id');
        $porCodigo = $skus->keyBy('codigo');

        foreach (LectorTabla::leer($tabla) as $fila) {
            $foto = trim((string) ($fila['img_file'] ?? $fila['foto'] ?? ''));
            $id = trim((string) ($fila['id'] ?? ''));
            $sku = $id !== '' && $porId->has($id) ? $porId->get($id) : $porCodigo->get(Sku::normalizarCodigo((string) ($fila['codigo'] ?? $fila['sku'] ?? '')));

            // Un código repetido en la tabla antigua puede ser ahora de otro SKU: el id manda.
            if ($sku === null || $foto === '' || strtoupper($foto) === 'NULL' || ($id !== '' && $sku->legacy_id !== null && (string) $sku->legacy_id !== $id)) {
                continue;
            }

            $sku->update(['foto_archivo' => basename($foto)]);
        }
    }

    /**
     * El que se llama exactamente igual o, si no hay, el único que se le parece.
     *
     * @param  Collection<int, SplFileInfo>  $archivos
     */
    private function elegir(Collection $archivos, string $nombre): ?SplFileInfo
    {
        return $archivos->first(fn (SplFileInfo $archivo): bool => $archivo->getFilename() === $nombre)
            ?? ($archivos->count() === 1 ? $archivos->first() : null);
    }

    /** Sin mayúsculas, tildes, espacios de más ni símbolos dañados ("limÃ³n.jpg"). macOS guarda las tildes separadas de su letra. */
    private function clave(string $nombre): string
    {
        return Str::lower(Str::squish(Str::ascii(TextoDanado::reparar(Normalizer::normalize($nombre, Normalizer::FORM_C) ?: $nombre))));
    }

    private function sinExtension(string $nombre): string
    {
        return pathinfo($this->clave($nombre), PATHINFO_FILENAME);
    }

    /**
     * @param  list<array{string, string, string, string}>  $faltan
     * @param  Collection<int, SplFileInfo>  $sobran
     */
    private function mostrar(int $archivos, int $enlazadas, int $yaTenian, array $faltan, int $sinNombre, Collection $sobran): void
    {
        if ($sobran->isNotEmpty()) {
            $this->line('Archivos que no usa ningún SKU:');
            $this->line($sobran->map(fn (SplFileInfo $archivo): string => "  {$archivo->getFilename()}")->sort()->implode("\n"));
            $this->newLine();
        }
        if ($faltan !== []) {
            $this->line('SKU que siguen sin foto:');
            $this->table(['Código', 'Nombre', 'Archivo que le corresponde', 'Motivo'], $faltan);
        }

        $this->table(['Resultado', 'Cantidad'], [
            ['Archivos en la carpeta', $archivos],
            ['Fotos enlazadas ahora', $enlazadas],
            ['SKU que ya tenían foto', $yaTenian],
            ['SKU sin foto: falta el archivo o es dudoso', count($faltan)],
            ['SKU sin nombre de archivo guardado', $sinNombre],
            ['Archivos que no usa ningún SKU', $sobran->count()],
        ]);

        if ($sinNombre > 0 && $this->option('nombres') === null) {
            $this->warn("{$sinNombre} SKU no tienen guardado el nombre de su foto. Repita el comando con su tabla de productos: --nombres=~/Downloads/compac/productos.csv");
        }
    }
}
