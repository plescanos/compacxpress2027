<?php

namespace App\Models;

use App\Enums\ClientType;
use App\Enums\UserStatus;
use App\Enums\UserType;
use App\Support\Ciudad;
use Database\Factories\UserFactory;
use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Spatie\Permission\Traits\HasRoles;

#[Fillable(['name', 'email', 'password', 'tipo_usuario', 'tipo_cliente', 'status', 'phone', 'ciudad', 'legacy_id'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable implements FilamentUser
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, HasRoles, Notifiable;

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'last_login_at' => 'datetime',
            'password' => 'hashed',
            'tipo_usuario' => UserType::class,
            'status' => UserStatus::class,
            'tipo_cliente' => ClientType::class,
        ];
    }

    /**
     * Control de acceso a los paneles, siempre en el servidor:
     * - admin:  usuarios de empresa y superusuarios activos.
     * - portal: clientes activos.
     */
    public function canAccessPanel(Panel $panel): bool
    {
        if (! $this->isActive()) {
            return false;
        }

        return match ($panel->getId()) {
            'admin' => $this->tipo_usuario->isStaff(),
            'portal' => $this->tipo_usuario === UserType::Cliente,
            default => false,
        };
    }

    public function isActive(): bool
    {
        return $this->status === UserStatus::Activo;
    }

    public function isSuperusuario(): bool
    {
        return $this->tipo_usuario === UserType::Superusuario;
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('status', UserStatus::Activo);
    }

    protected static function booted(): void
    {
        // Normaliza la ciudad y la empareja por slug con las ya registradas.
        static::saving(function (User $user): void {
            if ($user->isDirty('ciudad')) {
                $user->ciudad = Ciudad::resolver($user->ciudad);
                $user->ciudad_slug = Ciudad::slug($user->ciudad);
            }
        });
    }
}
