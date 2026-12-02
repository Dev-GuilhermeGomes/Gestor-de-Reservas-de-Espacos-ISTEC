@php
    $u = auth()->user();
    $nomes = ['UTILIZADOR' => 'Utilizador', 'GESTOR_ESPACOS' => 'Gestor de Espaços', 'ADMINISTRADOR' => 'Administrador'];
    $ativo = fn (string ...$rotas): string => request()->routeIs(...$rotas) ? 'ativo' : '';
@endphp
{{-- Mesmo aspeto de resources/js/src/components/AppLayout.jsx, até estas páginas passarem a React. --}}
<!DOCTYPE html>
<html lang="pt-PT">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('titulo') · Reservas ISTEC</title>
    @vite(['resources/css/app.css'])
    <link rel="stylesheet" href="/css/istec.css">
</head>
<body>
    @if ($u->perfil === 'UTILIZADOR')
        <div class="cliente-shell">
            <header class="cliente-nav">
                <a class="cliente-marca" href="/painel" aria-label="Gestor de Reservas de Espaços — início"><x-marca /></a>
                <nav aria-label="Navegação principal">
                    <a class="{{ $ativo('novaReserva') }}" href="{{ route('novaReserva') }}">Espaços</a>
                    <a class="{{ $ativo('reservas.index', 'alterarReserva') }}" href="{{ route('reservas.index') }}">As minhas reservas</a>
                </nav>
                <div class="cliente-conta">
                    <span class="cliente-nome">{{ $u->nome }}</span>
                    <form method="POST" action="/logout">
                        @csrf
                        <button class="cliente-sair" type="submit">Sair</button>
                    </form>
                </div>
            </header>
            <main class="cliente-main">
                <h1 class="visualmente-oculto">@yield('titulo')</h1>
                <x-alertas />
                @yield('conteudo')
            </main>
            <footer class="cliente-rodape">© {{ now()->year }} ISTEC · Gestor de Reservas</footer>
        </div>
    @else
        <div class="painel painel-reservas">
            <aside class="lateral">
                <div class="lateral-logo"><x-marca /></div>
                <nav aria-label="Navegação principal">
                    <a href="/painel">Início</a>
                    <a class="{{ $ativo('novaReserva') }}" href="{{ route('novaReserva') }}">Reservar espaço</a>
                    <a class="{{ $ativo('reservas.index', 'alterarReserva') }}" href="{{ route('reservas.index') }}">As minhas reservas</a>

                    <span class="grupo">Gestor de Espaços</span>
                    <a href="/gestor">Pedidos</a>
                    <a href="/gestor/ocupacao">Ocupação global</a>
                    <a href="/gestor/indisponibilidades">Indisponibilidades</a>
                    <a href="/gestor/salas">Salas</a>
                    <span class="breve">Regras de utilização</span>

                    <span class="grupo">Administração</span>
                    <a href="/admin">Painel</a>
                    <span class="breve">Espaços e recursos</span>
                    <span class="breve">Relatórios</span>
                </nav>
                <div class="lateral-fim">
                    {{ $u->nome }}
                    <form method="POST" action="/logout">
                        @csrf
                        <button class="btn" type="submit">Sair</button>
                    </form>
                </div>
            </aside>
            <div class="corpo">
                <header class="topo">
                    <h1>@yield('titulo')</h1>
                    <span class="etiqueta">{{ $nomes[$u->perfil] ?? $u->perfil }}</span>
                </header>
                <main>
                    <x-alertas />
                    @yield('conteudo')
                </main>
                <footer class="rodape"><span>© {{ now()->year }}</span></footer>
            </div>
        </div>
    @endif
</body>
</html>
