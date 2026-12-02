@props(['inicio', 'fim', 'inicioAgenda', 'fimAgenda', 'tipo'])

@php
    $comeca = $inicio->max($inicioAgenda);
    $acaba = $fim->min($fimAgenda);
@endphp

<div class="agenda-bloco agenda-bloco--{{ $tipo }}"
     style="--inicio: {{ (int) $inicioAgenda->diffInMinutes($comeca) }}; --duracao: {{ (int) $comeca->diffInMinutes($acaba) }}"
     title="{{ $inicio->format('H:i') }}–{{ $fim->format('H:i') }}">
    {{ $slot }}
</div>