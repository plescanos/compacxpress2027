@php
    $porId = $resultado['usaIdAntiguo'];
    $tarjetas = [
        [$resultado['porAgregar'], 'Se agregarán', null],
        [$resultado['yaEstaban'], 'Ya están en la lista', null],
        [$resultado['conFactor']['total'], 'Con factor de flete propio', null],
        [$resultado['noEncontrados']['total'], 'Sin SKU', 'peligro'],
        [$resultado['desactivados']['total'], 'Desactivados en el archivo', 'alerta'],
        [$resultado['skusInactivos']['total'], 'SKU inactivos', 'alerta'],
    ];
    $listas = [
        ['noEncontrados', 'Productos que no están en SKU', 'No se agregarán.', ['Fila', $porId ? 'id_p' : 'Código', 'Código en el archivo', 'Nombre en el archivo']],
        ['desactivados', 'Desactivados en el archivo', 'Su columna "activo" está en 0 o vacía, así que no se agregarán. Si alguno debe ir, agréguelo a mano en la lista.', ['Fila', 'Código', 'Nombre']],
        ['skusInactivos', 'SKU inactivos', 'Se agregarán, pero los clientes no los verán hasta que active el SKU.', ['Fila', 'Código', 'Nombre']],
        ['conFactor', 'Con factor de flete propio', 'En esta lista usarán este factor en lugar del que tiene su SKU: 0 no paga flete y 1 paga el normal.', ['Fila', 'Código', 'Nombre', 'Factor']],
    ];
@endphp

<div class="carga-skus">
    @include('filament.estilos-carga')

    <div class="carga-tarjetas">
        @foreach ($tarjetas as [$cantidad, $titulo, $tono])
            <div @class(['carga-tarjeta', $tono => $tono && $cantidad > 0])>
                <strong>{{ $cantidad }}</strong>
                {{ $titulo }}
            </div>
        @endforeach
    </div>

    @if ($resultado['noEncontrados']['total'] > 0)
        <div class="carga-destacado">
            <h3>Qué hacer con los que no tienen SKU</h3>
            @if ($porId)
                <p>Ningún SKU tiene ese id_p ni ese código. Si el SKU existe con otro código, agréguelo a mano en la lista; si no existe, créelo primero. Si aquí salen casi todos, suba antes las columnas id y sku de la tabla antigua productos en SKU, botón "Cargar SKU", y vuelva a revisar este archivo.</p>
            @else
                <p>Revise que el código esté bien escrito. Si el SKU no existe, créelo primero y vuelva a revisar este archivo.</p>
            @endif
        </div>
    @endif

    @foreach ($listas as [$clave, $titulo, $ayuda, $columnas])
        @if ($resultado[$clave]['total'] > 0)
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
                                    @foreach ($fila as $celda)
                                        <td>{{ $celda }}</td>
                                    @endforeach
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                @if ($resultado[$clave]['total'] > count($resultado[$clave]['filas']))
                    <p>Se muestran los primeros {{ count($resultado[$clave]['filas']) }}.</p>
                @endif
            </div>
        @endif
    @endforeach
</div>
