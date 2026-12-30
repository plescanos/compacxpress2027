@extends('errors.diseno')

@php
    $panel = request()->is('admin', 'admin/*') ? 'admin' : 'portal';
    $aviso = App\Support\AvisoSinAcceso::para(auth()->user(), $panel);
@endphp

@section('codigo', '403')
@section('ultimo', '3')
@section('titulo', $aviso['titulo'])
@section('texto', $aviso['texto'])

@section('acciones')
    @if ($aviso['boton'])
        <a href="{{ $aviso['boton']['url'] }}" class="boton">{{ $aviso['boton']['texto'] }}</a>
    @endif

    @auth
        <form method="POST" action="{{ route('salir', $panel) }}">
            @csrf
            <button type="submit" @class(['boton', 'boton-secundario' => $aviso['boton']])>Cerrar sesión</button>
        </form>
    @endauth
@endsection
