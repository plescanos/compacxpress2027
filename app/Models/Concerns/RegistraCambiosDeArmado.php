<?php

namespace App\Models\Concerns;

use App\Models\CambioArmado;

/** Anota en el historial cada cambio de los datos que devuelve datosDeHistorial(). */
trait RegistraCambiosDeArmado
{
    private bool $sinAnotar = false;

    protected static function bootRegistraCambiosDeArmado(): void
    {
        static::created(fn (self $registro) => $registro->anotarCambio('creado', [], $registro->datosAlCrear()));
        static::deleted(fn (self $registro) => $registro->anotarCambio('borrado', $registro->datosDeHistorial(), []));
        // Como estaba en la base antes de guardar; en este evento todavía no se ha reemplazado.
        static::updated(fn (self $registro) => $registro->anotarCambio(
            'cambiado',
            (new static)->setRawAttributes($registro->getRawOriginal())->datosDeHistorial(),
            $registro->datosDeHistorial(),
        ));
    }

    /** Para un guardado de varios pasos, que se anota una sola vez al final. */
    protected function sinAnotar(callable $guardar): mixed
    {
        $this->sinAnotar = true;

        try {
            return $guardar();
        } finally {
            $this->sinAnotar = false;
        }
    }

    /**
     * @param  array<string, ?string>  $antes
     * @param  array<string, ?string>  $despues
     */
    private function anotarCambio(string $accion, array $antes, array $despues): void
    {
        if ($this->sinAnotar) {
            return;
        }

        [$tipo, $referencia] = $this->referenciaDeHistorial();

        CambioArmado::anotar($tipo, $referencia, $accion, $antes, $despues);
    }

    /** @return array<string, ?string> dato => valor, como se leen en pantalla */
    abstract public function datosDeHistorial(): array;

    /** @return array<string, ?string> lo que se anota cuando es nuevo */
    protected function datosAlCrear(): array
    {
        return $this->datosDeHistorial();
    }

    /** @return array{0: string, 1: string} tipo y con qué se le reconoce */
    abstract protected function referenciaDeHistorial(): array;
}
