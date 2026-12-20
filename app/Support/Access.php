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
    public const ROLE_ADMIN = 'administrador';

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

    /** @var array<string, list<string>> rol => permisos ('*' = todos) */
    public const ROLES = [
        self::ROLE_ADMIN => ['*'],
        'gerencia' => ['usuarios.ver', 'clientes.ver', 'productos.ver', 'oc.ver', 'oc.aprobar'],
        'comercial' => ['clientes.ver', 'clientes.gestionar', 'productos.ver', 'oc.ver', 'oc.aprobar'],
        'produccion' => ['productos.ver', 'oc.ver', 'oc.producir'],
        'facturacion' => ['clientes.ver', 'oc.ver', 'oc.facturar'],
        'despacho' => ['oc.ver', 'oc.despachar'],
        'mercadeo' => ['productos.ver', 'oc.ver'],
        self::ROLE_CLIENTE => ['oc.crear'],
    ];
}
