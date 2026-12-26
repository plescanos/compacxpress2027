<?php

namespace App\Support;

use RuntimeException;

/** Una fila de ImportadorSkus que no se puede guardar; el mensaje dice qué corregir en el archivo. */
final class FilaInvalida extends RuntimeException {}
