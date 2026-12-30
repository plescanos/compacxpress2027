{{-- Estilos de la revisión de una carga en bloque (SKU, clientes): el contenedor lleva la clase carga-skus. --}}
<style>
    .carga-skus { display: grid; gap: 1.5rem; font-size: 0.875rem; color: var(--gray-700); }
    .carga-tarjetas { display: grid; grid-template-columns: repeat(auto-fit, minmax(8rem, 1fr)); gap: 0.75rem; }
    .carga-tarjeta { padding: 0.75rem 1rem; border: 1px solid var(--gray-200); border-radius: 0.75rem; }
    .carga-tarjeta strong { display: block; font-size: 1.5rem; line-height: 2rem; color: var(--gray-950); }
    .carga-tarjeta.peligro strong { color: var(--danger-600); }
    .carga-tarjeta.alerta strong { color: var(--warning-600); }
    .carga-skus h3 { font-weight: 600; color: var(--gray-950); }
    .carga-destacado { padding: 1rem; border: 2px solid var(--warning-500); border-radius: 0.75rem; background-color: var(--warning-50); }
    .carga-destacado.peligro { border-color: var(--danger-500); background-color: var(--danger-50); }
    .carga-destacado .carga-tabla { background-color: #fff; }
    .carga-destacado:is(.dark *), .carga-destacado:is(.dark *) .carga-tabla { background-color: transparent; }
    .carga-acciones { white-space: nowrap; text-align: end; }
    .carga-tabla { max-height: 22rem; margin-top: 0.5rem; overflow: auto; border: 1px solid var(--gray-200); border-radius: 0.75rem; }
    .carga-tabla table { width: 100%; border-collapse: collapse; }
    .carga-tabla th { position: sticky; top: 0; background-color: var(--gray-50); text-align: start; font-weight: 600; }
    .carga-tabla :is(th, td) { padding: 0.5rem 0.75rem; }
    .carga-tabla tbody tr { border-top: 1px solid var(--gray-200); }
    .dark .carga-skus, .carga-skus:is(.dark *) { color: var(--gray-300); }
    .carga-skus:is(.dark *) :is(h3, .carga-tarjeta strong) { color: #fff; }
    .carga-skus:is(.dark *) :is(.carga-tarjeta, .carga-tabla, tbody tr) { border-color: var(--gray-700); }
    .carga-skus:is(.dark *) th { background-color: var(--gray-800); }
</style>
