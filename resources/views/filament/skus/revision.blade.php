@php
    use App\Filament\Resources\Skus\Tables\SkusTable;
    use App\Support\Diferencial;

    $totales = $resultado['totales'] ?? [];
    $tarjetas = [
        ['nuevos', 'Nuevos', null],
        ['actualizados', 'Actualizados', null],
        ['sin_cambios', 'Sin cambios', null],
        ['con_error', 'Con error', 'peligro'],
        ['codigos_repetidos', 'Códigos repetidos', 'peligro'],
        ['nombres_repetidos', 'Nombres repetidos', 'peligro'],
        ['sin_precio', 'Sin precio', 'alerta'],
        ['sin_peso', 'Sin volumen', 'alerta'],
    ];
    $repetidos = ['codigosPorCorregir', 'cambiosDeNombre', 'nombresRepetidos'];
    $acciones = ['codigosPorCorregir' => $this->corregirCodigoAction, 'cambiosDeNombre' => $this->corregirCodigoAction, 'nombresRepetidos' => $this->agregarDiferencialAction];
    $listas = [
        ['codigosPorCorregir', $cargado ? 'Códigos repetidos o faltantes: no se guardaron' : 'Códigos repetidos o faltantes', $cargado ? 'Corríjalos en su archivo y vuelva a subirlo.' : 'Estas filas no se guardarán hasta que cambie su código. Puede hacerlo aquí mismo, sin volver a subir el archivo.', ['Fila', 'Código', 'Qué corregir']],
        ['errores', $cargado ? 'Estas filas no se guardaron' : 'Estas filas no se guardarán', 'Corríjalas en su archivo y vuelva a subirlo. Las demás filas sí se guardan.', ['Fila', 'Código', 'Qué corregir']],
        ['cambiosDeNombre', 'Códigos que ya existen con otro nombre', $cargado ? 'Se actualizó el SKU que ya tenía ese código. Si era otro, corrija su nombre y cargue el nuevo con un código distinto.' : 'Se actualizará el SKU que ya tiene ese código. Si en su archivo es otro SKU, cámbiele el código.', ['Fila', 'Código', 'Nombre actual', 'Nombre en el archivo']],
        ['nombresRepetidos', $cargado ? 'Nombres repetidos sin diferencial: no se guardaron' : 'Nombres repetidos sin diferencial', 'Se llaman igual que otro SKU y nada los distingue. '.($cargado ? 'Corríjalos en su archivo y vuelva a subirlo.' : 'No se guardarán hasta que cambie el nombre o agregue un diferencial: '.Diferencial::LISTA.'. Puede hacerlo aquí mismo.'), ['Fila', 'Código', 'Nombre', 'Igual a']],
        ['cambiosDePrecio', $cargado ? 'Cambiaron de precio' : 'Cambiarán de precio', 'PVP, con IVA incluido.', ['Fila', 'Código', 'Antes', 'Después']],
        ['avisos', 'Observaciones', 'Estas filas sí se guardan, pero conviene revisarlas.', ['Fila', 'Código', 'Observación']],
        ['volumenesPorRevisar', 'Volumen por revisar', 'Solo lo ve IT. Después puede encontrarlos en la lista de SKU, con el filtro "Volumen por revisar".', ['Fila', 'Código', 'Observación']],
    ];
@endphp

