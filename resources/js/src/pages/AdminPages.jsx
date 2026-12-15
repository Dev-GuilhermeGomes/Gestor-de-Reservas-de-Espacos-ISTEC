import { CsrfField, FieldError } from '../components/Forms.jsx';

const spaceName = (space) => [space?.edificio, space?.nome].filter(Boolean).join(' - ');
const oldValue = (state, name, fallback = '') => state.old?.[name] ?? fallback ?? '';

function formatDate(value) {
    if (!value) {
        return '—';
    }

    return new Intl.DateTimeFormat('pt-PT', {
        dateStyle: 'short',
        timeZone: 'Europe/Lisbon',
    }).format(new Date(value));
}

function AdminPageHeading({ title, description, action }) {
    return (
        <div className="user-page-heading">
            <div>
                <h2>{title}</h2>
                <p>{description}</p>
            </div>
            {action}
        </div>
    );
}

export function AdminDashboardPage({ totalEspacos, espacosAtivos, utilizadoresAtivos, reservasPendentes }) {
    const sections = [
        ['/admin/espacos', 'Espaços', 'Cria e desativa espaços.'],
        ['/admin/equipamentos', 'Equipamentos reserváveis', 'Define o que pode ser reservado.'],
        ['/admin/utilizadores', 'Utilizadores e perfis', 'Gere perfis e acesso à plataforma.'],
        ['/admin/relatorios', 'Relatórios de utilização', 'Consulta estatísticas por período.'],
        ['/admin/exportar', 'Exportação de dados', 'Descarrega dados em CSV.'],
        ['/admin/auditoria', 'Consulta de auditoria', 'Consulta alterações administrativas.'],
        ['/gestor/ocupacao', 'Ocupação global', 'Consulta a ocupação de todos os espaços.'],
    ];

    return (
        <div className="admin-page">
            <div className="resumo">
                <div className="cartao"><strong>{totalEspacos}</strong>Espaços registados</div>
                <div className="cartao"><strong>{espacosAtivos}</strong>Espaços ativos</div>
                <div className="cartao"><strong>{utilizadoresAtivos}</strong>Utilizadores ativos</div>
                <div className="cartao"><strong>{reservasPendentes}</strong>Pedidos pendentes</div>
            </div>
            <section className="cartao">
                <AdminPageHeading title="Área da Administração" description="Acede às ferramentas de gestão do sistema." />
                <div className="admin-section-grid">
                    {sections.map(([href, title, description]) => (
                        <a className="admin-section-link" href={href} key={href}>
                            <strong>{title}</strong>
                            <span>{description}</span>
                        </a>
                    ))}
                </div>
            </section>
        </div>
    );
}

export function AdminSpacesPage({ espacos = [] }) {
    return (
        <section className="cartao">
            <AdminPageHeading
                title="Gestão de espaços"
                description="Cria espaços e consulta o seu estado e capacidade."
                action={<a className="botao botao-principal" href="/admin/espacos/criar">Criar espaço</a>}
            />
            <div className="tabela">
                <table>
                    <thead>
                        <tr><th>Espaço</th><th>Tipo</th><th>Capacidade</th><th>Equipamentos</th><th>Estado</th><th>Ações</th></tr>
                    </thead>
                    <tbody>
                        {espacos.map((space) => (
                            <tr key={space.id}>
                                <td>{spaceName(space)}</td>
                                <td>{space.tipo}</td>
                                <td>{space.capacidade}</td>
                                <td>{space.equipamentos_count}</td>
                                <td>{space.ativo ? 'Ativo' : 'Desativado'}</td>
                                <td>
                                    <a className="botao botao-secundario" href={`/admin/espacos/${space.id}/desativar`}>
                                        {space.ativo ? 'Desativar' : 'Ver estado'}
                                    </a>
                                </td>
                            </tr>
                        ))}
                        {espacos.length === 0 && <tr><td className="vazio" colSpan="6">Ainda não existem espaços.</td></tr>}
                    </tbody>
                </table>
            </div>
        </section>
    );
}

