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
            $this->warn('Se guardan, pero conviene revisarlas:');
            $this->table(['Fila', 'Código', 'Aviso'], $importador->avisos);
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
