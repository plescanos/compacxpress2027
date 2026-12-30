# Compac Extranet 2027

Nueva versión del extranet de Compac, reescrita en **Laravel 13 + Filament 5** y migrada módulo por módulo desde el sistema antiguo en PHP.

## Módulos

| # | Módulo | Estado |
|---|--------|--------|
| 1 | Acceso: usuarios, roles, paneles, importación de usuarios antiguos | Listo para revisión |
| 2 | Gestión de roles y permisos | Listo para revisión |
| 3 | Clientes y portada del portal | Listo para revisión |
| 4 | SKU | Listo para revisión |
| 5 | Órdenes de compra (aprobación → producción → facturación → despacho) | Pendiente |
| 6 | Listas de productos y precios al consumidor | Listo para revisión |

## Paneles

- `/admin`: personal interno (usuarios de empresa y superusuarios).
- `/portal`: clientes.

Cada usuario tiene un **tipo** (`cliente`, `empresa`, `superusuario`) y un **estado** (`activo`, `inactivo`), guardados como palabras. El tipo decide a qué panel entra, y uno o más **roles** (`gerente`, `it`, `jefe_comercial`, `asesor`, `asistente_administrativo`, `produccion`, `facturacion`, `despacho`, `cliente`) (`spatie/laravel-permission`) que deciden qué puede hacer. Los permisos se validan en el servidor con policies. Un usuario inactivo no entra a ningún panel. Los usuarios no se borran, se desactivan.

La **ciudad** es texto, sin tabla aparte. En la base se guarda como slug con guion bajo (`santo_domingo`), así "DURAN" y "Durán" son la misma, y en pantalla se muestra el nombre. Al escribir, el formulario sugiere las ciudades ya registradas y, si ninguna coincide, las del Ecuador (`config/ciudades.php`, datos de GeoNames); si tampoco está ahí, se puede agregar.

El personal tiene un **código** (Ana Torres → `COAT-001`), igual para administradores, que se propone al escribir el nombre y no se repite ni entre el personal ni con los clientes. La importación se lo asigna a quien no tenga.

## Roles y permisos

Los roles se administran en `/admin/roles` (permiso `roles.gestionar`). Un usuario puede tener varios y se suman los permisos de todos.

- `app/Support/Access.php` define el catálogo de permisos y los valores **iniciales** de los roles. Desde ahí manda lo que se guarde en la pantalla: volver a ejecutar `php artisan db:seed` no pisa esos cambios, solo agrega los roles y permisos nuevos.
- Los roles del sistema no se pueden borrar, porque el código y la importación los usan por su nombre interno. Los personalizados se borran cuando ningún usuario los tiene.
- El rol `it` está bloqueado: solo un usuario de IT puede cambiarlo, asignarlo o quitarlo, y editar a quien lo tiene. Ni el gerente ni un superusuario sin ese rol pueden. Si no queda ningún usuario de IT activo, un superusuario puede nombrar al primero.
- Un superusuario conserva todos los permisos aunque se editen los roles, y solo otro superusuario puede nombrarlo o editarlo.

## Clientes

Se administran en `/admin/clientes`: `clientes.ver` permite consultarlos y `clientes.gestionar`, crearlos y editarlos. No se borran, se desactivan.

- Los datos comerciales están en la tabla `clientes`; los de acceso (nombre, correo, clave, estado, tipo y ciudad) siguen en `users`. Cada usuario de tipo cliente tiene su registro en `clientes`, que se crea solo al guardarlo, y el formulario edita las dos tablas a la vez.
- El código de cliente lleva letras, guion y número (el guion se pone solo si falta) y no se puede repetir: al escribir uno usado, el formulario avisa quién lo tiene y sugiere el siguiente (CLIM-001 → CLIM-002).
- Al crear un cliente, el código se propone solo: `CL`, letras del tipo (`ClientType::prefijoCodigo()`), iniciales del nombre comercial y el número que sigue al último de esa serie (franquiciado Juan Pérez → CLFRJP-001; Hotel Casa Real, hotelero → CLHOCR-001, porque "Hotel" ya está en el tipo). Si se escribe uno a mano, ya no cambia solo. Al editar tampoco: si cambian el nombre o el tipo, un aviso (`App\Filament\Forms\Aviso`, reutilizable) pide elegir entre cambiarlo o mantenerlo, y se pregunta antes de guardar si no se eligió.
- El código y el RUC (10 o 13 dígitos) se validan solo cuando cambian: los clientes importados conservan su código, aunque esté repetido o no tenga guion, y se pueden editar.
- Límite de crédito y plazo de pago son opcionales. Para quitarlos: su migración (`add_credito_to_clientes_table`), su sección en `ClienteForm` y las dos columnas en el modelo `Cliente`.

