<?php

use Illuminate\Support\Facades\Route;

// La portada lleva al portal de clientes; el personal entra por /admin.
Route::redirect('/', '/portal');
