<?php

/*
| Correspondencias con la base del extranet actual, usadas por
| `php artisan legacy:importar-usuarios` y `legacy:importar-clientes`. Los textos (tipo_usuario, tipo_cliente,
| rol_empresa, status) se comparan sin mayúsculas ni tildes; los ids numéricos solo se
| usan cuando el texto está vacío.
*/

return [

    // Texto de `tipo_usuario` => tipo nuevo (cliente, empresa, superusuario).
    'tipo_usuario' => [
        'cliente' => 'cliente',
        'empresa' => 'empresa',
        'colaborador' => 'empresa',
        'superusuario' => 'superusuario',
        'administrador' => 'superusuario',
    ],

    // Correcciones de `tipo_cliente` (errores de tipeo en la base actual).
    'tipo_cliente' => [
        'corportativo' => 'corporativo',
    ],

    // Textos de `status` que significan activo; cualquier otro queda inactivo.
    'status_activo' => ['activo'],

    // Texto de `rol_empresa` => rol nuevo, solo si cambia el nombre. Un rol que no exista
    // se crea sin permisos y se avisa para revisarlo.
    'rol_empresa' => [],

    // Respaldo con los ids antiguos, cuando el texto está vacío.
    'tipo_usuario_id' => [1 => 'cliente', 2 => 'empresa', 3 => 'superusuario'],
    // Tabla antigua `tipo_cliente` (id => tipo).
    'tipo_cliente_id' => [
        1 => 'hotelero', 2 => 'mayorista', 3 => 'franquiciado', 4 => 'distribuidor',
        5 => 'industrial', 6 => 'comercial', 7 => 'corporativo', 8 => 'interno',
    ],
    'inactive_status_ids' => [4],
    'department_roles' => [3 => 'asesor'],

    // `usuarios.asesor_id` trae este valor por defecto, así que no indica una asignación real:
    // esos clientes se importan sin asesor. Ponga null si ese usuario sí es asesor de verdad.
    'asesor_id_por_defecto' => 1,

    // Productos: esta categoría (dispensador) tenía el precio por kilo o litro, no por envase.
    'categoria_granel_id' => 8,
    // Subcategorías que eran una clasificación provisional y no un tamaño: no pasan a presentación.
    'subcategorias_sin_tamano' => [12 => 'Promoción', 13 => 'Microlimpia', 15 => 'Envases'],
    // Porcentajes de `productos.iva_prod` que equivalen a la tarifa general (12 % era la anterior).
    'iva_general' => [12.0, 15.0],

];