<div class="carga-skus">
    <style>
        .carga-skus { display: grid; gap: 1.5rem; font-size: 0.875rem; color: var(--gray-700); }
        .carga-tarjetas { display: grid; grid-template-columns: repeat(auto-fit, minmax(8rem, 1fr)); gap: 0.75rem; }
        .carga-tarjeta { padding: 0.75rem 1rem; border: 1px solid var(--gray-200); border-radius: 0.75rem; }
        .carga-tarjeta strong { display: block; font-size: 1.5rem; line-height: 2rem; color: var(--gray-950); }
        .carga-tarjeta.peligro strong { color: var(--danger-600); }
        .carga-tarjeta.alerta strong { color: var(--warning-600); }
        .carga-skus h3 { font-weight: 600; color: var(--gray-950); }
        .carga-destacado { padding: 1rem; border: 2px solid var(--warning-500); border-radius: 0.75rem; background-color: var(--warning-50); }
        .carga-destacado.peligro { border-color: var(--danger-500); background-color: var(--danger-50); }
        .carga-destacado .carga-tabla { background-color: #fff; }
        .carga-destacado:is(.dark *), .carga-destacado:is(.dark *) .carga-tabla { background-color: transparent; }
        .carga-acciones { white-space: nowrap; text-align: end; }
        .carga-tabla { max-height: 22rem; margin-top: 0.5rem; overflow: auto; border: 1px solid var(--gray-200); border-radius: 0.75rem; }
        .carga-tabla table { width: 100%; border-collapse: collapse; }
        .carga-tabla th { position: sticky; top: 0; background-color: var(--gray-50); text-align: start; font-weight: 600; }
        .carga-tabla :is(th, td) { padding: 0.5rem 0.75rem; }
        .carga-tabla tbody tr { border-top: 1px solid var(--gray-200); }
        .dark .carga-skus, .carga-skus:is(.dark *) { color: var(--gray-300); }
        .carga-skus:is(.dark *) :is(h3, .carga-tarjeta strong) { color: #fff; }
        .carga-skus:is(.dark *) :is(.carga-tarjeta, .carga-tabla, tbody tr) { border-color: var(--gray-700); }
        .carga-skus:is(.dark *) th { background-color: var(--gray-800); }
    </style>

    <div class="carga-tarjetas">
        @foreach ($tarjetas as [$clave, $titulo, $tono])
            <div @class(['carga-tarjeta', $tono => $tono && ($totales[$clave] ?? 0) > 0])>
                <strong>{{ $totales[$clave] ?? 0 }}</strong>
                {{ $titulo }}
            </div>
        @endforeach
    </div>

    @if (filled($resultado['textos'] ?? null))
        <div class="carga-destacado">
            <h3>{{ $cargado ? 'Textos con símbolos dañados' : '¿Reparamos estos textos?' }} ({{ count($resultado['textos']) }})</h3>
            <p>{{ $cargado ? 'Se guardaron como dice la columna "Quedará".' : 'Su archivo trae símbolos dañados. Al cargar se guardarán como dice la columna "Quedará". Si alguno no está bien, cámbielo o elija "No reparar". Si un SKU ya guardado tiene bien un texto al que aquí le faltan letras, conserva el suyo.' }}</p>
            @include('filament.skus.textos', ['textos' => $resultado['textos'], 'botones' => ! $cargado])
        </div>
    @endif

    @if (($totales['sin_precio'] ?? 0) > 0)
        <p>Los SKU sin precio se guardan, pero no se podrán vender hasta que lo tengan. Puede ponerlo en cada uno o cargar un archivo con las columnas codigo y pvp (con IVA incluido).</p>
    @endif

    @if (($totales['sin_peso'] ?? 0) > 0)
        <p>A los SKU sin volumen no se les podrá calcular el flete. Después puede encontrarlos en la lista con el filtro "Solo los que no tienen volumen".</p>
    @endif

    @if (filled($resultado['tablasQueFaltan'] ?? null))
        <div>
            <h3>Faltan tablas del extranet antiguo</h3>
            <p>Sin ellas, esos datos no se cargan. Súbalas junto con la de productos:</p>
            <ul>
                @foreach ($resultado['tablasQueFaltan'] as $tabla => $cantidad)
                    <li>• <strong>{{ $tabla }}</strong>: la necesitan {{ $cantidad }} SKU.</li>
                @endforeach
            </ul>
        </div>
    @endif

    @foreach ($listas as [$clave, $titulo, $ayuda, $columnas])
        @if (($resultado[$clave]['total'] ?? 0) > 0)
            <div @class(['carga-destacado' => in_array($clave, $repetidos, true), 'peligro' => $clave !== 'cambiosDeNombre'])>
                <h3>{{ $titulo }} ({{ $resultado[$clave]['total'] }})</h3>
                <p>{{ $ayuda }}</p>
                <div class="carga-tabla">
                    <table>
                        <thead>
                            <tr>
                                @foreach ($columnas as $columna)
                                    <th scope="col">{{ $columna }}</th>
                                @endforeach
                                @if (in_array($clave, $repetidos, true))
                                    <th scope="col"></th>
                                @endif
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($resultado[$clave]['filas'] as $fila)
                                <tr>
                                    @foreach ($fila as $posicion => $celda)
                                        <td>{{ $clave === 'cambiosDePrecio' && $posicion > 1 ? SkusTable::dinero((float) $celda) : $celda }}</td>
                                    @endforeach
                                    @if (in_array($clave, $repetidos, true))
                                        <td class="carga-acciones">
                                            @unless ($cargado)
                                                {{ $acciones[$clave](['fila' => $fila[0]]) }}
                                            @endunless
                                            @if (isset($resultado['enlaces'][$fila[0]]))
                                                <x-filament::button tag="a" size="sm" color="gray" :href="$resultado['enlaces'][$fila[0]]" target="_blank">Editar el que ya existe</x-filament::button>
                                            @endif
                                        </td>
                                    @endif
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                @if ($resultado[$clave]['total'] > count($resultado[$clave]['filas']))
                    <p>Se muestran las primeras {{ count($resultado[$clave]['filas']) }}.</p>
                @endif
            </div>
        @endif
    @endforeach

    @if (filled($resultado['etiquetadas'] ?? null))
        <div>
            <h3>Subcategorías que pasan a etiquetas</h3>
            <p>
                @foreach ($resultado['etiquetadas'] as $etiqueta => $cantidad)
                    {{ $etiqueta }} ({{ $cantidad }} SKU){{ $loop->last ? '.' : ',' }}
                @endforeach
            </p>
        </div>
    @endif
</div>
