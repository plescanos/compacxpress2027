<?php

namespace App\Models;

use App\Enums\AccionClientes;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * Una descarga o actualización de la base de clientes. Solo se agregan: ninguna pantalla los cambia ni los borra.
 *
 * @property string $nombre
 * @property string $cargo
 * @property AccionClientes $accion
 * @property string $archivo
 * @property int $clientes
 */
#[Fillable(['user_id', 'nombre', 'cargo', 'accion', 'archivo', 'clientes'])]
class RegistroClientes extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'registros_clientes';

    protected function casts(): array
    {
        return [
            'accion' => AccionClientes::class,
            'clientes' => 'integer',
        ];
    }

    public static function anotar(User $autor, AccionClientes $accion, string $archivo, int $clientes): self
    {
        return self::query()->create([
            'user_id' => $autor->id,
            'nombre' => $autor->name,
            'cargo' => $autor->cargo(),
            'accion' => $accion,
            'archivo' => Str::limit($archivo, 250),
            'clientes' => $clientes,
        ]);
    }
}
