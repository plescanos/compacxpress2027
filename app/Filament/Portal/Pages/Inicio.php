<?php

namespace App\Filament\Portal\Pages;

use Filament\Pages\Dashboard;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Facades\Auth;

/** Portada del portal: los accesos del cliente. */
class Inicio extends Dashboard
{
    protected static ?string $navigationLabel = 'Inicio';

    protected string $view = 'filament.portal.inicio';

    public function getTitle(): string|Htmlable
    {
        return 'Inicio';
    }

    public function getHeading(): string|Htmlable
    {
        $user = Auth::user();

        return 'Hola, '.($user->cliente?->nombre() ?? $user->name);
    }

    public function getSubheading(): string|Htmlable|null
    {
        return '¿Qué necesita hacer hoy?';
    }

    /**
     * Al construir un módulo se pone aquí su `url`; mientras sea null se muestra "Próximamente".
     *
     * @return list<array{titulo: string, descripcion: string, icono: Heroicon, url: ?string}>
     */
    public function accesos(): array
    {
        $precios = PreciosAlConsumidor::canAccess() ? [[
            'titulo' => 'Lista de precios',
            'descripcion' => 'Consulte cuánto cuesta un producto para sus clientes.',
            'icono' => Heroicon::OutlinedCurrencyDollar,
            'url' => PreciosAlConsumidor::getUrl(),
        ]] : [];

        return [
            ...$precios,
            [
                'titulo' => 'Nueva orden',
                'descripcion' => 'Arme su pedido y envíelo a Compac.',
                'icono' => Heroicon::OutlinedShoppingCart,
                'url' => null,
            ],
            [
                'titulo' => 'Mis órdenes',
                'descripcion' => 'Revise sus pedidos y en qué etapa están.',
                'icono' => Heroicon::OutlinedClipboardDocumentList,
                'url' => null,
            ],
            [
                'titulo' => 'Videos',
                'descripcion' => 'Vea los videos de Compac para clientes.',
                'icono' => Heroicon::OutlinedPlayCircle,
                'url' => null,
            ],
            [
                'titulo' => 'Documentos',
                'descripcion' => 'Descargue fichas, catálogos y otros archivos.',
                'icono' => Heroicon::OutlinedDocumentText,
                'url' => null,
            ],
        ];
    }
}
