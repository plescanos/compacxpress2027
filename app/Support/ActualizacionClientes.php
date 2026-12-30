<?php

namespace App\Support;

use App\Enums\ClientType;
use App\Enums\UserStatus;
use App\Enums\UserType;
use App\Models\Cliente;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * Actualiza clientes que ya existen desde un Excel o CSV, normalmente un respaldo modificado (RespaldoClientes).
 *
 * Los clientes que no vienen en el archivo, las columnas ausentes y las celdas vacías no cambian nada.
 * Solo se validan los datos que cambian: los importados del extranet antiguo pueden traer errores que ya estaban.
 */
final class ActualizacionClientes
{
    /** Otros nombres que se aceptan para las columnas. */
    private const ALIAS = ['codigo_cliente' => 'codigo', 'email' => 'correo', 'status' => 'estado'];

    /** Columnas de texto => largo máximo. */
    private const LARGOS = [
        'codigo' => 45, 'nombre_comercial' => 255, 'telefono' => 45, 'direccion' => 1000, 'referencia' => 200,
        'contacto' => 255, 'celular' => 30, 'correo' => 255, 'ciudad' => 100, 'notas' => 5000,
    ];

    /** Columnas numéricas => valor máximo, los mismos del formulario de Clientes. */
    private const MAXIMOS = [
        'orden_minima' => 4294967295, 'cupo_mensual' => 4294967295, 'flete_por_kilo' => 99999.999,
        'limite_credito' => 9999999999.99, 'plazo_pago_dias' => 365,
    ];

    /** Columnas que se guardan en `users`, con el nombre que tienen ahí. */
    private const DE_USUARIO = ['tipo_cliente' => 'tipo_cliente', 'ciudad' => 'ciudad', 'contacto' => 'name', 'celular' => 'phone', 'correo' => 'email', 'estado' => 'status'];

    /** @var array{actualizados: int, sin_cambios: int, con_error: int} */
    public array $totales = ['actualizados' => 0, 'sin_cambios' => 0, 'con_error' => 0];

    /** @var list<array{int, string, string, string, string}> fila, cliente, dato, antes, después */
    public array $cambios = [];

    /** @var list<array{int, string, string}> fila, cliente, qué corregir */
    public array $errores = [];

    /** @var list<array{int, string, string}> fila, cliente, observación */
    public array $avisos = [];

    /** @var list<string> columnas del archivo que no se usan */
    public array $ignoradas = [];

    /** @var Collection<int, Cliente> */
    private Collection $clientes;

    /** @var Collection<int, User> */
    private Collection $asesores;

    /** @var array<int, int> cliente => fila en la que ya salió */
    private array $vistos = [];

    private function __construct(private readonly User $autor)
    {
        $this->clientes = RespaldoClientes::clientes()->get()->keyBy('id');
        $this->asesores = User::query()
            ->active()
            ->where('tipo_usuario', '!=', UserType::Cliente)
            ->whereHas('roles', fn (Builder $query): Builder => $query->where('name', 'asesor'))
            ->get();
    }

    /** Con $prueba hace todo el proceso y lo deshace: el resultado dice qué pasaría. */
    public static function ejecutar(string $archivo, User $autor, bool $prueba): self
    {
        $actualizacion = new self($autor);
        $actualizacion->revisarColumnas(LectorTabla::columnas($archivo));

        DB::beginTransaction();

        try {
            foreach (LectorTabla::leer($archivo) as $numero => $fila) {
                $actualizacion->fila($numero, $fila);
            }
        } catch (Throwable $error) {
            DB::rollBack();

            throw $error;
        }

        $prueba ? DB::rollBack() : DB::commit();

        return $actualizacion;
    }

    /** @param  list<string>  $columnas */
    private function revisarColumnas(array $columnas): void
    {
        $columnas = array_values(array_filter($columnas));
        $propias = array_map(fn (string $columna): string => self::ALIAS[$columna] ?? $columna, $columnas);

        if (array_intersect([RespaldoClientes::ID, 'codigo'], $propias) === []) {
            throw new RuntimeException('El archivo no tiene la columna codigo ni '.RespaldoClientes::ID.', así que no se sabe qué clientes son. Use un respaldo descargado desde aquí: su primera fila son los nombres de las columnas.');
        }

        $repetidas = array_keys(array_filter(array_count_values($propias), fn (int $veces): bool => $veces > 1));

        if ($repetidas !== []) {
            throw new RuntimeException('El archivo tiene dos veces la columna '.implode(', ', $repetidas).'. Deje solo una.');
        }

        $this->ignoradas = array_values(array_diff($propias, [RespaldoClientes::ID], array_keys(RespaldoClientes::COLUMNAS)));
    }

