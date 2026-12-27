<?php

namespace App\Filament\Resources\ListasPrecios\Pages;

use App\Filament\Resources\ListasPrecios\ListaPrecioResource;
use App\Models\ListaPrecio;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

class CreateListaPrecio extends CreateRecord
{
    protected static string $resource = ListaPrecioResource::class;

    protected function handleRecordCreation(array $data): Model
    {
        return DB::transaction(function () use ($data): ListaPrecio {
            $lista = ListaPrecio::create(Arr::except($data, 'incluir_todos'));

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
