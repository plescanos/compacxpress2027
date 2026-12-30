<?php

namespace App\Filament\Resources\ListasProductos\Pages;

use App\Filament\Resources\ListasProductos\ListaProductoResource;
use App\Models\ListaProducto;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

class CreateListaProducto extends CreateRecord
{
    protected static string $resource = ListaProductoResource::class;

    protected function handleRecordCreation(array $data): Model
    {
        return DB::transaction(function () use ($data): ListaProducto {
            $lista = ListaProducto::create(Arr::except($data, 'incluir_todos'));

            if ($data['incluir_todos']) {
                $lista->agregarTodos();
            }

            return $lista;
        });
    }

    /** Sigue en la edición, donde están los SKU de la lista. */
    protected function getRedirectUrl(): string
    {
        return $this->getResourceUrl('edit', ['record' => $this->getRecord()]);
    }
}
