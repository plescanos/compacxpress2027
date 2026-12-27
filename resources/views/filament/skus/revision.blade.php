@php
    use App\Filament\Resources\Skus\Tables\SkusTable;

    $totales = $resultado['totales'] ?? [];
    $tarjetas = [
        ['nuevos', 'Nuevos', null],
        ['actualizados', 'Actualizados', null],
        ['sin_cambios', 'Sin cambios', null],
        ['con_error', 'Con error', 'peligro'],
        ['sin_precio', 'Sin precio', 'alerta'],
        ['sin_peso', 'Sin volumen', 'alerta'],
    ];
    $listas = [
        ['errores', $cargado ? 'Estas filas no se guardaron' : 'Estas filas no se guardarán', 'Corríjalas en su archivo y vuelva a subirlo. Las demás filas sí se guardan.', ['Fila', 'Código', 'Qué corregir']],
        ['cambiosDePrecio', $cargado ? 'Cambiaron de precio' : 'Cambiarán de precio', 'Precio sin IVA.', ['Fila', 'Código', 'Antes', 'Después']],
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

    @if (($totales['sin_precio'] ?? 0) > 0)
        <p>Los SKU sin precio se guardan, pero no se podrán vender hasta que lo tengan. Puede ponerlo en cada uno o cargar un archivo con las columnas codigo y precio_base.</p>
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
            <div>
                <h3>{{ $titulo }} ({{ $resultado[$clave]['total'] }})</h3>
                <p>{{ $ayuda }}</p>
                <div class="carga-tabla">
                    <table>
                        <thead>
                            <tr>
                                @foreach ($columnas as $columna)
                                    <th scope="col">{{ $columna }}</th>
                                @endforeach
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($resultado[$clave]['filas'] as $fila)
                                <tr>
                                    @foreach ($fila as $posicion => $celda)
                                        <td>{{ $clave === 'cambiosDePrecio' && $posicion > 1 ? SkusTable::dinero((float) $celda) : $celda }}</td>
                                    @endforeach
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
