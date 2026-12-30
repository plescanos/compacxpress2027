<?php

namespace App\Models;

use App\Enums\ClientType;
use App\Enums\UserStatus;
use App\Enums\UserType;
use App\Support\Access;
use App\Support\Ciudad;
use App\Support\Codigo;
use Database\Factories\UserFactory;
use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Spatie\Permission\Traits\HasRoles;

#[Fillable(['name', 'email', 'password', 'tipo_usuario', 'tipo_cliente', 'status', 'phone', 'ciudad', 'codigo', 'legacy_id'])]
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

    /** Código del personal. El de un cliente está en su registro de `clientes`. */
    protected function codigo(): Attribute
    {
        return Attribute::set(fn (?string $value): ?string => Codigo::normalizar($value));
    }

    /** Se guarda como slug ("santo_domingo"); para mostrarla, Ciudad::nombre(). */
    protected function ciudad(): Attribute
    {
        return Attribute::set(fn (?string $value): ?string => Ciudad::slug($value));
    }

    /** Datos comerciales, solo para usuarios de tipo cliente. */
    public function cliente(): HasOne
    {
        return $this->hasOne(Cliente::class);
    }

    public function isActive(): bool
    {
        return $this->status === UserStatus::Activo;
    }

    public function isSuperusuario(): bool
    {
        return $this->tipo_usuario === UserType::Superusuario;
    }

    public function isIt(): bool
    {
        return $this->hasRole(Access::ROLE_IT);
    }

    /** Cargo para mostrar: sus roles o, si no tiene ninguno, el tipo de usuario. */
    public function cargo(): string
    {
        return $this->roles->map(fn (Role $rol): string => $rol->etiqueta ?: $rol->name)->join(', ') ?: $this->tipo_usuario->getLabel();
    }

    /** Datos por confirmar y avisos técnicos: solo los ve quien tiene el rol IT, ni siquiera un superusuario sin él. */
    public static function veAvisosDeIt(): bool
    {
        return auth()->user()?->isIt() ?? false;
    }

    /**
     * Puede cambiar el rol IT, asignarlo y editar a quien lo tiene: solo alguien de IT.
     * Si no queda ningún usuario de IT activo, un superusuario puede nombrar al primero.
     */
    public function canManageIt(): bool
    {
        return $this->isIt() || ($this->isSuperusuario() && ! self::hasActiveIt());
    }

    private static function hasActiveIt(): bool
    {
        return self::query()
            ->active()
            ->where('tipo_usuario', '!=', UserType::Cliente)
            ->whereHas('roles', fn (Builder $query): Builder => $query->where('name', Access::ROLE_IT))
            ->exists();
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('status', UserStatus::Activo);
    }

    protected static function booted(): void
    {
        // Todo usuario de tipo cliente aparece en Clientes, se cree donde se cree.
        static::saved(function (User $user): void {
            $esCliente = ($user->tipo_usuario ?? UserType::Cliente) === UserType::Cliente;

            if ($esCliente && ($user->wasRecentlyCreated || $user->wasChanged('tipo_usuario'))) {
                $user->cliente()->firstOrCreate();
            }
        });
    }
}
