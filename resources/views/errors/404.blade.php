@extends('errors.diseno')

@php($esAdmin = request()->is('admin', 'admin/*'))

@section('codigo', '404')
@section('ultimo', '4')
@section('titulo', 'Esta página no existe')
@section('texto', 'Puede que el enlace esté incompleto o que la página haya cambiado de lugar. Revise la dirección o vuelva al inicio para seguir trabajando.')

@section('acciones')
    <a href="{{ $esAdmin ? url('/admin') : url('/portal') }}" class="boton">{{ $esAdmin ? 'Ir al escritorio' : 'Ir al inicio' }}</a>
    <button type="button" class="boton boton-secundario" id="regresar" hidden>Regresar</button>

    <script>
        if (history.length > 1) {
            const regresar = document.getElementById('regresar');

            regresar.hidden = false;
            regresar.addEventListener('click', () => history.back());
        }
    </script>
@endsection