export function AdminCreateSpacePage({ state }) {
    return (
        <section className="cartao detalhes-reserva">
            <h2>Criar espaço</h2>
            <p>O espaço ficará ativo e disponível para pedidos depois de criado.</p>
            <form method="POST" action="/admin/espacos">
                <CsrfField token={state.csrfToken} />
                <div className="form-grelha">
                    <div>
                        <label htmlFor="edificio">Edifício</label>
                        <input id="edificio" name="edificio" defaultValue={oldValue(state, 'edificio', 'ISTEC')} maxLength="100" required />
                        <FieldError errors={state.errors} name="edificio" />
                    </div>
                    <div>
                        <label htmlFor="nome">Nome do espaço</label>
                        <input id="nome" name="nome" defaultValue={oldValue(state, 'nome')} maxLength="100" required />
                        <FieldError errors={state.errors} name="nome" />
                    </div>
                    <div>
                        <label htmlFor="tipo">Tipo</label>
                        <select id="tipo" name="tipo" defaultValue={oldValue(state, 'tipo')} required>
                            <option value="">Seleciona um tipo</option>
                            <option value="SALA">Sala</option>
                            <option value="LABORATORIO">Laboratório</option>
                            <option value="AUDITORIO">Auditório</option>
                            <option value="ESPACO_ESTUDO">Espaço de estudo</option>
                        </select>
                        <FieldError errors={state.errors} name="tipo" />
                    </div>
                    <div>
                        <label htmlFor="capacidade">Capacidade</label>
                        <input id="capacidade" name="capacidade" type="number" min="1" defaultValue={oldValue(state, 'capacidade', 1)} required />
                        <FieldError errors={state.errors} name="capacidade" />
                    </div>
                    <div>
                        <label htmlFor="piso">Piso</label>
                        <input id="piso" name="piso" type="number" defaultValue={oldValue(state, 'piso')} />
                        <FieldError errors={state.errors} name="piso" />
                    </div>
                </div>
                <label htmlFor="descricao">Descrição</label>
                <textarea id="descricao" name="descricao" defaultValue={oldValue(state, 'descricao')} />
                <FieldError errors={state.errors} name="descricao" />
                <div className="acoes-formulario">
                    <a className="botao botao-secundario" href="/admin/espacos">Cancelar</a>
                    <button className="botao botao-principal" type="submit">Criar espaço</button>
                </div>
            </form>
        </section>
    );
}

export function AdminDeactivateSpacePage({ espaco, reservasAtivas, state }) {
    return (
        <section className="cartao detalhes-reserva">
            <h2>Confirmação de desativação</h2>
            <p>Confirma a desativação de <strong>{spaceName(espaco)}</strong>?</p>
            {!espaco.ativo && <p className="user-event-note">Este espaço já está desativado.</p>}
            {reservasAtivas > 0 && (
                <p className="erro">
                    Existem {reservasAtivas} pedidos pendentes ou reservas aprovadas futuras. A desativação impede novas reservas,
                    mas não cancela os pedidos existentes.
                </p>
            )}
            {espaco.ativo && (
                <form method="POST" action={`/admin/espacos/${espaco.id}/desativar`}>
                    <CsrfField token={state.csrfToken} />
                    <input type="hidden" name="_method" value="PATCH" />
                    <div className="acoes-formulario">
                        <a className="botao botao-secundario" href="/admin/espacos">Cancelar</a>
                        <button className="botao botao-principal" type="submit">Confirmar desativação</button>
                    </div>
                </form>
            )}
            {!espaco.ativo && <a className="botao botao-secundario" href="/admin/espacos">Voltar aos espaços</a>}
        </section>
    );
}

