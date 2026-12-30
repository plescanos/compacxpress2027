@php
    $esAdmin = request()->is('admin', 'admin/*');
    $inicio = $esAdmin ? url('/admin') : url('/portal');
@endphp
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>Página no encontrada · CompacXpress</title>
    <style>
        :root {
            --fondo: #d5e5f4;
            --fondo-claro: #f3f8fc;
            --tinta: #12304f;
            --texto: #40597a;
            --marca: #164195;
            --marca-oscura: #0f2f6e;
        }

        * {
            box-sizing: border-box;
        }

        body {
            display: flex;
            flex-direction: column;
            min-height: 100vh;
            min-height: 100dvh;
            margin: 0;
            overflow-x: hidden;
            background: linear-gradient(var(--fondo-claro), var(--fondo));
            color: var(--texto);
            font-family: Sora, Inter, ui-sans-serif, system-ui, -apple-system, 'Segoe UI', sans-serif;
            line-height: 1.6;
        }

        header {
            padding: 2rem 1.5rem 0;
            text-align: center;
        }

        .logo {
            display: inline-block;
        }

        .logo img {
            display: block;
            width: auto;
            max-width: min(15.6875rem, 70vw);
            height: auto;
        }

        main {
            display: flex;
            flex: 1;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            padding: 1.5rem 1.5rem 4rem;
            text-align: center;
        }

        .numero {
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 0.04em;
            margin-bottom: 1.5rem;
            color: var(--marca);
            font-size: clamp(7rem, 26vw, 14rem);
            font-weight: 800;
            line-height: 1;
        }

        .burbujas {
            width: 0.95em;
            height: 0.95em;
            overflow: visible;
        }

        .flota {
            animation: flotar 6s ease-in-out infinite;
        }

        .flota-lenta {
            animation: flotar 8s ease-in-out -3s infinite;
        }

        @keyframes flotar {
            50% {
                transform: translateY(-9px);
            }
        }

        h1 {
            margin: 0;
            color: var(--tinta);
            font-size: clamp(1.5rem, 5vw, 2.25rem);
            line-height: 1.2;
            text-wrap: balance;
        }

        p {
            max-width: 32rem;
            margin: 1rem 0 2rem;
            font-size: 1.0625rem;
            text-wrap: pretty;
        }

        .acciones {
            display: flex;
            flex-wrap: wrap;
            justify-content: center;
            gap: 0.75rem;
        }

        .boton {
            padding: 0.8rem 1.5rem;
            border: 2px solid var(--marca);
            border-radius: 0.625rem;
            background-color: var(--marca);
            color: #fff;
            font: inherit;
            font-weight: 600;
            text-decoration: none;
            cursor: pointer;
        }

        .boton:hover {
            border-color: var(--marca-oscura);
            background-color: var(--marca-oscura);
        }

        .boton-secundario {
            background-color: transparent;
            color: var(--marca);
        }

        .boton-secundario:hover {
            color: #fff;
        }

        a:focus-visible,
        button:focus-visible {
            outline: 3px solid var(--tinta);
            outline-offset: 3px;
        }

        [hidden] {
            display: none;
        }

        @media (max-width: 30rem) {
            .acciones {
                flex-direction: column;
                width: 100%;
                max-width: 20rem;
            }
        }

        @media (prefers-reduced-motion: reduce) {
            .flota,
            .flota-lenta {
                animation: none;
            }
        }
    </style>
</head>
<body>
    <header>
        <a href="{{ $inicio }}" class="logo">
            <img src="{{ asset('images/compac-xpress.webp') }}" alt="CompacXpress, ir al inicio">
        </a>
    </header>

    <main>
        <div class="numero" role="img" aria-label="Error 404">
            <span aria-hidden="true">4</span>
            <svg class="burbujas" viewBox="0 0 200 200" fill="none" aria-hidden="true">
                <defs>
                    <radialGradient id="burbuja" cx="0.38" cy="0.32" r="0.72">
                        <stop offset="0" stop-color="#fff" stop-opacity="0.95" />
                        <stop offset="0.6" stop-color="#b9dcf7" stop-opacity="0.55" />
                        <stop offset="1" stop-color="#4f9be0" stop-opacity="0.85" />
                    </radialGradient>
                </defs>
                <g class="flota">
                    <circle cx="100" cy="104" r="84" fill="url(#burbuja)" stroke="#164195" stroke-width="5" />
                    <path d="M45 92a58 58 0 0 1 36-43" stroke="#fff" stroke-width="12" stroke-linecap="round" />
                    <circle cx="44" cy="115" r="6" fill="#fff" />
                </g>
                <g class="flota-lenta">
                    <circle cx="182" cy="14" r="20" fill="url(#burbuja)" stroke="#164195" stroke-width="3" />
                    <circle cx="214" cy="-22" r="10" fill="url(#burbuja)" stroke="#164195" stroke-width="2.5" />
                    <circle cx="10" cy="192" r="13" fill="url(#burbuja)" stroke="#164195" stroke-width="2.5" />
                </g>
            </svg>
            <span aria-hidden="true">4</span>
        </div>

        <h1>Esta página no existe</h1>
        <p>
            Puede que el enlace esté incompleto o que la página haya cambiado de lugar.
            Revise la dirección o vuelva al inicio para seguir trabajando.
        </p>

        <div class="acciones">
            <a href="{{ $inicio }}" class="boton">{{ $esAdmin ? 'Ir al escritorio' : 'Ir al inicio' }}</a>
            <button type="button" class="boton boton-secundario" id="regresar" hidden>Regresar</button>
        </div>
    </main>

    <script>
        if (history.length > 1) {
            const regresar = document.getElementById('regresar');

            regresar.hidden = false;
            regresar.addEventListener('click', () => history.back());
        }
    </script>
</body>
</html>
