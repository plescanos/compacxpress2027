<?php

namespace App\Filament\Resources\Skus\Pages;

use App\Filament\Forms\Aviso;
use App\Filament\Resources\Skus\Pages\Concerns\DecideTextos;
use App\Filament\Resources\Skus\SkuResource;
use App\Models\User;
use App\Support\ReparacionSkus;
use App\Support\ReparadorTextos;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Livewire\Attributes\Locked;

/** Repara de una vez los símbolos dañados que ya están guardados en los SKU. Solo para IT. */
class RepararTextos extends Page
{
    use DecideTextos;

    protected static string $resource = SkuResource::class;

    protected static ?string $title = 'Reparar textos';

    protected static ?string $breadcrumb = 'Reparar textos';

    /** @var list<array{clave: string, original: string, reparado: string, estado: string, donde: string, veces: int}> */
    #[Locked]
    public array $textos = [];

    /** @var list<array{0: string, 1: string, 2: string}> SKU que conservaron su nombre porque quedaría igual al de otro */
    #[Locked]
    public array $choques = [];

    public static function canAccess(array $parameters = []): bool
    {
        return parent::canAccess($parameters) && User::veAvisosDeIt();
    }

    public function mount(): void
    {
        $this->alDecidirTexto();
    }

    public function getSubheading(): string
    {
        return 'Textos guardados con símbolos dañados, como "limÃ³n" en lugar de "limón". Nada cambia hasta que presione "Reparar". Solo lo ve IT.';
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Form::make([
                Aviso::make('No hay textos por reparar')
                    ->key('avisoNada')
                    ->success()
                    ->description('Si vuelve a cargar un archivo con símbolos dañados, el sistema los repara en la revisión.')
                    ->visible(fn (): bool => $this->textos === []),
                Aviso::make(fn (): string => count($this->choques).' SKU conservan su nombre dañado')
                    ->key('avisoChoques')
                    ->danger()
                    ->description(fn (): string => 'Reparados quedarían iguales a otro SKU y nada los distingue. Edítelos y agregue un diferencial: '
                        .collect($this->choques)->map(fn (array $choque): string => "{$choque[0]} (\"{$choque[1]}\", igual a {$choque[2]})")->implode('; ').'.')
                    ->visible(fn (): bool => $this->choques !== []),
                Section::make(fn (): string => 'Revise cómo quedará cada uno ('.count($this->textos).')')
                    ->description('Si está de acuerdo con todos, presione "Reparar" abajo. Si alguno no está bien, cámbielo o elija "No reparar". Los que perdieron letras no se tocan hasta que usted los escriba.')
                    ->visible(fn (): bool => $this->textos !== [])
                    ->schema([
                        View::make('filament.skus.textos')->viewData(fn (): array => ['textos' => $this->textos, 'botones' => true]),
                    ]),
            ])
                ->id('form')
                ->footer([
                    Actions::make([
                        Action::make('reparar')
                            ->label(fn (): string => 'Reparar '.$this->porReparar().($this->porReparar() === 1 ? ' texto' : ' textos'))
                            ->visible(fn (): bool => $this->porReparar() > 0)
                            ->requiresConfirmation()
                            ->modalHeading('¿Reparar los textos?')
                            ->modalDescription('Se guardarán como aparecen en la columna "Quedará".')
                            ->modalSubmitActionLabel('Sí, reparar')
                            ->action(fn () => $this->reparar()),
                        Action::make('back')
                            ->label('Regresar')
                            ->color('gray')
                            ->url(SkuResource::getUrl()),
                    ])->key('botones'),
                ]),
        ]);
    }

    protected function textosPorDecidir(): array
    {
        return $this->textos;
    }

    protected function alDecidirTexto(): void
    {
        abort_unless(static::canAccess(), 403);
        $this->textos = ReparacionSkus::buscar()->encontrados();
    }

    private function reparar(): void
    {
        abort_unless(static::canAccess(), 403);
        $cantidad = $this->porReparar();
        $this->choques = ReparacionSkus::aplicar()->choques;
        $this->alDecidirTexto();

        Notification::make()->success()->title('Textos reparados')
            ->body(($cantidad - $this->porReparar())." de {$cantidad} quedaron corregidos.")
            ->send();
    }

    private function porReparar(): int
    {
        return count(array_filter($this->textos, fn (array $texto): bool => in_array($texto['estado'], [ReparadorTextos::AUTOMATICO, ReparadorTextos::ESCRITO], true)));
    }
}
