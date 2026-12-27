<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * Decisión sobre un texto dañado ("limÃ³n"). Si `reparado` es igual a `original`, se deja como está.
 *
 * @property string $original
 * @property string $reparado
 */
#[Fillable(['clave', 'original', 'reparado'])]
class ReparacionTexto extends Model
{
    protected $table = 'reparaciones_de_texto';

    public static function clave(string $original): string
    {
        return sha1($original);
    }

    public static function decidir(string $original, string $reparado): void
    {
        self::query()->updateOrCreate(['clave' => self::clave($original)], ['original' => $original, 'reparado' => $reparado]);
    }

    public static function olvidar(string $original): void
    {
        self::query()->where('clave', self::clave($original))->delete();
    }
}
