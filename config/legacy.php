<?php

/*
| Correspondencias con la base del extranet antiguo, usadas por
| `php artisan legacy:importar-usuarios`. La base ya tiene columnas de texto
| (tipo_usuario, tipo_cliente, rol_empresa, status); los ids numéricos solo se usan
| cuando el texto está vacío. Las palabras se comparan sin mayúsculas ni tildes.
*/

return [

    // Texto de `tipo_usuario` => tipo nuevo.
    'tipo_usuario' => [
        'cliente' => 'cliente',
        'colaborador' => 'colaborador',
        'empleado' => 'colaborador',
        'administrador' => 'administrador',
        'admin' => 'administrador',
    ],

    // Textos de `status` que significan activo; cualquier otro queda inactivo.
    'status_activo' => ['activo', 'active', 'habilitado'],

    // Texto de `rol_empresa` => rol nuevo. Si no está aquí, se usa el mismo texto como
    // nombre de rol (se crea sin permisos y se avisa para revisarlo).
    'rol_empresa' => [
        'admin' => 'administrador',
    ],

    // Respaldo con los ids antiguos, cuando el texto está vacío.
    'tipo_usuario_id' => [1 => 'cliente', 2 => 'colaborador', 3 => 'administrador'],
    'inactive_status_ids' => [4],
    'department_roles' => [3 => 'comercial'],

];
