<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Un SKU dentro de un kit y cuántas unidades lleva.
 *
 * @property int $cantidad
 * @property-read ?Sku $componente
 */
#[Fillable(['componente_id', 'cantidad'])]
class SkuComponente extends Model
{
    protected $table = 'sku_componentes';

    protected function casts(): array
    {
        return ['cantidad' => 'integer'];
    }

    public function kit(): BelongsTo
    {
        return $this->belongsTo(Sku::class, 'kit_id');
    }

    public function componente(): BelongsTo
    {
        return $this->belongsTo(Sku::class, 'componente_id');
    }
}
