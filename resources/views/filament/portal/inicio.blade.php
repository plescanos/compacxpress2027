<x-filament-panels::page>
    <style>
        .portal-accesos {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(min(100%, 20rem), 1fr));
            gap: 1rem;
        }

        .portal-acceso {
            display: flex;
            align-items: flex-start;
            gap: 1rem;
            padding: 1.5rem;
            border: 1px solid var(--gray-200);
            border-radius: 0.75rem;
            background-color: #fff;
        }

        a.portal-acceso:hover,
        a.portal-acceso:focus-visible {
            border-color: var(--primary-500);
            box-shadow: 0 4px 12px rgb(0 0 0 / 0.08);
        }

        .portal-acceso-icono {
            flex: none;
            width: 2.25rem;
            height: 2.25rem;
            color: var(--primary-600);
        }

        .portal-acceso-pendiente .portal-acceso-icono {
            color: var(--gray-400);
        }

        .portal-acceso-texto {
            display: grid;
            justify-items: start;
            gap: 0.375rem;
        }

        .portal-acceso-titulo {
            font-size: 1.125rem;
            font-weight: 600;
            color: var(--gray-950);
        }

        .portal-acceso-descripcion {
            font-size: 0.875rem;
            color: var(--gray-600);
        }

        .portal-ayuda {
            font-size: 0.875rem;
            color: var(--gray-600);
        }

        .dark .portal-ayuda {
            color: var(--gray-400);
        }

        .dark .portal-acceso {
            border-color: var(--gray-700);
            background-color: var(--gray-900);
        }

        .dark .portal-acceso-titulo {
            color: #fff;
        }

        .dark .portal-acceso-descripcion {
            color: var(--gray-400);
        }
    </style>

    <div class="portal-accesos">
        @foreach ($this->accesos() as $acceso)
            @php($etiqueta = $acceso['url'] ? 'a' : 'div')

            <{{ $etiqueta }}
                @if ($acceso['url']) href="{{ $acceso['url'] }}" @endif
                @class(['portal-acceso', 'portal-acceso-pendiente' => ! $acceso['url']])
            >
                <x-filament::icon :icon="$acceso['icono']" class="portal-acceso-icono" />

                <div class="portal-acceso-texto">
                    <span class="portal-acceso-titulo">{{ $acceso['titulo'] }}</span>
                    <span class="portal-acceso-descripcion">{{ $acceso['descripcion'] }}</span>

                    @unless ($acceso['url'])
                        <x-filament::badge color="gray">Próximamente</x-filament::badge>
                    @endunless
                </div>
            </{{ $etiqueta }}>
        @endforeach
    </div>

    <p class="portal-ayuda">
        Para cambiar su nombre, correo o contraseña, abra el menú de arriba a la derecha y entre a su perfil.
        Para cambiar los demás datos de su empresa, escriba a Compac.
    </p>
</x-filament-panels::page>
