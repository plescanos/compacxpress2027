# Compac Extranet 2027

Nueva versión del extranet de Compac, reescrita en **Laravel 13 + Filament 5** y migrada módulo por módulo desde el sistema antiguo en PHP.

## Módulos

| # | Módulo | Estado |
|---|--------|--------|
| 1 | Acceso: usuarios, roles, paneles, importación de usuarios antiguos | Listo para revisión |
| 2 | Gestión de roles y permisos | Listo para revisión |
| 3 | Clientes | Pendiente |
| 4 | Catálogo de productos | Pendiente |
| 5 | Órdenes de compra (aprobación → producción → facturación → despacho) | Pendiente |
| 6 | Precios y listas de precios | Pendiente (se define después) |

## Paneles

- `/admin`: personal interno (usuarios de empresa y superusuarios).
- `/portal`: clientes.

Cada usuario tiene un **tipo** (`cliente`, `empresa`, `superusuario`) y un **estado** (`activo`, `inactivo`), guardados como palabras. El tipo decide a qué panel entra, y uno o más **roles** (`gerente`, `it`, `jefe_comercial`, `asesor`, `asistente_administrativo`, `produccion`, `facturacion`, `despacho`, `cliente`) (`spatie/laravel-permission`) que deciden qué puede hacer. Los permisos se validan en el servidor con policies. Un usuario inactivo no entra a ningún panel. Los usuarios no se borran, se desactivan.

La **ciudad** es texto libre, sin tabla aparte: el formulario sugiere las ciudades ya registradas y, si se escribe una nueva, se guarda con formato ("santo domingo" → "Santo Domingo") y se compara por slug para no duplicarla ("DURAN" reutiliza "Durán").

## Roles y permisos

Los roles se administran en `/admin/roles` (permiso `roles.gestionar`). Un usuario puede tener varios y se suman los permisos de todos.

- `app/Support/Access.php` define el catálogo de permisos y los valores **iniciales** de los roles. Desde ahí manda lo que se guarde en la pantalla: volver a ejecutar `php artisan db:seed` no pisa esos cambios, solo agrega los roles y permisos nuevos.
- Los roles del sistema no se pueden borrar, porque el código y la importación los usan por su nombre interno. Los personalizados se borran cuando ningún usuario los tiene.
- El rol `it` está bloqueado: solo un usuario de IT puede cambiarlo, asignarlo o quitarlo, y editar a quien lo tiene. Ni el gerente ni un superusuario sin ese rol pueden. Si no queda ningún usuario de IT activo, un superusuario puede nombrar al primero.
- Un superusuario conserva todos los permisos aunque se editen los roles, y solo otro superusuario puede nombrarlo o editarlo.

## Instalación local

```bash
composer install
cp .env.example .env
php artisan key:generate
php artisan migrate --seed   # crea roles, permisos y el superusuario inicial
php artisan serve
```

Configure `ADMIN_EMAIL` y `ADMIN_PASSWORD` en `.env` antes de `--seed`; si no hay contraseña, se genera una y se muestra una sola vez.

## Importar usuarios del extranet antiguo

1. Configure la conexión `LEGACY_DB_*` en `.env` (solo lectura).
2. Revise `config/legacy.php`: qué estados significan inactivo y qué departamento (`tipo_u_empresa`) corresponde a cada rol.
3. Simule y luego importe:

```bash
php artisan legacy:importar-usuarios --dry-run
php artisan legacy:importar-usuarios
```

Si la columna `password` ya tiene la clave cifrada, se copia tal cual; si no, se cifra `old_password`. Así cada usuario entra con su clave de siempre. El tipo, estado, tipo de cliente y rol se leen de las columnas de texto (`tipo_usuario`, `status`, `tipo_cliente`, `rol_empresa`), y la ciudad se copia como texto. Se puede repetir sin duplicar. Los correos vacíos o repetidos se omiten y se listan para revisión.

## Pruebas

```bash
php artisan test
```
