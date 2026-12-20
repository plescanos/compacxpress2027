<?php

namespace App\Support;

/**
 * Catálogo central de roles y permisos.
 *
 * Los roles reemplazan a los "departamentos" (tipo_u_empresa) del extranet antiguo,
 * donde los permisos se aplicaban ocultando botones con JavaScript.
 * Aquí se validan en el servidor mediante policies.
 */
final class Access
{
    /** Rol que recibe el superusuario creado por el seeder. */
    public const ROLE_SUPERUSUARIO = 'it';

    public const ROLE_CLIENTE = 'cliente';

    /** @var array<string, string> permiso => descripción */
    public const PERMISSIONS = [
        'usuarios.ver' => 'Ver usuarios',
        'usuarios.gestionar' => 'Crear, editar y desactivar usuarios',
        'roles.gestionar' => 'Asignar roles',
        // Se usarán en los próximos módulos:
        'clientes.ver' => 'Ver clientes',
        'clientes.gestionar' => 'Gestionar clientes',
        'productos.ver' => 'Ver productos',
        'productos.gestionar' => 'Gestionar productos',
        'oc.ver' => 'Ver órdenes de compra',
        'oc.aprobar' => 'Aprobar o denegar órdenes',
        'oc.producir' => 'Marcar órdenes como producidas',
        'oc.facturar' => 'Registrar factura de órdenes',
        'oc.despachar' => 'Marcar órdenes como despachadas',
        'oc.crear' => 'Crear órdenes de compra (cliente)',
    ];

    /**
     * Rol => permisos ('*' = todos). Los nombres son los de `rol_empresa` en la base actual.
     *
     * @var array<string, list<string>>
     */
    public const ROLES = [
        'gerente' => ['*'],
        'it' => ['*'],
        'jefe_comercial' => ['usuarios.ver', 'clientes.ver', 'clientes.gestionar', 'productos.ver', 'oc.ver', 'oc.aprobar'],
        'asesor' => ['clientes.ver', 'clientes.gestionar', 'productos.ver', 'oc.ver'],
        'asistente_administrativo' => ['clientes.ver', 'productos.ver', 'oc.ver'],
        'produccion' => ['productos.ver', 'oc.ver', 'oc.producir'],
        'facturacion' => ['clientes.ver', 'oc.ver', 'oc.facturar'],
        'despacho' => ['oc.ver', 'oc.despachar'],
        self::ROLE_CLIENTE => ['oc.crear'],
    ];
}
