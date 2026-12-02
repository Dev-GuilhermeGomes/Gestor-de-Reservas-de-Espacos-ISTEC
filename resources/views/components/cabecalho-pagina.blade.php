@props(['etiqueta', 'titulo', 'texto'])

<section class="reserva-cabecalho">
    <div>
        <span class="cliente-eyebrow">{{ $etiqueta }}</span>
        <h2>{{ $titulo }}</h2>
        <p>{{ $texto }}</p>
    </div>
    {{ $slot }}
</section>