    /** @param  array<string, mixed>  $fila */
    private function fila(int $numero, array $fila): void
    {
        $datos = [];

        foreach ($fila as $columna => $valor) {
            $texto = self::texto($valor);

            if ($texto !== '') {
                $datos[self::ALIAS[$columna] ?? $columna] = $texto;
            }
        }

        $quien = $datos['codigo'] ?? $datos['nombre_comercial'] ?? '—';

        try {
            $cliente = $this->buscar($datos);
            $quien = $cliente->nombre();

            if (isset($this->vistos[$cliente->id])) {
                throw new FilaInvalida("Este cliente ya salió en la fila {$this->vistos[$cliente->id]}. Deje una sola fila por cliente.");
            }

            $this->vistos[$cliente->id] = $numero;
            $this->actualizar($numero, $cliente, $datos);
        } catch (FilaInvalida $error) {
            $this->totales['con_error']++;
            $this->errores[] = [$numero, $quien, $error->getMessage()];
        }
    }

    /** @param  array<string, string>  $datos */
    private function buscar(array $datos): Cliente
    {
        $id = $datos[RespaldoClientes::ID] ?? null;

        if ($id !== null) {
            return $this->clientes->first(fn (Cliente $cliente): bool => (string) $cliente->id === $id)
                ?? throw new FilaInvalida('No hay ningún cliente con '.RespaldoClientes::ID." \"{$id}\". No cambie esa columna.");
        }

        $codigo = $datos['codigo'] ?? throw new FilaInvalida('Falta el código o el '.RespaldoClientes::ID.' para saber qué cliente es.');
        $clave = self::claveDeCodigo($codigo);
        $encontrados = $this->clientes->filter(fn (Cliente $cliente): bool => self::claveDeCodigo($cliente->codigo) === $clave);

        return match ($encontrados->count()) {
            0 => throw new FilaInvalida("No hay ningún cliente con el código {$codigo}. Aquí solo se actualizan los que ya existen: si es nuevo, créelo en Clientes."),
            1 => $encontrados->first(),
            default => throw new FilaInvalida("Hay {$encontrados->count()} clientes con el código {$codigo}. Agregue la columna ".RespaldoClientes::ID.', que viene en el respaldo.'),
        };
    }

    /** @param  array<string, string>  $datos */
    private function actualizar(int $numero, Cliente $cliente, array $datos): void
    {
        $quien = $cliente->nombre();
        $codigoAnterior = $this->serieQueCorresponde($cliente);
        $nuevos = [];
        $cambios = [];
        $errores = [];

        foreach (array_intersect_key(RespaldoClientes::COLUMNAS, $datos) as $columna => $etiqueta) {
            $actual = RespaldoClientes::valor($cliente, $columna);

            // Se compara también sin reparar: si el dato guardado ya estaba dañado, no cuenta como un cambio.
            $nuevo = TextoDanado::reparar($datos[$columna]);

            if ($this->esIgual($columna, $actual, $datos[$columna]) || $this->esIgual($columna, $actual, $nuevo)) {
                continue;
            }

            try {
                $nuevos[$columna] = $this->validar($columna, $nuevo, $actual, $cliente);
                $cambios[] = [$numero, $quien, $etiqueta, self::mostrar($actual), $this->mostrarNuevo($columna, $nuevos[$columna])];
            } catch (FilaInvalida $error) {
                $errores[] = "{$etiqueta}: {$error->getMessage()}";
            }
        }

        if ($errores !== []) {
            throw new FilaInvalida(implode(' ', $errores));
        }

        if ($nuevos === []) {
            $this->totales['sin_cambios']++;

            return;
        }

        if ($cliente->user->isIt() && ! $this->autor->canManageIt()) {
            throw new FilaInvalida('Este usuario tiene el rol IT: solo alguien de IT puede cambiarlo.');
        }

        $deUsuario = array_intersect_key($nuevos, self::DE_USUARIO);
        $cliente->user->update(collect($deUsuario)->mapWithKeys(fn (mixed $valor, string $columna): array => [self::DE_USUARIO[$columna] => $valor])->all());
        $deCliente = array_diff_key($nuevos, self::DE_USUARIO);

        if (array_key_exists('asesor', $deCliente)) {
            $deCliente['asesor_id'] = $deCliente['asesor']->id;
            unset($deCliente['asesor']);
        }

        $cliente->update($deCliente);

        $this->totales['actualizados']++;
        array_push($this->cambios, ...$cambios);

        $corresponde = $this->serieQueCorresponde($cliente);

        if (! isset($nuevos['codigo']) && $cliente->codigo !== null && $corresponde !== $codigoAnterior && ! str_starts_with($cliente->codigo, "{$corresponde}-")) {
            $this->avisos[] = [$numero, $quien, "Cambió el nombre o el tipo, pero conserva el código {$cliente->codigo}. Por sus datos nuevos le correspondería uno que empiece por {$corresponde}. Si quiere cambiarlo, hágalo en su ficha, en Clientes."];
        }
    }

