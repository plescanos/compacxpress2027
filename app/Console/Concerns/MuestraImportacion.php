<?php

namespace App\Console\Concerns;

use App\Support\ImportadorSkus;

/** Resultado de ImportadorSkus en la terminal. */
trait MuestraImportacion
{
    private function mostrar(ImportadorSkus $importador, bool $prueba): void
    {
        $this->table(['Resultado', 'Cantidad'], collect($importador->totales)
            ->map(fn (int $cantidad, string $nombre): array => [ucfirst(str_replace('_', ' ', $nombre)), $cantidad])
            ->values()
            ->all());

        if ($importador->errores !== []) {
            $this->error('No se guardan estas filas. Corríjalas y repita la carga:');
            $this->table(['Fila', 'Código', 'Qué corregir'], $importador->errores);
        }
        if ($importador->avisos !== []) {
            $this->warn('Observaciones. Se guardan, pero conviene revisarlas:');
            $this->table(['Fila', 'Código', 'Observación'], $importador->avisos);
        }
        if ($importador->volumenesPorRevisar !== []) {
            $this->warn('Volumen por revisar:');
            $this->table(['Fila', 'Código', 'Observación'], $importador->volumenesPorRevisar);
        }
        if ($importador->tablasQueFaltan !== []) {
            $this->warn('Faltan tablas para convertir ids en palabras. Expórtelas a la misma carpeta y repita:');
            $this->table(['Tabla', 'SKU que la necesitan'], collect($importador->tablasQueFaltan)->map(fn (int $cantidad, string $tabla): array => [$tabla, $cantidad])->values()->all());
        }
        if ($importador->cambiosDePrecio !== []) {
            $this->info('Cambian de precio:');
            $this->table(['Fila', 'Código', 'Antes', 'Después'], $importador->cambiosDePrecio);
        }
        if ($importador->etiquetadas !== []) {
            $this->info('Estas subcategorías no son un tamaño: pasan a ser etiquetas de sus SKU.');
            $this->table(['Etiqueta', 'SKU'], collect($importador->etiquetadas)->map(fn (int $cantidad, string $nombre): array => [$nombre, $cantidad])->values()->all());
        }
        if ($prueba) {
            $this->info('Fue una prueba: no se guardó nada.');
        }
    }
}
