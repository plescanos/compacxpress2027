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
        if (($textos = $importador->textos->encontrados()) !== []) {
            $this->warn('Textos con símbolos dañados. Los que dicen "perdido" se corrigen en la pantalla "Reparar textos":');
            $this->table(['Dónde', 'Antes', 'Queda', 'Estado'], array_map(fn (array $texto): array => [$texto['donde'], $texto['original'], $texto['reparado'], $texto['estado']], $textos));
        }
        if ($importador->volumenesPorRevisar !== []) {
            $this->warn('Volumen por revisar:');
            $this->table(['Fila', 'Código', 'Observación'], $importador->volumenesPorRevisar);
        }
        if ($importador->fletesPorRevisar !== []) {
            $this->warn('Factor de flete por revisar:');
            $this->table(['Fila', 'Código', 'Observación'], $importador->fletesPorRevisar);
        }
        if ($importador->tablasQueFaltan !== []) {
            $this->warn('Faltan tablas para convertir ids en palabras. Expórtelas a la misma carpeta y repita:');
            $this->table(['Tabla', 'SKU que la necesitan'], collect($importador->tablasQueFaltan)->map(fn (int $cantidad, string $tabla): array => [$tabla, $cantidad])->values()->all());
        }
        if ($importador->cambiosDeNombre !== []) {
            $this->warn('Estos códigos ya existen con otro nombre. Si son de otro SKU, cambie el código en el archivo:');
            $this->table(['Fila', 'Código', 'Nombre actual', 'Nombre en el archivo'], $importador->cambiosDeNombre);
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