    private function esIgual(string $columna, string|int|float|null $actual, string $nuevo): bool
    {
        if ($actual === null) {
            return false;
        }

        if (isset(RespaldoClientes::NUMEROS[$columna])) {
            $numero = self::numero($nuevo);

            return $numero !== null && abs($numero - (float) $actual) < 0.00001;
        }

        $actual = self::texto($actual);

        return match ($columna) {
            'codigo' => Codigo::normalizar($nuevo) === Codigo::normalizar($actual),
            'ciudad' => Ciudad::slug($nuevo) === Ciudad::slug($actual),
            'tipo_cliente', 'estado', 'correo' => Str::lower($nuevo) === Str::lower($actual),
            // Excel quita los ceros del inicio al abrir un CSV.
            'ruc', 'telefono', 'celular' => $nuevo === $actual || (ctype_digit($nuevo) && ctype_digit($actual) && ltrim($nuevo, '0') === ltrim($actual, '0')),
            default => $nuevo === $actual,
        };
    }

    /** Valor listo para guardar. */
    private function validar(string $columna, string $valor, string|int|float|null $actual, Cliente $cliente): mixed
    {
        if (isset(self::LARGOS[$columna]) && mb_strlen($valor) > self::LARGOS[$columna]) {
            throw new FilaInvalida('es muy largo, máximo '.self::LARGOS[$columna].' caracteres.');
        }

        if (TextoDanado::tienePerdidas($valor) && ! TextoDanado::tienePerdidas((string) $actual)) {
            throw new FilaInvalida("\"{$valor}\" trae símbolos dañados. Escríbalo de nuevo.");
        }

        return match ($columna) {
            'codigo' => $this->codigo($valor, $cliente),
            'tipo_cliente' => ClientType::tryFrom(Str::lower($valor))
                ?? throw new FilaInvalida("\"{$valor}\" no es un tipo. Use uno de estos: ".collect(ClientType::cases())->pluck('value')->implode(', ').'.'),
            'estado' => UserStatus::tryFrom(Str::lower($valor)) ?? throw new FilaInvalida("\"{$valor}\" no es un estado. Use activo o inactivo."),
            'ruc' => $this->ruc($valor),
            'asesor' => $this->asesor($valor),
            'ciudad' => Ciudad::slug($valor) ?? throw new FilaInvalida("\"{$valor}\" no es una ciudad."),
            'correo' => $this->correo($valor, $cliente),
            // Un celular sin su cero: también se lo quitó Excel.
            'telefono', 'celular' => preg_match('/^9\d{8}$/', $valor) === 1 ? "0{$valor}" : self::sinNotacionCientifica($valor),
            'orden_minima', 'cupo_mensual', 'flete_por_kilo', 'limite_credito', 'plazo_pago_dias' => $this->cantidad($columna, $valor),
            default => $valor,
        };
    }

    private function codigo(string $valor, Cliente $cliente): string
    {
        $codigo = (string) Codigo::formatear($valor);
        $duenio = Codigo::duenio($codigo, $cliente);

        return match (true) {
            $duenio !== null => throw new FilaInvalida("{$codigo} ya existe ({$duenio})."),
            ! Codigo::esValido($codigo) => throw new FilaInvalida("\"{$valor}\" debe tener letras, guion y número, como CLFRJP-001."),
            default => $codigo,
        };
    }

    private function ruc(string $valor): string
    {
        $ruc = self::sinNotacionCientifica($valor);
        $ruc = preg_match('/^(\d{9}|\d{12})$/', $ruc) === 1 ? "0{$ruc}" : $ruc;

        return preg_match('/^(\d{10}|\d{13})$/', $ruc) === 1 ? $ruc : throw new FilaInvalida("\"{$valor}\" debe tener 13 dígitos (RUC) o 10 (cédula).");
    }