export function AdminEquipmentPage({ equipamentos = [], espacos = [], state }) {
    return (
        <div className="admin-page">
            <section className="cartao">
                <AdminPageHeading title="Equipamentos reserváveis" description="Adiciona equipamentos e gere a possibilidade de reserva." />
                <form className="admin-new-equipment-form" method="POST" action="/admin/equipamentos">
                    <CsrfField token={state.csrfToken} />
                    <label htmlFor="novo-equipamento-espaco">Espaço
                        <select id="novo-equipamento-espaco" name="espaco_id" required>
                            <option value="">Seleciona um espaço</option>
                            {espacos.map((space) => <option key={space.id} value={space.id}>{spaceName(space)}</option>)}
                        </select>
                    </label>
                    <label htmlFor="novo-equipamento-nome">Nome
                        <input id="novo-equipamento-nome" name="nome" maxLength="100" required />
                    </label>
                    <label htmlFor="novo-equipamento-descricao">Descrição
                        <input id="novo-equipamento-descricao" name="descricao" />
                    </label>
                    <label htmlFor="novo-equipamento-reservavel">Reservável
                        <select id="novo-equipamento-reservavel" name="reservavel" defaultValue="1">
                            <option value="1">Sim</option>
                            <option value="0">Não</option>
                        </select>
                    </label>
                    <button className="botao botao-principal" type="submit" disabled={espacos.length === 0}>Adicionar equipamento</button>
                </form>
                <FieldError errors={state.errors} name="espaco_id" />
                <FieldError errors={state.errors} name="nome" />
                <FieldError errors={state.errors} name="reservavel" />
            </section>
            <section className="cartao">
                <h2 className="titulo-cartao">Equipamentos existentes</h2>
                <div className="tabela">
                    <table>
                        <thead><tr><th>Equipamento</th><th>Espaço</th><th>Configuração</th></tr></thead>
                        <tbody>
                            {equipamentos.map((item) => (
                                <tr key={item.id}>
                                    <td>{item.nome}</td>
                                    <td>{spaceName(item.espaco)}</td>
                                    <td>
                                        <form className="admin-inline-form" method="POST" action={`/admin/equipamentos/${item.id}`}>
                                            <CsrfField token={state.csrfToken} />
                                            <input type="hidden" name="_method" value="PATCH" />
                                            <label className="visualmente-oculto" htmlFor={`equipamento-nome-${item.id}`}>Nome do equipamento</label>
                                            <input id={`equipamento-nome-${item.id}`} name="nome" defaultValue={item.nome} maxLength="100" required />
                                            <label className="visualmente-oculto" htmlFor={`equipamento-descricao-${item.id}`}>Descrição</label>
                                            <input id={`equipamento-descricao-${item.id}`} name="descricao" defaultValue={item.descricao ?? ''} />
                                            <label className="visualmente-oculto" htmlFor={`equipamento-reservavel-${item.id}`}>Reservável</label>
                                            <select id={`equipamento-reservavel-${item.id}`} name="reservavel" defaultValue={item.reservavel ? '1' : '0'}>
                                                <option value="1">Reservável</option>
                                                <option value="0">Não reservável</option>
                                            </select>
                                            <label className="visualmente-oculto" htmlFor={`equipamento-ativo-${item.id}`}>Estado</label>
                                            <select id={`equipamento-ativo-${item.id}`} name="ativo" defaultValue={item.ativo ? '1' : '0'}>
                                                <option value="1">Ativo</option>
                                                <option value="0">Inativo</option>
                                            </select>
                                            <button className="botao botao-secundario" type="submit">Guardar</button>
                                        </form>
                                    </td>
                                </tr>
                            ))}
                            {equipamentos.length === 0 && <tr><td className="vazio" colSpan="3">Ainda não existem equipamentos.</td></tr>}
                        </tbody>
                    </table>
                </div>
            </section>
        </div>
    );
}

export function AdminUsersPage({ utilizadores = [], estadoAtual, state }) {
    return (
        <section className="cartao">
            <AdminPageHeading title="Gestão de utilizadores e perfis" description="Atribui perfis e gere o acesso dos utilizadores." />
            <div className="separadores" role="tablist" aria-label="Filtrar utilizadores">
                <a className={estadoAtual === 'TODOS' ? 'ativo' : ''} href="/admin/utilizadores?estado=TODOS">Todos</a>
                <a className={estadoAtual === 'ATIVOS' ? 'ativo' : ''} href="/admin/utilizadores?estado=ATIVOS">Ativos</a>
                <a className={estadoAtual === 'INATIVOS' ? 'ativo' : ''} href="/admin/utilizadores?estado=INATIVOS">Inativos</a>
            </div>
            <div className="tabela">
                <table>
                    <thead><tr><th>Utilizador</th><th>E-mail</th><th>Perfil</th><th>Estado</th><th>Ação</th></tr></thead>
                    <tbody>
                        {utilizadores.map((user) => (
                            <tr key={user.id}>
                                <td>{user.nome}</td>
                                <td>{user.email}</td>
                                <td colSpan="3">
                                    <form className="admin-inline-form" method="POST" action={`/admin/utilizadores/${user.id}`}>
                                        <CsrfField token={state.csrfToken} />
                                        <input type="hidden" name="_method" value="PATCH" />
                                        <label className="visualmente-oculto" htmlFor={`utilizador-perfil-${user.id}`}>Perfil de {user.nome}</label>
                                        <select id={`utilizador-perfil-${user.id}`} name="perfil" defaultValue={user.perfil}>
                                            <option value="UTILIZADOR">Utilizador</option>
                                            <option value="GESTOR_ESPACOS">Gestor de Espaços</option>
                                            <option value="ADMINISTRADOR">Administrador</option>
                                        </select>
                                        <label className="visualmente-oculto" htmlFor={`utilizador-ativo-${user.id}`}>Estado de {user.nome}</label>
                                        <select id={`utilizador-ativo-${user.id}`} name="ativo" defaultValue={user.ativo ? '1' : '0'}>
                                            <option value="1">Ativo</option>
                                            <option value="0">Inativo</option>
                                        </select>
                                        <button className="botao botao-secundario" type="submit">Guardar</button>
                                    </form>
                                </td>
                            </tr>
                        ))}
                        {utilizadores.length === 0 && <tr><td className="vazio" colSpan="5">Não há utilizadores para este filtro.</td></tr>}
                    </tbody>
                </table>
            </div>
        </section>
    );
}

