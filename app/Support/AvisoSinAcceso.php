<?php

namespace App\Support;

use App\Models\User;

/** Qué se le dice en la página 403 a quien no puede entrar, según quién es y a qué panel iba. */
class AvisoSinAcceso
{
    /**
     * @param  'admin'|'portal'  $panel
     * @return array{titulo: string, texto: string, boton: array{texto: string, url: string}|null}
     */
    public static function para(?User $user, string $panel): array
    {
        $inicio = ['texto' => 'Ir al inicio', 'url' => url("/{$panel}")];

        if ($user === null) {
            return [
                'titulo' => 'No tiene acceso a esta página',
                'texto' => 'Vuelva al inicio e ingrese con su correo y contraseña.',
                'boton' => $inicio,
            ];
        }

        $esPersonal = $user->tipo_usuario->isStaff();

        if (! $user->isActive()) {
            return [
                'titulo' => 'Su cuenta está inactiva',
                'texto' => $esPersonal
                    ? 'Por ahora no puede entrar al sistema. Pida a un administrador que active su cuenta.'
                    : 'Por ahora no puede entrar al portal. Contacte a su asesor de Compac para activarla.',
                'boton' => null,
            ];
        }

        if ($esPersonal && $panel === 'portal') {
            return [
                'titulo' => 'Este es el portal de clientes',
                'texto' => 'Usted ingresó con una cuenta del personal de Compac, y por esta vía solo entran los clientes. Para trabajar, vaya a la administración. Para ver el portal, cierre sesión e ingrese con la cuenta de un cliente.',
                'boton' => ['texto' => 'Ir a la administración', 'url' => url('/admin')],
            ];
        }

        if (! $esPersonal && $panel === 'admin') {
            return [
                'titulo' => 'Usted no es administrador',
                'texto' => 'Esta sección es solo para el personal de Compac. Sus órdenes y documentos están en el portal de clientes. Si necesita ayuda, contacte a su asesor.',
                'boton' => ['texto' => 'Ir a mi portal', 'url' => url('/portal')],
            ];
        }

        return [
            'titulo' => 'No tiene permiso para esta página',
            'texto' => $esPersonal
                ? 'Su rol no incluye esta sección. Si la necesita para su trabajo, pida el permiso a un administrador.'
                : 'Su cuenta no incluye esta sección. Si la necesita, contacte a su asesor.',
            'boton' => $inicio,
        ];
    }
}