### Respaldar y actualizar la base de clientes

En `/admin/users`, con un permiso para cada botón (`usuarios.respaldar_clientes` y `usuarios.actualizar_clientes`, al inicio solo en Gerente e IT; se cambian en `/admin/roles`):

- **Respaldar** descarga todos los clientes en Excel o CSV, sin contraseñas (`App\Support\RespaldoClientes`).
- **Actualizar** recibe ese archivo modificado, muestra cada cambio (antes y después) y guarda solo al confirmar (`App\Support\ActualizacionClientes`). Busca al cliente por `id_cliente` o, si falta, por `codigo`. No crea clientes; los que no vienen en el archivo y las celdas vacías no cambian nada. Una fila con algún error no se guarda; las demás sí.
- **Ver registro** (`registros_clientes`) guarda quién lo hizo, con el nombre y el cargo (sus roles) de ese momento, la fecha y la hora. Lo ve quien tiene alguno de los dos permisos.

La portada de `/portal` muestra los accesos del cliente. Se definen en `App\Filament\Portal\Pages\Inicio::accesos()`: el que no tiene `url` aparece como "Próximamente". El franquiciado ve además `/portal/lista-de-precios`: el precio final para sus clientes, con su propio flete.

## Listas de productos y precios

Una **lista de productos** dice qué SKU se venden a los clientes que la comparten. Se administran en `/admin/listas-de-productos` (`listas.ver`, `listas.gestionar`) y se asignan ahí mismo o en la ficha del cliente. Cada cliente tiene una sola. No se borran, se desactivan; con una inactiva, sus clientes no ven esos productos.

- **Excepciones** (`cliente_sku`): en Clientes, con el botón Productos, se agrega o quita un SKU, o se le pone otro factor de flete, a un solo cliente. Las lee y las cambia el modelo `Cliente` (`productos()`, `factorFlete()`, `agregarProductos()`, `quitarProductos()`, `ponerFactor()`). Si cambia de lista, el cliente conserva sus excepciones.
- **Carga desde archivo** (`/admin/listas-de-productos/cargar`): crea una lista, o agrega productos a una que ya existe, desde un `.sql`, `.csv` o `.xlsx`, con revisión previa. Lee la columna `codigo` o la tabla antigua `precios_por_cliente`: `id_p` se busca en `skus.legacy_id` (o por `codigo`, si viene y ese SKU no es de otro id) y las filas con `activo` en 0 o NULL no entran. El factor de flete sale de `mod_pvp` o `factor_flete`, si vienen, y solo se guarda en la lista cuando es distinto al del SKU. La columna `factor` se ignora: es la de rentabilidad. Nunca quita productos. Las reglas están en `App\Support\CargaListaProductos`.
- **Factor de flete**: manda el del cliente; si no tiene, el de su lista; si tampoco, el del SKU. Vacío significa "usar el siguiente", así que cambiar el del SKU se refleja donde nadie puso otro.
- **Precios**: no se guardan ni se editan. `App\Support\PrecioConsumidor` los calcula cada vez.

## SKU

Un SKU es lo que se vende, sea un solo producto o varios juntos: no hay tipos, y lo que trae se escribe en su descripción. Se administran en `/admin/skus`: `productos.ver` permite consultarlos y `productos.gestionar`, crearlos y editarlos. No se borran, se desactivan.

