<?php

namespace App\Support;

use App\Models\ReparacionTexto;
use Illuminate\Support\Str;

/**
 * Repara textos dañados según TextoDanado y lo que ya se decidió de cada uno, y anota los que encontró para mostrarlos.
 *
 * @phpstan-type Encontrado array{clave: string, original: string, reparado: string, estado: string, donde: string, veces: int}
 */
final class ReparadorTextos
{
    /** Se repara solo, con lo que propone TextoDanado. */
    public const AUTOMATICO = 'automatico';

    /** Alguien escribió cómo queda. */
    public const ESCRITO = 'escrito';

    /** Alguien decidió no repararlo. */
    public const IGUAL = 'igual';

    /** Tiene letras perdidas y nadie ha dicho cuáles son. */
    public const PERDIDO = 'perdido';

    /** @var array<string, Encontrado> */
    private array $encontrados = [];

    /** @var array<string, string>|null clave => texto decidido */
    private ?array $decididos = null;

    /** Texto como debe quedar. Lo dañado se anota junto con dónde estaba. */
    public function texto(string $texto, string $donde, bool $esNombreDeSku = false): string
    {
        [$reparado, $estado] = $this->evaluar($texto);
        $reparado = $esNombreDeSku ? Mayusculas::texto($reparado) : $reparado;

        if ($estado !== null) {
            $clave = ReparacionTexto::clave($texto);
            $this->encontrados[$clave] ??= ['clave' => $clave, 'original' => $texto, 'reparado' => $reparado, 'estado' => $estado, 'donde' => $donde, 'veces' => 0];
            $this->encontrados[$clave]['veces']++;
        }

        return $reparado;
    }

    /** Lo mismo, sin anotarlo. */
    public function resolver(string $texto): string
    {
        return $this->evaluar($texto)[0];
    }

    /**
     * @param  array<string, mixed>  $fila
     * @param  list<string>  $columnas  las que tienen texto
     * @return array<string, mixed>
     */
    public function fila(array $fila, array $columnas, string $donde): array
    {
        foreach ($columnas as $columna) {
            if (is_string($fila[$columna] ?? null)) {
                $fila[$columna] = $this->texto(trim($fila[$columna]), $donde, in_array($columna, ['nombre', 'nombre_sku'], true));
            }
        }

        return $fila;
    }

    /** Si el texto, ya reparado, viene de uno con letras perdidas sin resolver. */
    public function estaPerdido(string $reparado): bool
    {
        foreach ($this->encontrados as $encontrado) {
            if ($encontrado['estado'] === self::PERDIDO && Str::squish($encontrado['reparado']) === Str::squish($reparado)) {
                return true;
            }
        }

        return false;
    }

    /** @return list<Encontrado> primero los que alguien debe escribir */
    public function encontrados(): array
    {
        $lista = array_values($this->encontrados);
        usort($lista, fn (array $a, array $b): int => ($b['estado'] === self::PERDIDO) <=> ($a['estado'] === self::PERDIDO));

        return $lista;
    }

    /** @return array{0: string, 1: ?string} cómo queda y su estado; null si no está dañado */
    private function evaluar(string $texto): array
    {
        // Sin letras fuera del inglés ni signos de pregunta no hay nada dañado: es lo más común.
        if (preg_match('/[^\x00-\x7F]|\?/', $texto) !== 1) {
            return [$texto, null];
        }

        $this->decididos ??= ReparacionTexto::query()->pluck('reparado', 'clave')->all();
        $decidido = $this->decididos[ReparacionTexto::clave($texto)] ?? null;

        if ($decidido !== null) {
            return [$decidido, $decidido === $texto ? self::IGUAL : self::ESCRITO];
        }

        $reparado = TextoDanado::reparar($texto);

        return [$reparado, match (true) {
            TextoDanado::tienePerdidas($reparado) => self::PERDIDO,
            $reparado !== $texto => self::AUTOMATICO,
            default => null,
        }];
    }
}
