@php
    $totales = $resultado['totales'] ?? [];
    $tarjetas = [
        ['actualizados', $guardado ? 'Actualizados' : 'Por actualizar', null],
        ['sin_cambios', 'Sin cambios', null],
        ['con_error', 'Con error', 'peligro'],
    ];
    $listas = [
        ['errores', $guardado ? 'Estas filas no se guardaron' : 'Estas filas no se guardarán', 'Corríjalas en su archivo y vuelva a subirlo. Las demás filas sí se guardan.', ['Fila', 'Cliente', 'Qué corregir']],
        ['cambios', $guardado ? 'Datos que cambiaron' : 'Datos que cambiarán', 'Si cambia el correo, el cliente entrará al portal con el nuevo.', ['Fila', 'Cliente', 'Dato', 'Antes', 'Después']],
        ['avisos', 'Observaciones', 'Estas filas sí se guardan, pero conviene revisarlas.', ['Fila', 'Cliente', 'Observación']],
    ];
@endphp

<div class="carga-skus">
    @include('filament.estilos-carga')

    <div class="carga-tarjetas">
        @foreach ($tarjetas as [$clave, $titulo, $tono])
            <div @class(['carga-tarjeta', $tono => $tono && ($totales[$clave] ?? 0) > 0])>
                <strong>{{ $totales[$clave] ?? 0 }}</strong>
                {{ $titulo }}
            </div>
        @endforeach
    </div>

    @if (filled($resultado['ignoradas'] ?? null))
        <p>Estas columnas no se usan y se ignoran: {{ implode(', ', $resultado['ignoradas']) }}. Si alguna debía cambiar un dato, póngale el mismo nombre que tiene en el respaldo.</p>
    @endif

    @foreach ($listas as [$clave, $titulo, $ayuda, $columnas])
        @if (($resultado[$clave]['total'] ?? 0) > 0)
            <div @class(['carga-destacado peligro' => $clave === 'errores'])>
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
                                    @foreach ($fila as $celda)
                                        <td>{{ $celda }}</td>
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
</div>