    /** Excel muestra así los números largos de un CSV ("9,12E+11") y, si se guarda, se pierden los dígitos. */
    private static function sinNotacionCientifica(string $valor): string
    {
        return preg_match('/^\d+([.,]\d+)?E\+?\d+$/i', $valor) === 1
            ? throw new FilaInvalida("Excel lo cambió a \"{$valor}\". Escriba el número completo, con la celda en formato Texto.")
            : $valor;
    }

    private function correo(string $valor, Cliente $cliente): string
    {
        $correo = Str::lower($valor);

        if (validator(['correo' => $correo], ['correo' => 'email'])->fails()) {
            throw new FilaInvalida("\"{$valor}\" no es un correo.");
        }

        $otro = User::query()->whereRaw('lower(email) = ?', [$correo])->whereKeyNot($cliente->user_id)->first();

        return $otro === null ? $correo : throw new FilaInvalida("{$correo} ya lo usa {$otro->name}.");
    }

    private function asesor(string $valor): User
    {
        $clave = Str::slug($valor);
        $encontrados = $this->asesores->filter(fn (User $asesor): bool => in_array($clave, [Str::slug($asesor->name), Str::slug((string) $asesor->codigo)], true)
            || Str::lower($asesor->email) === Str::lower($valor));

        return match ($encontrados->count()) {
            0 => throw new FilaInvalida("\"{$valor}\" no es un usuario activo con el rol Asesor."),
            1 => $encontrados->first(),
            default => throw new FilaInvalida("hay varios asesores llamados \"{$valor}\". Escriba su código o su correo."),
        };
    }

    private function cantidad(string $columna, string $valor): int|float
    {
        $numero = self::numero($valor);
        $decimales = RespaldoClientes::NUMEROS[$columna];

        return match (true) {
            $numero === null => throw new FilaInvalida("\"{$valor}\" no es un número."),
            $numero < 0 || $numero > self::MAXIMOS[$columna] => throw new FilaInvalida("\"{$valor}\" debe estar entre 0 y ".self::MAXIMOS[$columna].'.'),
            $decimales === 0 && floor($numero) !== $numero => throw new FilaInvalida("\"{$valor}\" debe ser un número entero, sin decimales ni separador de miles."),
            $decimales === 0 => (int) $numero,
            default => round($numero, $decimales),
        };
    }

    /** Acepta punto o coma decimal: "0,15", "$ 1.234,50", "1,234.50". */
    private static function numero(string $texto): ?float
    {
        $limpio = preg_replace('/[$\s\x{A0}]/u', '', $texto);
        $posicion = fn (string $signo): int => ($lugar = strrpos($limpio, $signo)) === false ? -1 : $lugar;
        $decimal = $posicion(',') > $posicion('.') ? ',' : '.';
        $miles = $decimal === ',' ? '.' : ',';
        $limpio = str_replace($decimal, '.', str_replace($miles, '', $limpio));

        return preg_match('/^-?(\d+(\.\d+)?|\.\d+)$/', $limpio) === 1 ? (float) $limpio : null;
    }

    private static function texto(mixed $valor): string
    {
        $texto = trim(str_replace("\r\n", "\n", (string) $valor));

        // El apóstrofo que RespaldoClientes pone en el CSV para que Excel no lo tome como fórmula.
        return preg_replace("/^'(?=[=+\-@\t])/", '', $texto);
    }

    private static function claveDeCodigo(?string $codigo): string
    {
        return str_replace(['-', ' '], '', (string) Codigo::normalizar($codigo));
    }

    /** Letras del código que le tocan al cliente por su nombre y tipo: CLFRJP. */
    private function serieQueCorresponde(Cliente $cliente): string
    {
        return Str::before((string) Codigo::paraCliente($cliente->nombre_comercial, $cliente->user->tipo_cliente), '-');
    }

    private function mostrarNuevo(string $columna, mixed $valor): string
    {
        return match (true) {
            $valor instanceof User => $valor->name,
            $valor instanceof ClientType, $valor instanceof UserStatus => $valor->value,
            $columna === 'ciudad' => (string) Ciudad::nombre($valor),
            default => self::mostrar($valor),
        };
    }

    private static function mostrar(string|int|float|null $valor): string
    {
        return $valor === null || $valor === '' ? '—' : (string) $valor;
    }
}
