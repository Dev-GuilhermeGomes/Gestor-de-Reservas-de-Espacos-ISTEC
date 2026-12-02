@extends('layouts.app')

@section('titulo', 'As minhas reservas')

@section('conteudo')
    <x-alertas />

    <div class="cartao reservas-cartao">
        <div class="reservas-filtros">
            <nav class="separadores" aria-label="Estado das reservas">
                @foreach (['aprovadas' => 'Aprovados', 'recusadas' => 'Recusados', 'todos' => 'Todos'] as $valor => $rotulo)
                    <a href="{{ route('reservas.index', ['filtro' => $valor]) }}"
                       class="{{ $filtro === $valor ? 'ativo' : '' }}"
                       aria-current="{{ $filtro === $valor ? 'page' : 'false' }}">{{ $rotulo }}</a>
                @endforeach
            </nav>
        </div>

        <div class="tabela">
            <table>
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
                            <td>{{ $reserva->espaco->nome }}</td>
                            <td>{{ $reserva->inicio->format('d/m/Y') }}</td>
                            <td>{{ $reserva->inicio->format('H:i') }}–{{ $reserva->fim->format('H:i') }}</td>
                            <td>{{ $reserva->motivo }}</td>
                            <td>
                                <span class="estado-reserva estado-reserva--{{ strtolower($reserva->estado->value) }}">
                                    {{ $reserva->estado->label() }}
                                </span>
                            </td>
                            <td>
                                @can('update', $reserva)
                                    <div class="acoes-reserva">
                                        <a class="btn btn-reserva" href="{{ route('alterarReserva', $reserva) }}">Alterar</a>
                                        <form action="{{ route('cancelarReserva', $reserva) }}" method="POST">
                                            @csrf
                                            @method('DELETE')
                                            <button class="btn btn-cancelar" type="submit">Cancelar</button>
                                        </form>
                                    </div>
                                @endcan
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td class="vazio" colspan="6">Ainda não tem reservas para apresentar.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if ($reservas->hasPages())
            <nav class="paginacao" aria-label="Páginas de reservas">
                @if ($reservas->onFirstPage())
                    <span class="btn btn-cancelar desativado" aria-disabled="true">← Anterior</span>
                @else
                    <a class="btn btn-cancelar" href="{{ $reservas->previousPageUrl() }}" rel="prev">← Anterior</a>
                @endif

                <span class="paginacao-info">Página {{ $reservas->currentPage() }} de {{ $reservas->lastPage() }}</span>

                @if ($reservas->hasMorePages())
                    <a class="btn btn-cancelar" href="{{ $reservas->nextPageUrl() }}" rel="next">Seguinte →</a>
                @else
                    <span class="btn btn-cancelar desativado" aria-disabled="true">Seguinte →</span>
                @endif
            </nav>
        @endif
    </div>
@endsection
