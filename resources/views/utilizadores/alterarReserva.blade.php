@extends('layouts.app')

@section('titulo', 'Alterar reserva')

@section('conteudo')
    <x-cabecalho-pagina etiqueta="ALTERAR RESERVA" titulo="Muda o que precisares." texto="Depois de guardares, o pedido volta a ficar pendente de aprovação.">
        <a class="botao botao-secundario" href="{{ route('reservas.index') }}">← As minhas reservas</a>
    </x-cabecalho-pagina>

    <section class="cartao alterar-reserva-cartao">
        <h2 class="titulo-cartao">Dados da reserva</h2>

        <form action="{{ route('atualizarReserva', $reserva) }}" method="POST">
            @csrf
            @method('PUT')

            <div class="form-grelha">
                <div>
                    <label for="inicio">Início</label>
                    <input id="inicio" name="inicio" type="datetime-local" required value="{{ old('inicio', $reserva->inicio->format('Y-m-d\TH:i')) }}">
                    <x-erro-campo campo="inicio" />
                </div>
                <div>
                    <label for="fim">Fim</label>
                    <input id="fim" name="fim" type="datetime-local" required value="{{ old('fim', $reserva->fim->format('Y-m-d\TH:i')) }}">
                    <x-erro-campo campo="fim" />
                </div>
            </div>

            <label for="espaco">Sala</label>
            <select id="espaco" name="espaco_id">
                @foreach ($espacos as $espaco)
                    <option value="{{ $espaco->id }}" @selected($espaco->id == old('espaco_id', $reserva->espaco_id))>
                        {{ $espaco->nome }}
                    </option>
                @endforeach
            </select>
            <x-erro-campo campo="espaco_id" />

            <label for="motivo">Finalidade da reserva</label>
            <input id="motivo" name="motivo" type="text" maxlength="255" required value="{{ old('motivo', $reserva->motivo) }}">
            <x-erro-campo campo="motivo" />

            <p class="nota">
                Podes alterar a reserva até {{ \App\Models\Pedido::MINUTOS_ANTECEDENCIA }} minutos antes do início.
            </p>

            <div class="acoes-formulario">
                <a class="botao botao-secundario" href="{{ route('reservas.index') }}">Cancelar</a>
                <button class="botao botao-principal" type="submit">Guardar alterações</button>
            </div>
        </form>
    </section>
@endsection
