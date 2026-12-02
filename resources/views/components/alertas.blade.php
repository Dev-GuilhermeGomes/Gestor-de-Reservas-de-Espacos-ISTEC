@if (session('sucesso'))
    <p class="sucesso reserva-aviso" role="status">{{ session('sucesso') }}</p>
@endif

@if (session('erro'))
    <p class="reserva-erro" role="alert">{{ session('erro') }}</p>
@endif