export function AdminReportsPage({ inicio, fim, totalReservas, porEstado = [], porEspaco = [] }) {
    return (
        <div className="admin-page">
            <section className="cartao">
                <AdminPageHeading title="Relatórios de utilização" description="Consulta reservas e utilização por período." />
                <form className="admin-filter-form" method="GET" action="/admin/relatorios">
                    <label htmlFor="relatorio-inicio">De<input id="relatorio-inicio" name="inicio" type="date" defaultValue={inicio} required /></label>
                    <label htmlFor="relatorio-fim">Até<input id="relatorio-fim" name="fim" type="date" defaultValue={fim} min={inicio} required /></label>
                    <button className="botao botao-principal" type="submit">Atualizar relatório</button>
                </form>
                <div className="resumo"><div className="cartao"><strong>{totalReservas}</strong>Reservas no período</div></div>
            </section>
            <section className="cartao">
                <h2 className="titulo-cartao">Reservas por estado</h2>
                <div className="tabela">
                    <table><thead><tr><th>Estado</th><th>Total</th></tr></thead>
                        <tbody>
                            {porEstado.map((item) => <tr key={item.estado}><td>{item.estado}</td><td>{item.total}</td></tr>)}
                            {porEstado.length === 0 && <tr><td className="vazio" colSpan="2">Sem reservas neste período.</td></tr>}
                        </tbody>
                    </table>
                </div>
            </section>
            <section className="cartao">
                <h2 className="titulo-cartao">Espaços mais utilizados</h2>
                <div className="tabela">
                    <table><thead><tr><th>Espaço</th><th>Total de reservas</th></tr></thead>
                        <tbody>
                            {porEspaco.map((item) => <tr key={`${item.edificio}-${item.nome}`}><td>{item.edificio} - {item.nome}</td><td>{item.total}</td></tr>)}
                            {porEspaco.length === 0 && <tr><td className="vazio" colSpan="2">Sem reservas neste período.</td></tr>}
                        </tbody>
                    </table>
                </div>
            </section>
        </div>
    );
}

export function AdminExportPage({ state }) {
    return (
        <section className="cartao detalhes-reserva">
            <h2>Exportação de dados</h2>
            <p>Descarrega os dados selecionados num ficheiro CSV compatível com folhas de cálculo.</p>
            <form method="GET" action="/admin/exportar/csv">
                <label htmlFor="export-tipo">Dados a exportar</label>
                <select id="export-tipo" name="tipo" defaultValue="reservas" required>
                    <option value="reservas">Reservas</option>
                    <option value="espacos">Espaços</option>
                    <option value="equipamentos">Equipamentos</option>
                    <option value="utilizadores">Utilizadores</option>
                </select>
                <p className="admin-help">O intervalo de datas aplica-se apenas à exportação de reservas.</p>
                <div className="form-grelha">
                    <div><label htmlFor="export-inicio">Data inicial</label><input id="export-inicio" name="inicio" type="date" /></div>
                    <div><label htmlFor="export-fim">Data final</label><input id="export-fim" name="fim" type="date" /></div>
                </div>
                <FieldError errors={state.errors} name="tipo" />
                <FieldError errors={state.errors} name="fim" />
                <div className="acoes-formulario"><button className="botao botao-principal" type="submit">Exportar CSV</button></div>
            </form>
        </section>
    );
}

export function AdminAuditPage({ registos }) {
    const logs = registos?.data ?? [];

    return (
        <section className="cartao">
            <AdminPageHeading title="Consulta de auditoria" description="Registos das operações administrativas mais recentes." />
            <div className="tabela">
                <table>
                    <thead><tr><th>Data</th><th>Utilizador</th><th>Ação</th><th>Entidade</th><th>Identificador</th><th>Detalhes</th></tr></thead>
                    <tbody>
                        {logs.map((log) => (
                            <tr key={log.id}>
                                <td>{formatDate(log.ocorrido_em)}</td>
                                <td>{log.utilizador_nome ?? 'Utilizador removido'}</td>
                                <td>{log.acao}</td>
                                <td>{log.entidade}</td>
                                <td>{log.entidade_id ?? '—'}</td>
                                <td>{typeof log.detalhes === 'string' ? log.detalhes : JSON.stringify(log.detalhes ?? {})}</td>
                            </tr>
                        ))}
                        {logs.length === 0 && <tr><td className="vazio" colSpan="6">Ainda não existem registos de auditoria.</td></tr>}
                    </tbody>
                </table>
            </div>
            {registos?.links && (
                <nav className="admin-pagination" aria-label="Paginação da auditoria">
                    {registos.links.map((link, index) => (
                        <a
                            key={`${link.label}-${index}`}
                            className={link.active ? 'ativo' : ''}
                            href={link.url ?? undefined}
                            aria-disabled={!link.url}
                        >{link.label.replace('&laquo;', '«').replace('&raquo;', '»')}</a>
                    ))}
                </nav>
            )}
        </section>
    );
}
