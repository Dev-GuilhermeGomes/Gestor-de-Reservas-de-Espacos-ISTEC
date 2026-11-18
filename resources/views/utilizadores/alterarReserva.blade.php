@extends('layouts.app')

@section('titulo', 'Alterar reserva')

@section('conteudo')
    <a class="alterar-reserva-voltar" href="{{ url('/reservas') }}">← As minhas reservas</a>

    <section class="cartao alterar-reserva-cartao">
        <h2>Dados da reserva</h2>
        <p class="alterar-reserva-descricao">Edite os dados da reserva e guarde as alterações.</p>

        <form class="alterar-reserva-form" action="{{ route('atualizarReserva', $reserva->id) }}" method="POST">
            @csrf
            @method('PUT')

            <label for="data">Data</label>
            <input id="data" name="data" type="date" value="{{ old('data', $reserva->inicio->format('Y-m-d')) }}">
            @error('data') 
                <div class="alerta alerta-erro" role="alert">
                    {{ $message }}
                </div>
            @enderror

            <label for="hora-inicio">Hora de início</label>
            <input id="hora-inicio" name="hora_inicio" type="time" value="{{ old('hora_inicio', $reserva->inicio->format('H:i')) }}">
            @error('hora_inicio')
                <div class="alerta alerta-erro" role="alert">
                    {{ $message }}
                </div>
            @enderror

            <label for="hora-fim">Hora de fim</label>
            <input id="hora-fim" name="hora_fim" type="time" value="{{ old('hora_fim', $reserva->fim->format('H:i')) }}">
            @error('hora_fim')
                <div class="alerta alerta-erro" role="alert">
                    {{ $message }}
                </div>
            @enderror
            <label for="espaco">Sala</label>
            <select id="espaco" name="espaco_id">
                @foreach ($espacos as $espaco)
                    <option value="{{ $espaco->id }}" 
                     @selected ($espaco->id == old('espaco_id', $reserva->espaco_id))>
                        {{ $espaco->nome }}
                    </option>
                @endforeach
            </select>
                    @error ('espaco_id')
                        <div class="alerta alerta-erro" role="alert">
                            {{ $message }}
                        </div>
                    @enderror
                   

                

            <label for="motivo">Finalidade da reserva</label>
            <input id="motivo" name="motivo" type="text" value="{{ old('motivo', $reserva->motivo) }}">
            @error('motivo')
                <div class="alerta alerta-erro" role="alert">
                    {{ $message }}
                </div>
            @enderror

            <p class="alterar-reserva-aviso">Pode alterar a reserva até 30 minutos antes do início.</p>

            <div class="alterar-reserva-acoes">
                <button class="btn btn-reserva" href="{{ route('atualizarReserva', $reserva->id) }}" type="submit">Guardar alterações</button>
                
                <a class="btn btn-cancelar" href="{{ url('/reservas') }}">Cancelar</a>
            </div>
        </form>
    </section>
@endsection