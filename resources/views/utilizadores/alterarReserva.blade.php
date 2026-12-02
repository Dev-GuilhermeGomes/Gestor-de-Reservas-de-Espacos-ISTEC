@extends('layouts.app')

@section('titulo', 'Alterar reserva')

@section('conteudo')
    <a class="alterar-reserva-voltar" href="{{ route('reservas.index') }}">← As minhas reservas</a>

    <section class="cartao alterar-reserva-cartao">
        <h2>Dados da reserva</h2>
        <p class="alterar-reserva-descricao">Edite os dados da reserva e guarde as alterações.</p>

        <form class="alterar-reserva-form" action="{{ route('atualizarReserva', $reserva) }}" method="POST">
            @csrf
            @method('PUT')

            <label for="inicio">Início</label>
            <input id="inicio" name="inicio" type="datetime-local" value="{{ old('inicio', $reserva->inicio->format('Y-m-d\TH:i')) }}">
            <x-erro-campo campo="inicio" />

            <label for="fim">Fim</label>
            <input id="fim" name="fim" type="datetime-local" value="{{ old('fim', $reserva->fim->format('Y-m-d\TH:i')) }}">
            <x-erro-campo campo="fim" />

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
            <input id="motivo" name="motivo" type="text" value="{{ old('motivo', $reserva->motivo) }}">
            <x-erro-campo campo="motivo" />

            <p class="alterar-reserva-aviso">
                Pode alterar a reserva até {{ \App\Models\Pedido::MINUTOS_ANTECEDENCIA }} minutos antes do início.
            </p>

            <div class="alterar-reserva-acoes">
                <button class="btn btn-reserva" type="submit">Guardar alterações</button>
                <a class="btn btn-cancelar" href="{{ route('reservas.index') }}">Cancelar</a>
            </div>
        </form>
    </section>
@endsection