- El precio y el peso se leen con `Sku::precioConIva()`, `precioSinIva()` y `peso()`, no de las columnas: si el precio es por kilo o litro, se multiplica por el contenido del envase.
- Dos SKU pueden llamarse igual solo si los distingue la presentación, el peso, la venta a granel, la marca, el envase de la caneca o cualquier característica (`App\Support\Diferencial`). El código nunca se repite.
- El peso va en kilos. `App\Support\PesoSku` lo propone desde el contenido o la presentación con la regla de la fábrica (1 litro = 1 kilo, 1 galón = 3.785 kg), igual para todos los líquidos. Un peso ya escrito o importado no se cambia. De ahí sale el volumen para el flete, que devuelven `Sku::peso()` y cada presentación: 1 hasta un galón y los kilos reales de ahí en adelante.
- `factor_flete` multiplica el flete de cada SKU: 1 es el normal y 0 no paga. Es el `mod_pvp` del extranet antiguo. El precio al consumidor sale de `App\Support\PrecioConsumidor`: PVP con IVA + volumen × flete por kilo del cliente × factor. Es el valor inicial: cada lista de productos o cliente puede tener otro.
- El IVA se guarda como `general` o `cero`. El porcentaje general está en `config/skus.php` (`IVA_GENERAL` en `.env`).
- Categorías y presentaciones tienen tabla, porque llevan orden, color o contenido, y se editan en `/admin/categorias` y `/admin/presentaciones`. El SKU guarda su slug (`cuidado_corporal`), que no cambia aunque se les cambie el nombre, y solo se borran si ningún SKU las usa. Su `orden` es el de los filtros y el de la lista de SKU (`Sku::ordenados()`). Marca y grupo son texto. El formulario sugiere las que hay y permite agregar otras.
- Un SKU puede tener varias etiquetas (`Sku::etiquetas()`, `Sku::conEtiqueta('promocion')`) para buscar y filtrar. Se crean al escribirlas y se sugieren mientras algún SKU las use.
- Las fotos se guardan en `storage/app/public/skus`. Una sola vez por instalación: `php artisan storage:link`. La carga guarda además el nombre del archivo (`img_file`) en `foto_archivo`; mientras falte la foto, la lista de SKU se lo muestra a IT. `php artisan skus:enlazar-fotos` copia a cada SKU sin foto la suya desde `storage/app/public/images_skus` (o la carpeta que se indique), sin tocar los originales; con `--nombres=productos.csv` toma antes de esa tabla solo `img_file`.

### Cargar SKU en bloque

En `/admin/skus`, el botón **Cargar SKU** (permiso `productos.cargar`) recibe los archivos, muestra una revisión sin guardar y carga solo al confirmar. Ahí mismo se descarga la plantilla. Las fotos se cargan solo con el comando, que sigue las mismas reglas:

```bash
php artisan skus:cargar ~/Downloads/productos --probar   # revisa y no guarda
php artisan skus:cargar ~/Downloads/productos --fotos=/ruta/images/pc/productos
```

- Recibe un `.csv`, un `.xlsx` o una carpeta con `productos.csv` y las tablas antiguas `categoria_productos`, `subcategoria_productos`, `marca`, `status_producto`, `grupo_sku` y `peso_sku`, con las que convierte los ids en palabras.
- Acepta las columnas de la tabla `productos` o nombres sencillos: `codigo`, `nombre`, `descripcion`, `categoria`, `presentacion`, `marca`, `grupo`, `caracteristicas` (`Tapa: Normal; Color: Rojo`), `estado`, `pvp` (con IVA incluido; si viene sin IVA, `precio_sin_iva`), `precio_por`, `contenido`, `iva`, `peso_kg` (o `volumen`), `factor_flete`, `foto`, `etiquetas` (varias, separadas por coma).
- Repetirla actualiza por id antiguo o por código, sin duplicar. Una columna ausente o una celda vacía no cambia el SKU.
- Las filas con error (sin código, código repetido, precio no válido) se listan y no se guardan; las demás sí.
- En la tabla antigua, el precio sale de `pvp_sku_base`, por envase completo y con IVA. `mod_pvp` es el factor de flete; si está vacío, el SKU queda con el que tenía (1 si es nuevo) y se lista para revisar, porque en el sistema antiguo eso era no pagar flete. `precio_unit_base` y `factor_precio` eran del cálculo antiguo y se ignoran. Un SKU sin precio, o con `pvp_sku_base` en 0, se guarda sin precio y la carga dice cuántos son.
- Las presentaciones con `volumen_por_revisar` se listan aparte al cargar hasta que se confirme su volumen en `/admin/presentaciones`. Los datos por confirmar y avisos técnicos solo se muestran al rol IT: use `User::veAvisosDeIt()`.
- Las subcategorías que no son una presentación (`subcategorias_sin_tamano` en `config/legacy.php`: Promoción, Envases, Varios...) pasan a ser etiquetas.
- Para leer directo de la base antigua (un volcado SQL cargado en la conexión `legacy`): `php artisan legacy:importar-skus [--dry-run] [--fotos=...]`, con las mismas reglas.

