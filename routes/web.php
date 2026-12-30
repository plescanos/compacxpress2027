<?php

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;

// La portada lleva al portal de clientes; el personal entra por /admin.
Route::redirect('/', '/portal');

// Salida desde la página 403: la de Filament exige poder entrar al panel, y quien ve esa página no puede.
Route::post('/salir/{panel}', function (string $panel) {
    Auth::logout();

    session()->invalidate();
    session()->regenerateToken();

    return redirect()->route("filament.{$panel}.auth.login");
})->whereIn('panel', ['admin', 'portal'])->name('salir');
