<?php

/*
| Correspondencias con el extranet antiguo, usadas por `php artisan legacy:importar-usuarios`.
| Revise y complete estos valores con la tabla real antes de importar en producción.
*/

return [

    // status_usuario.id que significan "inactivo". En el código antiguo, 4 = no conectado.
    'inactive_status_ids' => array_map('intval', array_filter(explode(',', env('LEGACY_INACTIVE_STATUS_IDS', '4')))),

    // tipo_u_empresa.id (departamento del colaborador) => rol nuevo.
    // Solo el 3 (asesor comercial) se deduce con certeza del código antiguo; complete el resto.
    'department_roles' => [
        3 => 'comercial',
    ],

];
