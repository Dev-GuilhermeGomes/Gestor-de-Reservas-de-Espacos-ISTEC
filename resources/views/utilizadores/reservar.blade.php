@extends('layouts.app')

@section('titulo', 'Reservar espaço')

@section('conteudo')
    <x-cabecalho-pagina etiqueta="RESERVAR ESPAÇO" titulo="Escolhe o espaço e a hora." texto="Toca num horário livre da agenda ou preenche o pedido." />

    <form id="filtros" class="reservar-filtros" method="GET" action="{{ route('novaReserva') }}">

        <div> 
            <label for="filtro-espaco">Sala</label>
            <select id="filtro-espaco" name="filtro_espaco_id">
                <option value="">Todas as salas</option>
                @foreach ($espacos as $espaco)
                    <option value="{{ $espaco->id }}" @selected(($filtros['filtro_espaco_id'] ?? null) == $espaco->id)>{{ $espaco->nome }}</option>
                @endforeach
            </select>
        </div>

        <div>
            <label for="filtro-tipo">Tipo de espaço</label>
            <select id="filtro-tipo" name="tipo">
                <option value="">Todos</option>
                @foreach ($tiposEspaco as $tipo)
                    <option value="{{ $tipo }}" @selected(($filtros['tipo'] ?? null) === $tipo)>{{ Str::of($tipo)->replace('_', ' ')->lower()->ucfirst() }}</option>
                @endforeach
            </select>
        </div>

        <div>
            <label for="filtro-capacidade">Capacidade mínima</label>
            <input id="filtro-capacidade" name="capacidade_minima" type="number" min="1" value="{{ $filtros['capacidade_minima'] ?? '' }}">
        </div>
    </form>
    
     <div class="reservar-layout">
        <section class="cartao agenda-cartao" aria-label="Disponibilidade em {{ $data->format('d/m/Y') }}">
            @if ($espacosAgenda->isEmpty())
                <p class="vazio">Não há espaços com estes filtros.</p>
            @else
                <div class="agenda" style="--horas: {{ count($horas) }}">
                    <div class="agenda-eixo">
                        @foreach ($horas as $hora)
                            <span>{{ sprintf('%02d:00', $hora) }}</span>
                        @endforeach
                    </div>

                    @foreach ($espacosAgenda as $espaco)
                        <div class="agenda-coluna">
                            <h3>{{ $espaco->nome }}</h3>
                            <div class="agenda-horarios" data-espaco="{{ $espaco->id }}">
                                @foreach ($reservas->where('espaco_id', $espaco->id) as $reserva)
                                    <x-agenda-bloco tipo="ocupado" :inicio="$reserva->inicio" :fim="$reserva->fim" :$inicioAgenda :$fimAgenda>
                                        {{ $nomesTipos[$reserva->tipo_utilizacao_id] }} · ocupado
                                    </x-agenda-bloco>
                                @endforeach

                                @foreach ($indisponibilidades->where('espaco_id', $espaco->id) as $indisponibilidade)
                                    <x-agenda-bloco tipo="indisponivel" :inicio="$indisponibilidade->inicio" :fim="$indisponibilidade->fim" :$inicioAgenda :$fimAgenda>
                                        {{ $indisponibilidade->motivo }} · indisponível
                                    </x-agenda-bloco>
                                @endforeach
                            </div>
                        </div>
                    @endforeach
                </div>
            @endif
        </section>
        <section class="cartao pedido-cartao">
            <h2 class="titulo-cartao">Pedido de reserva</h2>
            <p>Escolhe um horário e preenche os dados da reserva.</p>

            <form id="pedido" method="POST" action="{{ route('reservar') }}">
                @csrf

                <label for="data">Data</label>
                <input id="data" name="data" type="date" required value="{{ old('data', $data->toDateString()) }}">

                <label for="hora_inicio">Hora de início</label>
                <input id="hora_inicio" name="hora_inicio" type="time" required value="{{ old('hora_inicio', request('hora_inicio')) }}">
                <x-erro-campo campo="inicio" />

                <label for="hora_fim">Hora de fim</label>
                <input id="hora_fim" name="hora_fim" type="time" required value="{{ old('hora_fim', request('hora_fim')) }}">
                <x-erro-campo campo="fim" />

                <label for="espaco_id">Sala</label>
                <select id="espaco_id" name="espaco_id" required>
                    @foreach ($espacos as $espaco)
                        <option value="{{ $espaco->id }}" @selected($espacoSelecionado == $espaco->id)>{{ $espaco->nome }}</option>
                    @endforeach
                </select>
                <x-erro-campo campo="espaco_id" />

                <label for="tipo_utilizacao_id">Finalidade da reserva</label>
                <select id="tipo_utilizacao_id" name="tipo_utilizacao_id" required>
                    <option value="">Escolhe</option>
                    @foreach ($nomesTipos as $id => $nome)
                        <option value="{{ $id }}" @selected(old('tipo_utilizacao_id', request('tipo_utilizacao_id')) == $id)>{{ $nome }}</option>
                    @endforeach
                </select>
                <x-erro-campo campo="tipo_utilizacao_id" />

                <label for="motivo">Motivo</label>
                <input id="motivo" name="motivo" type="text" maxlength="255" required value="{{ old('motivo', request('motivo')) }}">
                <x-erro-campo campo="motivo" />

                <label for="participantes">Número de participantes</label>
                <input id="participantes" name="participantes" type="number" min="1" required value="{{ old('participantes', request('participantes')) }}">
                <x-erro-campo campo="participantes" />

                <button class="btn" type="submit">Reservar</button>
            </form>

            <p>O pedido fica pendente de aprovação pelo gestor.</p>
        </section>
    </div>

    <script>
        const filtros = document.getElementById('filtros');
        const pedido = document.getElementById('pedido');
        const { data, hora_inicio: inicio, hora_fim: fim, espaco_id: sala } = pedido.elements;
        const ABERTURA = {{ $horas[0] }} * 60;
        const FECHO = ABERTURA + {{ count($horas) }} * 60;

        function paraMinutos(hora) {
            const [h, m] = hora.split(':').map(Number);
            return h * 60 + m;
        }

        function paraHora(minutos) {
            const h = String(Math.floor(minutos / 60)).padStart(2, '0');
            const m = String(minutos % 60).padStart(2, '0');
            return `${h}:${m}`;
        }

        // recarrega com os filtros e com o que ja foi escrito no pedido
        function recarregar() {
            const parametros = new URLSearchParams(new FormData(filtros));
            for (const [nome, valor] of new FormData(pedido)) {
                if (!['_token', 'inicio', 'fim'].includes(nome)) {
                    parametros.set(nome, valor);
                }
            }
            location.assign(`${filtros.action}?${parametros}`);
        }

        function desenharSelecao() {
            document.querySelector('.agenda-bloco--selecao')?.remove();

            const coluna = document.querySelector(`[data-espaco="${sala.value}"]`);
            if (!coluna || !inicio.value || !fim.value) {
                return;
            }

            const de = Math.max(paraMinutos(inicio.value), ABERTURA);
            const ate = Math.min(paraMinutos(fim.value), FECHO);
            if (ate <= de) {
                return;
            }

            const bloco = document.createElement('div');
            bloco.className = 'agenda-bloco agenda-bloco--selecao';
            bloco.style.setProperty('--inicio', de - ABERTURA);
            bloco.style.setProperty('--duracao', ate - de);
            bloco.textContent = `A tua seleção · ${inicio.value}–${fim.value}`;
            coluna.append(bloco);
        }

        function escolherNaAgenda(evento) {
            const coluna = evento.currentTarget;
            if (evento.target !== coluna) {
                return; // clicou num bloco ocupado, nao num espaco livre
            }

            const caixa = coluna.getBoundingClientRect();
            const minutos = ((evento.clientY - caixa.top) / caixa.height) * (FECHO - ABERTURA);
            const de = ABERTURA + Math.floor(minutos / 30) * 30; // arredonda a meia hora

            sala.value = coluna.dataset.espaco;
            inicio.value = paraHora(de);
            fim.value = paraHora(Math.min(de + 60, FECHO));
            desenharSelecao();
        }

        // o servidor espera inicio e fim com data e hora juntas
        pedido.addEventListener('formdata', (evento) => {
            evento.formData.set('inicio', `${data.value}T${inicio.value}`);
            evento.formData.set('fim', `${data.value}T${fim.value}`);
        });
        filtros.addEventListener('change', recarregar);
        data.addEventListener('change', () => data.value && recarregar());
        [inicio, fim, sala].forEach((campo) => campo.addEventListener('change', desenharSelecao));
        document.querySelectorAll('.agenda-horarios').forEach((coluna) => coluna.addEventListener('click', escolherNaAgenda));
        desenharSelecao();
    </script>
@endsection
