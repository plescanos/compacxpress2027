{{--
    Barra inferior con los botones de los formularios (Guardar, Regresar...), siempre visible al desplazarse.
    Se usa position: sticky en lugar de stickyFormActions() de Filament porque esa opción
    deja los botones fuera de la pantalla al llegar al final del formulario.
--}}
<style>
    .fi-main form#form > :last-child {
        position: sticky;
        bottom: 0;
        z-index: 5; /* debajo de las listas desplegables */
        padding: 0.75rem 1rem calc(0.75rem + env(safe-area-inset-bottom));
        border: 1px solid var(--gray-200);
        border-radius: 0.75rem 0.75rem 0 0;
        background-color: #fff;
        box-shadow: 0 -4px 12px rgb(0 0 0 / 0.08);
    }

    .dark .fi-main form#form > :last-child {
        border-color: var(--gray-700);
        background-color: var(--gray-900);
        box-shadow: 0 -4px 12px rgb(0 0 0 / 0.4);
    }

    /* Al pasar de campo con el teclado, el campo no queda debajo de la barra. */
    .fi-main form#form :is(input, select, textarea, button) {
        scroll-margin-bottom: 6rem;
    }
</style>
