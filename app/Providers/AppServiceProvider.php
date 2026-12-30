<?php

namespace App\Providers;

use App\Models\Armado;
use App\Models\Categoria;
use App\Models\Componente;
use App\Models\Presentacion;
use App\Models\TipoComponente;
use App\Models\User;
use App\Policies\CatalogoPolicy;
use App\Policies\ComponentePolicy;
use App\Support\Access;
use Filament\Support\Facades\FilamentView;
use Filament\View\PanelsRenderHook;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // El superusuario tiene todos los permisos del catálogo aunque se editen los roles,
        // para que nadie quede fuera del sistema. Las policies (p. ej. no borrar) siguen aplicando.
        Gate::before(fn (User $user, string $ability): ?bool => $user->isSuperusuario() && isset(Access::PERMISSIONS[$ability])
            ? true
            : null);

        Gate::policy(Armado::class, CatalogoPolicy::class);
        Gate::policy(Categoria::class, CatalogoPolicy::class);
        Gate::policy(Presentacion::class, CatalogoPolicy::class);
        Gate::policy(Componente::class, ComponentePolicy::class);
        Gate::policy(TipoComponente::class, ComponentePolicy::class);

        // Botones de los formularios (Guardar, Regresar...) siempre visibles en una barra inferior,
        // en todos los módulos y en los dos paneles.
        FilamentView::registerRenderHook(
            PanelsRenderHook::STYLES_AFTER,
            fn (): View => view('filament.form-actions-bar'),
        );
    }
}
