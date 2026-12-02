import { CsrfField, ServerErrors } from './Forms.jsx';

const navigation = [
    { label: 'Espaços', href: '/admin/espacos' },
    { label: 'Equipamentos reserváveis', href: '/admin/equipamentos' },
    { label: 'Utilizadores e perfis', href: '/admin/utilizadores' },
    { label: 'Ocupação global', href: '/admin/ocupacao' },
    { label: 'Relatórios', href: '/admin/relatorios' },
    { label: 'Exportação de dados', href: '/admin/exportacao' },
    { label: 'Auditoria', href: '/admin/auditoria' },
];

export default function AdminLayout({ user, state, title, children }) {
    const path = window.location.pathname;

    return (
        <div className="admin-layout">
            <header className="admin-topbar">
                <a className="admin-wordmark" href="/admin/espacos">ISTEC</a>
                <span className="admin-topbar-title">{title}</span>
                <span className="admin-role">Administrador</span>
            </header>
            <aside className="admin-sidebar">
                <nav aria-label="Navegação da administração">
                    <span className="admin-nav-group">Administração</span>
                    {navigation.map((item) => {
                        const active = path === item.href
                            || (item.href === '/admin/espacos' && (path === '/admin' || path.startsWith(`${item.href}/`)))
                            || (item.href !== '/admin/espacos' && path.startsWith(`${item.href}/`));

                        return (
                            <a className={active ? 'ativo' : ''} href={item.href} key={item.href}>
                                {item.label}
                            </a>
                        );
                    })}
                    <a href="/gestor">Pedidos de reserva</a>
                </nav>
                <div className="admin-sidebar-footer">
                    <span>{user?.nome}</span>
                    <form method="POST" action="/logout">
                        <CsrfField token={state.csrfToken} />
                        <button type="submit">Sair</button>
                    </form>
                </div>
            </aside>
            <main className="admin-main">
                {state.flash.success && <p className="sucesso">{state.flash.success}</p>}
                <ServerErrors errors={state.errors} />
                {children}
            </main>
        </div>
    );
}
