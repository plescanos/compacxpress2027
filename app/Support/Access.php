<?php

namespace App\Support;

/**
 * Catálogo central de permisos y valores iniciales de los roles.
 *
 * Los permisos se definen aquí porque el código los comprueba. Los roles viven en la base de datos
 * y se administran en /admin/roles: lo de aquí es solo el punto de partida (ver RolesAndPermissionsSeeder).
 *
 * Los roles reemplazan a los "departamentos" (tipo_u_empresa) del extranet antiguo,
 * donde los permisos se aplicaban ocultando botones con JavaScript.
 * Aquí se validan en el servidor mediante policies.
 */
final class Access
{
    /** Rol bloqueado: solo un usuario de IT lo cambia, lo asigna o edita a quien lo tiene (User::canManageIt). */
    public const ROLE_IT = 'it';

    /** Rol que recibe el superusuario creado por el seeder. */
    public const ROLE_SUPERUSUARIO = self::ROLE_IT;

    public const ROLE_CLIENTE = 'cliente';

    /** @var array<string, string> permiso => descripción */
    public const PERMISSIONS = [
        'usuarios.ver' => 'Ver usuarios',
        'usuarios.gestionar' => 'Crear, editar y desactivar usuarios',
        'usuarios.respaldar_clientes' => 'Respaldar (descargar) la base de datos de clientes',
        'usuarios.actualizar_clientes' => 'Actualizar la base de datos de clientes desde un archivo',
        'roles.gestionar' => 'Crear, editar y asignar roles',
        'clientes.ver' => 'Ver clientes',
        'clientes.gestionar' => 'Crear, editar y desactivar clientes',
        'productos.ver' => 'Ver SKU',
        'productos.gestionar' => 'Crear, editar y desactivar SKU',
        'productos.cargar' => 'Cargar y actualizar SKU en bloque desde un archivo',
        'listas.ver' => 'Ver listas de precios',
        'listas.gestionar' => 'Crear, editar y desactivar listas de precios',
        'rentabilidad.ver' => 'Ver a cuánto compra cada tipo de cliente',
        'rentabilidad.gestionar' => 'Crear, editar y asignar listas de rentabilidad',
        // Se usarán en los próximos módulos:
        'oc.ver' => 'Ver órdenes de compra',
        'oc.aprobar' => 'Aprobar o denegar órdenes',
        'oc.producir' => 'Marcar órdenes como producidas',
        'oc.facturar' => 'Registrar factura de órdenes',
        'oc.despachar' => 'Marcar órdenes como despachadas',
        'oc.crear' => 'Crear órdenes de compra (cliente)',
    ];

    /**
     * Agrupación de los permisos en la pantalla de roles, por módulo.
     * `disponible` indica si el módulo ya existe; si no, el permiso se guarda pero aún no tiene efecto.
     *
     * @var array<string, array{titulo: string, disponible: bool, permisos: list<string>}>
     */
    public const GROUPS = [
        'acceso' => [
            'titulo' => 'Usuarios y roles',
            'disponible' => true,
            'permisos' => ['usuarios.ver', 'usuarios.gestionar', 'usuarios.respaldar_clientes', 'usuarios.actualizar_clientes', 'roles.gestionar'],
        ],
        'clientes' => [
            'titulo' => 'Clientes',
            'disponible' => true,
            'permisos' => ['clientes.ver', 'clientes.gestionar'],
        ],
        'productos' => [
            'titulo' => 'SKU',
            'disponible' => true,
            'permisos' => ['productos.ver', 'productos.gestionar', 'productos.cargar'],
        ],
        'listas' => [
            'titulo' => 'Listas de precios',
            'disponible' => true,
            'permisos' => ['listas.ver', 'listas.gestionar'],
        ],
        'rentabilidad' => [
            'titulo' => 'Gestión de rentabilidad',
            'disponible' => true,
            'permisos' => ['rentabilidad.ver', 'rentabilidad.gestionar'],
        ],
        'ordenes' => [
            'titulo' => 'Órdenes de compra',
            'disponible' => false,
            'permisos' => ['oc.crear', 'oc.ver', 'oc.aprobar', 'oc.producir', 'oc.facturar', 'oc.despachar'],
        ],
    ];

    /**
     * Nombre visible y descripción inicial de los roles del sistema.
     *
     * @var array<string, array{etiqueta: string, descripcion: string}>
     */
    public const ROLE_INFO = [
        'gerente' => ['etiqueta' => 'Gerente', 'descripcion' => 'Acceso completo.'],
        'it' => ['etiqueta' => 'IT', 'descripcion' => 'Administración técnica del sistema.'],
        'jefe_comercial' => ['etiqueta' => 'Jefe comercial', 'descripcion' => 'Gestiona clientes y aprueba órdenes.'],
        'asesor' => ['etiqueta' => 'Asesor', 'descripcion' => 'Gestiona clientes y consulta sus órdenes.'],
        'asistente_administrativo' => ['etiqueta' => 'Asistente administrativo', 'descripcion' => 'Solo consulta.'],
        'produccion' => ['etiqueta' => 'Producción', 'descripcion' => 'Avanza las órdenes en producción.'],
        'facturacion' => ['etiqueta' => 'Facturación', 'descripcion' => 'Registra la factura de las órdenes.'],
        'despacho' => ['etiqueta' => 'Despacho', 'descripcion' => 'Despacha las órdenes.'],
        self::ROLE_CLIENTE => ['etiqueta' => 'Cliente', 'descripcion' => 'Crea órdenes desde el portal de clientes.'],
    ];

    /**
     * Permisos iniciales de cada rol del sistema.
     * Rol => permisos ('*' = todos). Los nombres son los de `rol_empresa` en la base actual.
     *
     * @var array<string, list<string>>
     */
    public const ROLES = [
        'gerente' => ['*'],
        'it' => ['*'],
        'jefe_comercial' => ['usuarios.ver', 'clientes.ver', 'clientes.gestionar', 'productos.ver', 'listas.ver', 'rentabilidad.ver', 'oc.ver', 'oc.aprobar'],
        'asesor' => ['clientes.ver', 'clientes.gestionar', 'productos.ver', 'listas.ver', 'oc.ver'],
        'asistente_administrativo' => ['clientes.ver', 'productos.ver', 'listas.ver', 'oc.ver'],
        'produccion' => ['productos.ver', 'oc.ver', 'oc.producir'],
        'facturacion' => ['clientes.ver', 'listas.ver', 'oc.ver', 'oc.facturar'],
        'despacho' => ['oc.ver', 'oc.despachar'],
        self::ROLE_CLIENTE => ['oc.crear'],
    ];

    /** @return list<string> */
    public static function permisosIniciales(string $rol): array
    {
        $permisos = self::ROLES[$rol] ?? [];

        return $permisos === ['*'] ? array_keys(self::PERMISSIONS) : $permisos;
    }

    /**
     * Agrega el permiso "ver" de cada módulo en el que se marcó otra acción: sin él,
     * la persona no podría abrir la pantalla. `oc.crear` es del portal y no lo necesita.
     *
     * @param  list<string>  $permisos
     * @return list<string>
     */
    public static function conPermisosDeVer(array $permisos): array
    {
        foreach ($permisos as $permiso) {
            $ver = strstr($permiso, '.', true).'.ver';

            if ($permiso !== 'oc.crear' && isset(self::PERMISSIONS[$ver])) {
                $permisos[] = $ver;
            }
        }

        return array_values(array_unique($permisos));
    }
}
