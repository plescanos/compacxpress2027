<?php

namespace App\Filament\Resources\Skus\Pages\Concerns;

use App\Models\ReparacionTexto;
use App\Support\ReparadorTextos;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;

/** Botones de la vista filament.skus.textos: decidir cómo queda cada texto con símbolos dañados. */
trait DecideTextos
{
    /** @return list<array{clave: string, original: string, reparado: string, estado: string, donde: string, veces: int}> los que se muestran */
    abstract protected function textosPorDecidir(): array;

    /** Lo decidido vale desde ya: hay que volver a calcular lo que se muestra. */
    abstract protected function alDecidirTexto(): void;

    public function escribirTextoAction(): Action
    {
        return Action::make('escribirTexto')
            ->modalHeading('¿Cómo debe quedar?')
            ->modalDescription(fn (array $arguments): string => 'Ahora dice: '.($this->textoDanado($arguments)['original'] ?? ''))
            ->modalSubmitActionLabel('Usar este texto')
            ->fillForm(fn (array $arguments): array => ['reparado' => $this->textoDanado($arguments)['reparado'] ?? ''])
            ->schema([
                Textarea::make('reparado')
                    ->label('Texto correcto')
                    ->required()
                    ->rows(3)
                    ->maxLength(5000)
                    ->helperText('El sistema lo recordará: si vuelve a cargar un archivo con el texto dañado, quedará como lo escriba aquí.'),
            ])
            ->action(function (array $arguments, array $data): void {
                if (($texto = $this->textoDanado($arguments)) !== null) {
                    ReparacionTexto::decidir($texto['original'], trim($data['reparado']));
                    $this->alDecidirTexto();
                }
            });
    }

    /** Lo deja sin reparar o, si ya estaba así, vuelve a la propuesta. */
    public function dejarTextoAction(): Action
    {
        return Action::make('dejarTexto')
            ->action(function (array $arguments): void {
                if (($texto = $this->textoDanado($arguments)) === null) {
                    return;
                }

                $texto['estado'] === ReparadorTextos::IGUAL
                    ? ReparacionTexto::olvidar($texto['original'])
                    : ReparacionTexto::decidir($texto['original'], $texto['original']);
                $this->alDecidirTexto();
            });
    }

    /**
     * @param  array<string, mixed>  $arguments
     * @return ?array{clave: string, original: string, reparado: string, estado: string, donde: string, veces: int}
     */
    private function textoDanado(array $arguments): ?array
    {
        return array_find($this->textosPorDecidir(), fn (array $texto): bool => $texto['clave'] === ($arguments['clave'] ?? null));
    }
}
