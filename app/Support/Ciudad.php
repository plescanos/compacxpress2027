<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Str;

/**
 * Ciudad como texto, sin tabla aparte. En la base se guarda el slug con guion bajo ("santo_domingo"),
 * así "Durán", "duran" y "DURAN" son una sola ciudad; en pantalla se muestra el nombre ("Santo Domingo").
 */
final class Ciudad
{
    public static function slug(?string $nombre): ?string
    {
        $slug = Str::slug((string) $nombre, '_');

        return $slug === '' ? null : $slug;
    }

    /** Nombre para mostrar: el de la lista del Ecuador, con sus tildes, o el que se deduce del slug. */
    public static function nombre(?string $ciudad): ?string
    {
        $slug = self::slug($ciudad);

        return $slug === null ? null : self::delEcuador()[$slug] ?? Str::title(str_replace('_', ' ', $slug));
    }

    /** @return array<string, string> ciudades ya registradas: slug => nombre */
    public static function opciones(): array
    {
        return User::query()
            ->whereNotNull('ciudad')
            ->distinct()
            ->orderBy('ciudad')
            ->pluck('ciudad')
            ->mapWithKeys(fn (string $ciudad): array => [$ciudad => self::nombre($ciudad)])
            ->all();
    }

    /**
     * Ciudades que empiezan por lo escrito (o tienen una palabra que empieza así), sin importar tildes ni mayúsculas:
     * las ya registradas y, solo si ninguna coincide, las de la lista del Ecuador.
     *
     * @return array<string, string> slug => nombre
     */
    public static function buscar(?string $texto, int $limite = 15): array
    {
        $slug = self::slug($texto);

        if ($slug === null) {
            return self::opciones();
        }

        $registradas = self::filtrar(self::opciones(), $slug, $limite);

        if ($registradas === []) {
            return self::filtrar(self::delEcuador(), $slug, $limite);
        }

        // Con el nombre completo, la ciudad exacta sale aunque se parezca a una registrada.
        return $registradas + array_intersect_key(self::delEcuador(), [$slug => true]);
    }

    /**
     * @param  array<string, string>  $ciudades
     * @return array<string, string>
     */
    private static function filtrar(array $ciudades, string $slug, int $limite): array
    {
        return collect($ciudades)
            ->filter(fn (string $nombre, string $clave): bool => str_contains("_{$clave}", "_{$slug}"))
            ->sortBy(fn (string $nombre, string $clave): string => (str_starts_with($clave, $slug) ? '0' : '1').$clave)
            ->take($limite)
            ->all();
    }

    /** @return array<string, string> slug => nombre */
    private static function delEcuador(): array
    {
        static $ciudades = null;

        return $ciudades ??= collect(config('ciudades.ecuador'))
            ->mapWithKeys(fn (string $ciudad): array => [self::slug($ciudad) => $ciudad])
            ->all();
    }
}