### Gestión de envases

Un envase es una combinación de piezas, y su número es la terminación del código del SKU: `C-DA09-004` es marca Compac (C), desinfectante antibacterial (DA), producto 09, en el envase 004. El 001 es caneca blanca de 20 kg + tapa + etiqueta comercial + sello rojo.

En pantalla se llama **envase**; en el código, `Armado` (tabla `armados`), y sus piezas, `Componente`.

- `/admin/envases` (`productos.gestionar`): qué piezas lleva cada envase y para qué tipos de cliente es la combinación. Para guardar datos y piezas juntos use `Armado::guardarCon()`, que lo anota una sola vez en el historial.
- `/admin/piezas`: el catálogo de donde se eligen, con canecas y bidones, tapas, accesorios, etiquetas y sellos. `/admin/tipos-de-pieza` amplía sus clases: al crear una aparecen solos su pestaña, y su campo y su columna en los envases.
- Tablas: `tipos_componente` (el slug no cambia), `componentes` y `armado_componente`. El único tipo que el código conoce es el de slug `envase` (`TipoComponente::ENVASE`), la caneca o bidón, que tiene capacidad y no se borra.
- Una pieza que algún envase lleva no se borra: se desactiva, y deja de ofrecerse sin salir de los envases que ya la llevan.
- Los códigos de las piezas (`C2`, `T5`, `E1`) son los del cartel de la fábrica. El respirador y el accesorio de la tapa son accesorios sueltos, así que la C3 y la T4 del cartel son la C2 y la T5 con su accesorio.
- El SKU guarda la terminación en `skus.armado`. `Armado::proponer()` la llena al crearlo o cargarlo, y solo si el nombre parece de caneca: `C-DP-004` es un perfume. En el formulario se puede corregir. La terminación de un armado no cambia después de creada, y solo se borra si ningún SKU la usa.
- **Para quién es**: `Sku::tiposDeCliente()` devuelve los tipos propios del SKU (`skus.tipos_cliente`, la excepción) o, si no tiene, los de su armado. Vacío es para todos.
- Si un cliente tiene un producto que no es para su tipo, `Sku::avisoPara()` lo señala en su pantalla y en su lista de productos. Solo avisa: no lo quita ni lo oculta.
- **Excepción de un cliente**: en su pantalla de Productos, "Permitir solo a este cliente" acepta un producto que no es para su tipo, con un motivo opcional, y deja de avisar solo para él (`cliente_sku.permitido`, `Cliente::permitirProductos()`). En la lista de productos el aviso se apaga cuando se permitió a todos los clientes que la usan.
- `armados.por_confirmar` marca un "para quién" de relleno. Solo lo ve IT; los demás leen "Por definir" y no reciben avisos por él. Al inicio solo está confirmado el 004, para franquiciados.
- **Historial** (`/admin/envases/historial`, tabla `cambios_armados`): quién cambió un envase, una pieza, un tipo o la excepción de un SKU o de un cliente, con su cargo, la fecha, el valor anterior y el nuevo. Lo anota el trait `RegistraCambiosDeArmado` desde los modelos, así que incluye cargas y consola. Un cambio hecho con una consulta directa (`query()->update()`) no pasa por ahí: use el modelo.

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

### Datos comerciales de los clientes

Después de importar los usuarios:

```bash
php artisan legacy:importar-clientes --dry-run
php artisan legacy:importar-clientes
```

`asesor_id` vale 1 por defecto en la tabla antigua, así que ese valor se importa como "sin asesor" (se cambia en `config/legacy.php`). Al repetir la importación, los datos antiguos reemplazan los editados en el sistema nuevo, menos los de crédito. La base antigua solo se lee.

## Pruebas

```bash
php artisan test
```
