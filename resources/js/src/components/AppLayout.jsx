import { CsrfField, ServerErrors } from './Forms.jsx';
import Brand from './Brand.jsx';

const roleNames = {
    UTILIZADOR: 'Utilizador',
    GESTOR_ESPACOS: 'Gestor de Espaços',
    ADMINISTRADOR: 'Administrador',
};

function NavigationLink({ href, children }) {
    const active = window.location.pathname === href
        || (href !== '/painel' && href !== '/admin' && href !== '/gestor' && window.location.pathname.startsWith(`${href}/`))
        || (href === '/gestor' && window.location.pathname.startsWith('/gestor/pedidos/'));

    return <a className={active ? 'ativo' : ''} href={href}>{children}</a>;
}

export default function AppLayout({ user, state, title, children }) {
    const managesSpaces = ['GESTOR_ESPACOS', 'ADMINISTRADOR'].includes(user?.perfil);
    const isAdmin = user?.perfil === 'ADMINISTRADOR';
    const isCustomer = user?.perfil === 'UTILIZADOR';
    const content = (
        <>
            {state.flash.success && <p className="sucesso">{state.flash.success}</p>}
            <ServerErrors errors={state.errors} />
            {children}
        </>
    );

    if (isCustomer) {
        return (
            <div className="cliente-shell">
                <header className="cliente-nav">
                    <a className="cliente-marca" href="/painel" aria-label="Gestor de Reservas de Espaços — início">
                        <Brand inverse compact />
                    </a>
                    <nav aria-label="Navegação principal">
                        <NavigationLink href="/painel">Início</NavigationLink>
                        <NavigationLink href="/utilizador/reservar">Reservar espaço</NavigationLink>
                        <NavigationLink href="/utilizador/reservas">As minhas reservas</NavigationLink>
                        <NavigationLink href="/utilizador/conta">A minha conta</NavigationLink>
                        <NavigationLink href="/utilizador/seguranca">Segurança</NavigationLink>
                    </nav>
                    <div className="cliente-conta">
                        <span className="cliente-nome">{user?.nome}</span>
                        <form method="POST" action="/logout">
                            <CsrfField token={state.csrfToken} />
                            <button className="cliente-sair" type="submit">Terminar sessão</button>
                        </form>
                    </div>
                </header>
                <div className="cliente-content">
                    <header className="cliente-header">
                        <h1>{title}</h1>
                    </header>
                    <main className="cliente-main">{content}</main>
                    <footer className="cliente-rodape">© {new Date().getFullYear()} ISTEC · Gestor de Reservas</footer>
                </div>
            </div>
        );
    }

    return (
        <div className="painel">
            <aside className="lateral">
                <div className="lateral-logo">
                    <Brand inverse compact />
                </div>
                <nav>
                    <NavigationLink href="/painel">Início</NavigationLink>
                    <NavigationLink href="/utilizador/reservar">Reservar espaço</NavigationLink>
                    <NavigationLink href="/utilizador/seguranca">Segurança da conta</NavigationLink>
                    <span className="breve">As minhas reservas</span>

                    {managesSpaces && (
                        <>
                            <span className="grupo">Gestor de Espaços</span>
                            <NavigationLink href="/gestor">Pedidos</NavigationLink>
                            <NavigationLink href="/gestor/ocupacao">Ocupação global</NavigationLink>
                            <NavigationLink href="/gestor/indisponibilidades">Indisponibilidades</NavigationLink>
                            <NavigationLink href="/gestor/salas">Salas</NavigationLink>
                            <span className="breve">Regras de utilização</span>
                        </>
                    )}

                    {isAdmin && (
                        <>
                            <span className="grupo">Administração</span>
                            <NavigationLink href="/admin">Painel</NavigationLink>
                            <NavigationLink href="/admin/espacos">Espaços</NavigationLink>
                            <NavigationLink href="/admin/equipamentos">Equipamentos</NavigationLink>
                            <NavigationLink href="/admin/utilizadores">Utilizadores e perfis</NavigationLink>
                            <NavigationLink href="/admin/relatorios">Relatórios</NavigationLink>
                            <NavigationLink href="/admin/exportar">Exportar dados</NavigationLink>
                            <NavigationLink href="/admin/auditoria">Auditoria</NavigationLink>
                            <NavigationLink href="/gestor/ocupacao">Ocupação global</NavigationLink>
                        </>
                    )}
                    <span className="grupo">Conta</span>
                    <NavigationLink href="/utilizador/conta">Gestão da conta</NavigationLink>
                </nav>
                <div className="lateral-fim">
                    {user?.nome}
                    <form method="POST" action="/logout">
                        <CsrfField token={state.csrfToken} />
                        <button className="btn" type="submit">Sair</button>
                    </form>
                </div>
            </aside>
            <div className="corpo">
                <header className="topo">
                    <h1>{title}</h1>
                    <span className="etiqueta">{roleNames[user?.perfil] ?? user?.perfil}</span>
                </header>
                <main>
                    {content}
                </main>
                <footer className="rodape">
                    <span>© {new Date().getFullYear()}</span>
                </footer>
            </div>
        </div>
    );
}
