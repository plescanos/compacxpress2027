<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Str;

/**
 * Ciudad como texto libre, sin tabla aparte.
 *
 * Lo que se escribe se limpia ("  santo   domingo " → "Santo Domingo") y se compara por slug
 * ("santo-domingo"): si la ciudad ya existe se reutiliza su nombre tal como está guardado,
 * así "Durán", "duran" y "DURAN" quedan como una sola ciudad.
 */
final class Ciudad
{
    public static function slug(?string $nombre): ?string
    {
        $slug = Str::slug((string) $nombre);

        return $slug === '' ? null : $slug;
    }

    public static function formatear(?string $nombre): ?string
    {
        $limpio = trim(preg_replace('/\s+/u', ' ', (string) $nombre));

        return $limpio === '' ? null : mb_convert_case(mb_strtolower($limpio), MB_CASE_TITLE, 'UTF-8');
    }

    /** Nombre con el que se guardará: el existente con el mismo slug, o el texto formateado. */
    public static function resolver(?string $nombre): ?string
    {
        $slug = self::slug($nombre);

        if ($slug === null) {
            return null;
        }

        return User::query()->where('ciudad_slug', $slug)->value('ciudad') ?? self::formatear($nombre);
    }

    /** @return list<string> ciudades ya registradas, para el autocompletado */
    public static function opciones(): array
    {
        return User::query()
            ->whereNotNull('ciudad')
            ->distinct()
            ->orderBy('ciudad')
            ->pluck('ciudad')
            ->all();
    }
}
