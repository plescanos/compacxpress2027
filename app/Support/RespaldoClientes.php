<?php

namespace App\Support;

use App\Enums\UserStatus;
use App\Models\Cliente;
use Illuminate\Database\Eloquent\Builder;
use InvalidArgumentException;
use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\CSV\Options as OpcionesCsv;
use OpenSpout\Writer\CSV\Writer as EscritorCsv;
use OpenSpout\Writer\XLSX\Options as OpcionesExcel;
use OpenSpout\Writer\XLSX\Writer as EscritorExcel;

/**
 * Todos los clientes en un archivo que se puede modificar y volver a subir (ver ActualizacionClientes).
 * No incluye contraseñas.
 */
final class RespaldoClientes
{
    /** Identifica al cliente aunque se le cambie el código. No se llama "id" para no confundirlo con el del extranet antiguo. */
    public const ID = 'id_cliente';

    /** @var array<string, string> columna del archivo => nombre para mostrar */
    public const COLUMNAS = [
        'codigo' => 'Código',
        'nombre_comercial' => 'Nombre comercial',
        'tipo_cliente' => 'Tipo de cliente',
        'ruc' => 'RUC',
        'asesor' => 'Asesor',
        'telefono' => 'Teléfono',
        'ciudad' => 'Ciudad',
        'direccion' => 'Dirección',
        'referencia' => 'Referencia',
        'contacto' => 'Nombre del contacto',
        'celular' => 'Celular',
        'correo' => 'Correo',
        'estado' => 'Estado',
        'orden_minima' => 'Orden mínima',
        'cupo_mensual' => 'Cupo mensual',
        'flete_por_kilo' => 'Flete por kilo',
        'limite_credito' => 'Límite de crédito',
        'plazo_pago_dias' => 'Plazo de pago (días)',
        'notas' => 'Notas internas',
    ];

    /** @var array<string, int> columnas numéricas => decimales */
    public const NUMEROS = ['orden_minima' => 0, 'cupo_mensual' => 0, 'flete_por_kilo' => 3, 'limite_credito' => 2, 'plazo_pago_dias' => 0];

    /** @return Builder<Cliente> */
    public static function clientes(): Builder
    {
        return Cliente::query()->vigentes()->with(['user', 'asesor'])->orderBy('id');
    }

    /** Valor de una columna del archivo, como se descarga y como se compara al actualizar. */
    public static function valor(Cliente $cliente, string $columna): string|int|float|null
    {
        return match ($columna) {
            'tipo_cliente' => $cliente->user->tipo_cliente?->value,
            'asesor' => $cliente->asesor?->name,
            'ciudad' => Ciudad::nombre($cliente->user->ciudad),
            'contacto' => $cliente->user->name,
            'celular' => $cliente->user->phone,
            'correo' => $cliente->user->email,
            'estado' => ($cliente->user->status ?? UserStatus::Activo)->value,
            'flete_por_kilo', 'limite_credito' => $cliente->{$columna} === null ? null : (float) $cliente->{$columna},
            default => $cliente->{$columna},
        };
    }

    /**
     * Escribe el archivo en $ruta y devuelve cuántos clientes lleva.
     *
     * @param  string  $formato  xlsx o csv
     */
    public static function guardar(string $ruta, string $formato): int
    {
        $escritor = match ($formato) {
            'xlsx' => new EscritorExcel(self::opcionesExcel()),
            'csv' => new EscritorCsv(self::opcionesCsv()),
            default => throw new InvalidArgumentException("Formato no válido: {$formato}"),
        };
        $columnas = [self::ID, ...array_keys(self::COLUMNAS)];
        $cantidad = 0;

        $escritor->openToFile($ruta);
        $escritor->addRow(Row::fromValues($columnas, (new Style)->setFontBold()));

        foreach (self::clientes()->lazy(500) as $cliente) {
            $escritor->addRow(new Row(array_map(
                fn (string $columna): Cell => self::celda($columna === self::ID ? $cliente->id : self::valor($cliente, $columna), $columna, $formato),
                $columnas,
            )));
            $cantidad++;
        }

        $escritor->close();

        return $cantidad;
    }

    private static function celda(string|int|float|null $valor, string $columna, string $formato): Cell
    {
        if ($formato === 'csv') {
            return new Cell\StringCell(match (true) {
                // Coma decimal, como la espera Excel en español: con punto leería 1.500 como mil quinientos.
                is_float($valor) => str_replace('.', ',', (string) $valor),
                // Sin el apóstrofo, Excel tomaría estos textos como fórmulas.
                is_string($valor) && preg_match('/^[=+\-@\t]/', $valor) === 1 => "'{$valor}",
                default => (string) $valor,
            }, null);
        }

        if ($columna === self::ID || isset(self::NUMEROS[$columna])) {
            return Cell::fromValue($valor);
        }

        // Como texto, para que Excel no quite el cero inicial del RUC o del celular, tampoco al escribir uno nuevo.
        return new Cell\StringCell((string) $valor, (new Style)->setFormat('@'));
    }

    private static function opcionesExcel(): OpcionesExcel
    {
        $opciones = new OpcionesExcel;
        $opciones->DEFAULT_COLUMN_WIDTH = 20;

        return $opciones;
    }

    private static function opcionesCsv(): OpcionesCsv
    {
        $opciones = new OpcionesCsv;
        $opciones->FIELD_DELIMITER = ';';

        return $opciones;
    }
}
