{{-- Textos con símbolos dañados: cómo están, cómo quedan y los botones de DecideTextos. --}}
@use(App\Support\ReparadorTextos)

<div class="textos-danados">
    <style>
        .textos-danados { max-height: 32rem; margin-top: 0.5rem; overflow: auto; border: 1px solid var(--gray-200); border-radius: 0.75rem; background-color: #fff; font-size: 0.875rem; }
        .textos-danados table { width: 100%; border-collapse: collapse; }
        .textos-danados th { position: sticky; top: 0; background-color: var(--gray-50); text-align: start; font-weight: 600; }
        .textos-danados :is(th, td) { padding: 0.5rem 0.75rem; }
        .textos-danados td { overflow-wrap: anywhere; }
        .textos-danados tbody tr { border-top: 1px solid var(--gray-200); }
        .textos-danados .queda { font-weight: 600; color: var(--success-700); }
        .textos-danados .perdido { font-weight: 600; color: var(--danger-600); }
        .textos-danados .donde { color: var(--gray-500); font-size: 0.8125rem; }
        .textos-danados .botones { display: flex; flex-wrap: wrap; gap: 0.5rem; justify-content: flex-end; }
        .textos-danados:is(.dark *) { border-color: var(--gray-700); background-color: transparent; }
        .textos-danados:is(.dark *) th { background-color: var(--gray-800); }
        .textos-danados:is(.dark *) tbody tr { border-color: var(--gray-700); }
        .textos-danados:is(.dark *) .queda { color: var(--success-400); }
    </style>
    <table>
        <thead>
            <tr>
                <th scope="col">Dice</th>
                <th scope="col">Quedará</th>
                <th scope="col">Dónde</th>
                <th scope="col"><span class="fi-sr-only">Opciones</span></th>
            </tr>
        </thead>
        <tbody>
            @foreach ($textos as $texto)
                <tr wire:key="texto-{{ $texto['clave'] }}">
                    <td>{{ $texto['original'] }}</td>
                    @switch ($texto['estado'])
                        @case (ReparadorTextos::PERDIDO)
                            <td class="perdido">Faltan letras: escríbalo usted</td>
                            @break
                        @case (ReparadorTextos::IGUAL)
                            <td class="donde">Se deja como está</td>
                            @break
                        @default
                            <td class="queda">{{ $texto['reparado'] }}</td>
                    @endswitch
                    <td class="donde">{{ $texto['donde'] }}{{ $texto['veces'] > 1 ? ' y '.($texto['veces'] - 1).' más' : '' }}</td>
                    <td>
                        @if ($botones)
                            <div class="botones">
                                <x-filament::button size="sm" :color="$texto['estado'] === ReparadorTextos::PERDIDO ? 'primary' : 'gray'" wire:click="mountAction('escribirTexto', { clave: '{{ $texto['clave'] }}' })">
                                    {{ $texto['estado'] === ReparadorTextos::PERDIDO ? 'Escribir' : 'Cambiar' }}
                                </x-filament::button>
                                <x-filament::button size="sm" color="gray" wire:click="mountAction('dejarTexto', { clave: '{{ $texto['clave'] }}' })">
                                    {{ $texto['estado'] === ReparadorTextos::IGUAL ? 'Volver a la propuesta' : 'No reparar' }}
                                </x-filament::button>
                            </div>
                        @endif
                    </td>
                </tr>
            @endforeach
        </tbody>
    </table>
</div>
