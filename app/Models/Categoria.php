<?php

namespace App\Models;

use App\Models\Concerns\ClasificaSkus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/** @property ?string $color hexadecimal sin # */
#[Fillable(['nombre', 'slug', 'orden', 'color', 'imagen', 'legacy_id'])]
class Categoria extends Model
{
    use ClasificaSkus;

    public const COLUMNA = 'categoria';

    protected $table = 'categorias';
}
