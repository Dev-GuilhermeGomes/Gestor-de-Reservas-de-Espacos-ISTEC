@extends('layouts.app')

@section('titulo', 'As minhas reservas')

@section('conteudo')
    <x-cabecalho-pagina etiqueta="AS MINHAS RESERVAS" titulo="Acompanha os teus pedidos." texto="Vê o estado de cada reserva, altera-a ou cancela-a.">
        <a class="botao botao-principal" href="{{ route('novaReserva') }}">Nova reserva</a>
    </x-cabecalho-pagina>

    <div class="cartao reservas-cartao">
        <nav class="separadores" aria-label="Estado das reservas">
            @foreach (['aprovadas' => 'Aprovados', 'recusadas' => 'Recusados', 'todos' => 'Todos'] as $valor => $rotulo)
                <a href="{{ route('reservas.index', ['filtro' => $valor]) }}"
                   class="{{ $filtro === $valor ? 'ativo' : '' }}"
                   aria-current="{{ $filtro === $valor ? 'page' : 'false' }}">{{ $rotulo }}</a>
            @endforeach
        </nav>

        <div class="tabela">
            <table class="tabela-reservas">
                <thead>
                    <tr>
                        <th>Espaço</th>
                        <th>Data</th>
                        <th>Horário</th>
                        <th>Finalidade</th>
                        <th>Estado</th>
                        <th>Ações</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($reservas as $reserva)
                        <tr>
                            <td data-rotulo="Espaço">{{ $reserva->espaco->nome }}</td>
                            <td data-rotulo="Data">{{ $reserva->inicio->format('d/m/Y') }}</td>
                            <td data-rotulo="Horário">{{ $reserva->inicio->format('H:i') }}–{{ $reserva->fim->format('H:i') }}</td>
                            <td data-rotulo="Finalidade">{{ $reserva->motivo }}</td>
                            <td data-rotulo="Estado">
                                <span class="estado estado-{{ strtolower($reserva->estado->value) }}">{{ $reserva->estado->label() }}</span>
                            </td>
                            <td class="celula-acoes">
                                @can('update', $reserva)
                                    <div class="acoes">
                                        <a class="botao botao-principal" href="{{ route('alterarReserva', $reserva) }}">Alterar</a>
                                        <form action="{{ route('cancelarReserva', $reserva) }}" method="POST">
                                            @csrf
                                            @method('DELETE')
                                            <button class="botao botao-secundario" type="submit">Cancelar</button>
                                        </form>
                                    </div>
                                @else
                                    <span class="acao-concluida">{{ $reserva->motivoParaNaoModificar() }}</span>
                                @endcan
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td class="vazio" colspan="6">Ainda não tens reservas para apresentar.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if ($reservas->hasPages())
            <nav class="paginacao" aria-label="Páginas de reservas">
                @if ($reservas->onFirstPage())
                    <span class="botao botao-secundario desativado" aria-disabled="true">← Anterior</span>
                @else
                    <a class="botao botao-secundario" href="{{ $reservas->previousPageUrl() }}" rel="prev">← Anterior</a>
                @endif

                <span class="paginacao-info">Página {{ $reservas->currentPage() }} de {{ $reservas->lastPage() }}</span>

                @if ($reservas->hasMorePages())
                    <a class="botao botao-secundario" href="{{ $reservas->nextPageUrl() }}" rel="next">Seguinte →</a>
                @else
                    <span class="botao botao-secundario desativado" aria-disabled="true">Seguinte →</span>
                @endif
            </nav>
        @endif
    </div>
@endsection
