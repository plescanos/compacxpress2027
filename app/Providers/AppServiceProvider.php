<?php

namespace App\Providers;

use App\Models\User;
use App\Support\Access;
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
    }
}
