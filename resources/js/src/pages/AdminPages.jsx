import { CsrfField } from '../components/Forms.jsx';

const profileNames = {
    UTILIZADOR: 'Utilizador',
    GESTOR_ESPACOS: 'Gestor de espaços',
    ADMINISTRADOR: 'Administrador',
};

const spaceTypes = {
    SALA: 'Sala',
    LABORATORIO: 'Laboratório',
    AUDITORIO: 'Auditório',
    ESPACO_ESTUDO: 'Espaço de estudo',
};

function PageHeading({ title, description, action }) {
    return (
        <div className="admin-page-heading">
            <div>
                <h2>{title}</h2>
                {description && <p>{description}</p>}
            </div>
            {action}
        </div>
    );
}

function Stats({ items }) {
    return (
        <div className="admin-stats">
            {items.map(([label, value, note]) => (
                <article className="admin-stat" key={label}>
                    <span>{label}</span>
                    <strong>{value}</strong>
                    {note && <small>{note}</small>}
                </article>
            ))}
        </div>
    );
}

function Status({ active, children }) {
    return <span className={`admin-status ${active ? 'is-active' : 'is-inactive'}`}>{children}</span>;
}

function Pagination({ data }) {
    if (!data || data.last_page < 2) {
        return null;
    }

    return (
        <nav className="admin-pagination" aria-label="Paginação">
            <span>Página {data.current_page} de {data.last_page}</span>
            <div>
                {data.prev_page_url && <a className="admin-button secondary" href={data.prev_page_url}>Anterior</a>}
                {data.next_page_url && <a className="admin-button secondary" href={data.next_page_url}>Seguinte</a>}
            </div>
        </nav>
    );
}

function Field({ label, name, defaultValue, type = 'text', required = false, ...props }) {
    return (
        <label className="admin-field">
            <span>{label}</span>
            <input name={name} type={type} defaultValue={defaultValue ?? ''} required={required} {...props} />
        </label>
    );
}

function SelectField({ label, name, defaultValue, children, required = false }) {
    return (
        <label className="admin-field">
            <span>{label}</span>
            <select name={name} defaultValue={defaultValue ?? ''} required={required}>{children}</select>
        </label>
    );
}

function TextAreaField({ label, name, defaultValue, rows = 3 }) {
    return (
        <label className="admin-field admin-field-wide">
            <span>{label}</span>
            <textarea name={name} defaultValue={defaultValue ?? ''} rows={rows} />
        </label>
    );
}

function MethodAndToken({ state, method }) {
    return (
        <>
            <CsrfField token={state.csrfToken} />
            {method && <input type="hidden" name="_method" value={method} />}
        </>
    );
}

function CsvLink({ type = 'reservas' }) {
    return <a className="admin-button secondary" href={`/admin/exportar/${type}${window.location.search}`}>Exportar CSV</a>;
}

function EmptyRow({ columns, message }) {
    return <tr><td className="admin-empty" colSpan={columns}>{message}</td></tr>;
}

function SpacesPage({ state, espacos, espacoEditando, responsaveis, totalEspacos, espacosAtivos, espacosDesativados, filtros = {} }) {
    const old = state.old ?? {};
    const editing = Boolean(espacoEditando);
    const managerId = espacoEditando?.gestores?.[0]?.id;

    return (
        <>
            <PageHeading
                title="Gestão de espaços"
                description="Crie, atualize e desative espaços sem perder o histórico de utilização."
                action={<div className="admin-actions"><CsvLink type="espacos" /><a className="admin-button primary" href="/admin/espacos?novo=1">+ Novo espaço</a></div>}
            />
            <Stats items={[
                ['Total de espaços', totalEspacos, `${espacosDesativados} desativados`],
                ['Ativos', espacosAtivos, 'Recebem novos pedidos'],
                ['Desativados', espacosDesativados, 'Histórico preservado'],
            ]} />
            <section className="admin-card">
                <h3>Pesquisar catálogo</h3>
                <form className="admin-filter-row" method="GET" action="/admin/espacos">
                    <Field label="Pesquisar por nome, edifício ou responsável" name="q" defaultValue={filtros.q} placeholder="Pesquisar espaços" />
                    <SelectField label="Estado" name="estado" defaultValue={filtros.estado ?? 'todos'}>
                        <option value="todos">Todos os estados</option><option value="ativo">Ativo</option><option value="inativo">Desativado</option>
                    </SelectField>
                    <Field label="Capacidade mínima" name="capacidade" type="number" min="1" defaultValue={filtros.capacidade} />
                    <button className="admin-button secondary" type="submit">Filtrar</button>
                    <a className="admin-button secondary" href="/admin/espacos">Limpar</a>
                </form>
                <div className="admin-table-wrap">
                    <table>
                        <thead><tr><th>Espaço</th><th>Localização</th><th>Capacidade</th><th>Responsável</th><th>Estado</th><th>Ações</th></tr></thead>
                        <tbody>
                            {espacos.data.length === 0 && <EmptyRow columns={6} message="Não foram encontrados espaços." />}
                            {espacos.data.map((espaco) => (
                                <tr key={espaco.id}>
                                    <td><strong>{espaco.nome}</strong><small>{spaceTypes[espaco.tipo] ?? espaco.tipo}</small></td>
                                    <td>{espaco.edificio}<small>Piso {espaco.piso ?? '—'}</small></td>
                                    <td>{espaco.capacidade}</td>
                                    <td>{espaco.gestores?.[0]?.nome ?? 'Sem responsável'}</td>
                                    <td><Status active={espaco.ativo}>{espaco.ativo ? 'Ativo' : 'Desativado'}</Status></td>
                                    <td>
                                        <div className="admin-row-actions">
                                            <a className="admin-button small secondary" href={`/admin/espacos?editar=${espaco.id}`}>Editar</a>
                                            <a className="admin-button small secondary" href={`/admin/espacos/${espaco.id}/historico`}>Histórico</a>
                                            {espaco.ativo ? (
                                                <form method="POST" action={`/admin/espacos/${espaco.id}/desativar`} onSubmit={(event) => {
                                                    if (!window.confirm('Desativar este espaço? O histórico será mantido e deixará de receber novos pedidos.')) {
                                                        event.preventDefault();
                                                    }
                                                }}>
                                                    <CsrfField token={state.csrfToken} />
                                                    <button className="admin-button small danger" type="submit">Desativar</button>
                                                </form>
                                            ) : (
                                                <form method="POST" action={`/admin/espacos/${espaco.id}/ativar`}>
                                                    <CsrfField token={state.csrfToken} />
                                                    <button className="admin-button small secondary" type="submit">Reativar</button>
                                                </form>
                                            )}
                                        </div>
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
                <Pagination data={espacos} />
            </section>

            <section className="admin-card">
                <div className="admin-card-heading">
                    <div><h3>{editing ? 'Editar espaço' : 'Registar espaço'}</h3><p>Campos obrigatórios: nome, localização e capacidade positiva.</p></div>
                    <span className="admin-requirement">RF-19</span>
                </div>
                <form className="admin-form-grid" method="POST" action={editing ? `/admin/espacos/${espacoEditando.id}` : '/admin/espacos'}>
                    <MethodAndToken state={state} method={editing ? 'PUT' : null} />
                    <Field label="Nome do espaço" name="nome" required defaultValue={old.nome ?? espacoEditando?.nome} />
                    <Field label="Edifício / localização" name="edificio" required defaultValue={old.edificio ?? espacoEditando?.edificio} />
                    <SelectField label="Tipo de espaço" name="tipo" defaultValue={old.tipo ?? espacoEditando?.tipo ?? 'SALA'} required>
                        {Object.entries(spaceTypes).map(([value, name]) => <option value={value} key={value}>{name}</option>)}
                    </SelectField>
                    <Field label="Piso" name="piso" type="number" defaultValue={old.piso ?? espacoEditando?.piso} />
                    <Field label="Capacidade" name="capacidade" type="number" min="1" required defaultValue={old.capacidade ?? espacoEditando?.capacidade} />
                    <SelectField label="Responsável" name="responsavel_id" defaultValue={old.responsavel_id ?? managerId ?? ''}>
                        <option value="">Sem responsável</option>
                        {responsaveis.map((responsavel) => <option value={responsavel.id} key={responsavel.id}>{responsavel.nome}</option>)}
                    </SelectField>
                    <SelectField label="Estado" name="ativo" defaultValue={String(Number(old.ativo ?? (espacoEditando?.ativo ?? true)))} required>
                        <option value="1">Ativo</option><option value="0">Desativado</option>
                    </SelectField>
                    <TextAreaField label="Descrição e recursos" name="descricao" defaultValue={old.descricao ?? espacoEditando?.descricao} />
                    <div className="admin-form-actions admin-field-wide">
                        <a className="admin-button secondary" href="/admin/espacos">Cancelar</a>
                        <button className="admin-button primary" type="submit">{editing ? 'Guardar alterações' : 'Guardar espaço'}</button>
                    </div>
                </form>
            </section>
        </>
    );
}

function SpaceHistoryPage({ espaco, reservas }) {
    return (
        <>
            <PageHeading title="Histórico do espaço" description={`${espaco.nome} · ${espaco.edificio} · Piso ${espaco.piso ?? '—'}`} action={<a className="admin-button secondary" href="/admin/espacos">Voltar</a>} />
            <Stats items={[
                ['Estado atual', espaco.ativo ? 'Ativo' : 'Desativado', espaco.ativo ? 'Recebe pedidos' : 'Novos pedidos bloqueados'],
                ['Capacidade', espaco.capacidade, 'Lugares'],
                ['Reservas registadas', reservas.total, 'Histórico mantido'],
            ]} />
            {!espaco.ativo && <p className="admin-notice">O espaço está desativado. As reservas anteriores permanecem disponíveis para consulta.</p>}
            <section className="admin-card">
                <h3>Histórico de utilização</h3>
                <div className="admin-table-wrap">
                    <table>
                        <thead><tr><th>Reserva / utilização</th><th>Data e hora</th><th>Utilizador</th><th>Participantes</th><th>Estado</th></tr></thead>
                        <tbody>
                            {reservas.data.length === 0 && <EmptyRow columns={5} message="Ainda não existem reservas para este espaço." />}
                            {reservas.data.map((reserva) => (
                                <tr key={reserva.id}>
                                    <td>Reserva #{reserva.id}<small>{reserva.motivo}</small></td>
                                    <td>{new Date(reserva.inicio).toLocaleString('pt-PT')}<small>{new Date(reserva.fim).toLocaleTimeString('pt-PT', { hour: '2-digit', minute: '2-digit' })}</small></td>
                                    <td>{reserva.utilizador?.nome ?? '—'}</td>
                                    <td>{reserva.participantes}</td>
                                    <td><Status active={reserva.estado === 'APROVADA'}>{reserva.estado}</Status></td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
                <Pagination data={reservas} />
            </section>
            <section className="admin-card admin-readonly"><strong>Dados do espaço</strong><p>{espaco.descricao || 'Sem descrição.'}</p><p>Este ecrã é de consulta. Desativar um espaço não elimina reservas nem o respetivo histórico.</p></section>
        </>
    );
}

function EquipmentPage({ state, equipamentos, equipamentoEditando, espacos, totalEquipamentos, equipamentosAtivos, equipamentosReservaveis, filtros = {} }) {
    const old = state.old ?? {};
    const editing = Boolean(equipamentoEditando);

    return (
        <>
            <PageHeading
                title="Gestão de equipamentos reserváveis"
                description="Associe equipamentos a um espaço ou mantenha-os autónomos."
                action={<div className="admin-actions"><CsvLink type="equipamentos" /><a className="admin-button primary" href="/admin/equipamentos?novo=1">+ Novo equipamento</a></div>}
            />
            <Stats items={[
                ['Total de equipamentos', totalEquipamentos],
                ['Ativos', equipamentosAtivos, 'Disponíveis para inclusão em pedidos'],
                ['Reserváveis', equipamentosReservaveis, 'Ativos e disponíveis'],
            ]} />
            <section className="admin-card">
                <h3>Pesquisar catálogo</h3>
                <form className="admin-filter-row" method="GET" action="/admin/equipamentos">
                    <Field label="Pesquisar equipamento ou espaço" name="q" defaultValue={filtros.q} />
                    <SelectField label="Estado" name="estado" defaultValue={filtros.estado ?? 'todos'}>
                        <option value="todos">Todos os estados</option><option value="ativo">Ativo</option><option value="inativo">Desativado</option>
                    </SelectField>
                    <SelectField label="Reservabilidade" name="reservavel" defaultValue={filtros.reservavel ?? 'todos'}>
                        <option value="todos">Todos</option><option value="sim">Reservável</option><option value="nao">Não reservável</option>
                    </SelectField>
                    <button className="admin-button secondary" type="submit">Filtrar</button>
                    <a className="admin-button secondary" href="/admin/equipamentos">Limpar</a>
                </form>
                <div className="admin-table-wrap">
                    <table>
                        <thead><tr><th>Equipamento</th><th>Espaço associado</th><th>Reservável</th><th>Estado</th><th>Ações</th></tr></thead>
                        <tbody>
                            {equipamentos.data.length === 0 && <EmptyRow columns={5} message="Não foram encontrados equipamentos." />}
                            {equipamentos.data.map((equipamento) => (
                                <tr key={equipamento.id}>
                                    <td><strong>{equipamento.nome}</strong><small>{equipamento.descricao}</small></td>
                                    <td>{equipamento.espaco ? `${equipamento.espaco.edificio} · ${equipamento.espaco.nome}` : 'Autónomo'}</td>
                                    <td><Status active={equipamento.reservavel}>{equipamento.reservavel ? 'Sim' : 'Não'}</Status></td>
                                    <td><Status active={equipamento.ativo}>{equipamento.ativo ? 'Ativo' : 'Desativado'}</Status></td>
                                    <td><a className="admin-button small secondary" href={`/admin/equipamentos?editar=${equipamento.id}`}>Editar</a></td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
                <Pagination data={equipamentos} />
            </section>
            <section className="admin-card">
                <div className="admin-card-heading">
                    <div><h3>{editing ? 'Editar equipamento' : 'Registar equipamento'}</h3><p>Os equipamentos inativos deixam de poder ser associados a novas reservas.</p></div>
                    <span className="admin-requirement">RF-20</span>
                </div>
                <form className="admin-form-grid" method="POST" action={editing ? `/admin/equipamentos/${equipamentoEditando.id}` : '/admin/equipamentos'}>
                    <MethodAndToken state={state} method={editing ? 'PUT' : null} />
                    <Field label="Nome do equipamento" name="nome" required defaultValue={old.nome ?? equipamentoEditando?.nome} />
                    <SelectField label="Espaço associado" name="espaco_id" defaultValue={old.espaco_id ?? equipamentoEditando?.espaco_id ?? ''}>
                        <option value="">Autónomo</option>
                        {espacos.map((espaco) => <option key={espaco.id} value={espaco.id}>{espaco.edificio} · {espaco.nome}</option>)}
                    </SelectField>
                    <SelectField label="Reservável" name="reservavel" defaultValue={String(Number(old.reservavel ?? (equipamentoEditando?.reservavel ?? true)))} required>
                        <option value="1">Sim</option><option value="0">Não</option>
                    </SelectField>
                    <SelectField label="Estado" name="ativo" defaultValue={String(Number(old.ativo ?? (equipamentoEditando?.ativo ?? true)))} required>
                        <option value="1">Ativo</option><option value="0">Desativado</option>
                    </SelectField>
                    <TextAreaField label="Observações" name="descricao" defaultValue={old.descricao ?? equipamentoEditando?.descricao} />
                    <div className="admin-form-actions admin-field-wide">
                        <a className="admin-button secondary" href="/admin/equipamentos">Cancelar</a>
                        <button className="admin-button primary" type="submit">{editing ? 'Guardar alterações' : 'Guardar equipamento'}</button>
                    </div>
                </form>
            </section>
        </>
    );
}

function UsersPage({ state, utilizadores, utilizadorEditando, totalUtilizadores, administradores, gestores, filtros = {} }) {
    const old = state.old ?? {};
    const editing = Boolean(utilizadorEditando);

    return (
        <>
            <PageHeading
                title="Gestão de utilizadores e perfis"
                description="Atribua perfis e controle o acesso à plataforma."
                action={<div className="admin-actions"><CsvLink type="utilizadores" /><a className="admin-button primary" href="/admin/utilizadores?novo=1">+ Novo utilizador</a></div>}
            />
            <Stats items={[
                ['Total de utilizadores', totalUtilizadores],
                ['Administradores ativos', administradores, 'Acesso total à plataforma'],
                ['Gestores ativos', gestores, 'Gestão de reservas e espaços'],
            ]} />
            <section className="admin-card">
                <h3>Pesquisar utilizadores</h3>
                <form className="admin-filter-row" method="GET" action="/admin/utilizadores">
                    <Field label="Nome, e-mail ou perfil" name="q" defaultValue={filtros.q} />
                    <SelectField label="Perfil" name="perfil" defaultValue={filtros.perfil ?? 'todos'}>
                        <option value="todos">Todos os perfis</option>
                        {Object.entries(profileNames).map(([value, name]) => <option value={value} key={value}>{name}</option>)}
                    </SelectField>
                    <SelectField label="Estado" name="estado" defaultValue={filtros.estado ?? 'todos'}>
                        <option value="todos">Todos os estados</option><option value="ativo">Ativo</option><option value="inativo">Desativado</option>
                    </SelectField>
                    <button className="admin-button secondary" type="submit">Filtrar</button>
                    <a className="admin-button secondary" href="/admin/utilizadores">Limpar</a>
                </form>
                <div className="admin-table-wrap">
                    <table>
                        <thead><tr><th>Utilizador</th><th>E-mail</th><th>Perfil</th><th>Estado</th><th>Ações</th></tr></thead>
                        <tbody>
                            {utilizadores.data.length === 0 && <EmptyRow columns={5} message="Não foram encontrados utilizadores." />}
                            {utilizadores.data.map((utilizador) => (
                                <tr key={utilizador.id}>
                                    <td><strong>{utilizador.nome}</strong></td>
                                    <td>{utilizador.email}</td>
                                    <td>{profileNames[utilizador.perfil] ?? utilizador.perfil}</td>
                                    <td><Status active={utilizador.ativo}>{utilizador.ativo ? 'Ativo' : 'Desativado'}</Status></td>
                                    <td><a className="admin-button small secondary" href={`/admin/utilizadores?editar=${utilizador.id}`}>Editar perfil</a></td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
                <Pagination data={utilizadores} />
            </section>
            <section className="admin-card">
                <div className="admin-card-heading">
                    <div><h3>{editing ? 'Atribuir perfil' : 'Registar utilizador'}</h3><p>As permissões são aplicadas de acordo com o perfil selecionado.</p></div>
                    <span className="admin-requirement">US-20</span>
                </div>
                {editing ? (
                    <form className="admin-form-grid" method="POST" action={`/admin/utilizadores/${utilizadorEditando.id}`}>
                        <MethodAndToken state={state} method="PUT" />
                        <Field label="Utilizador" name="nome" defaultValue={utilizadorEditando.nome} readOnly />
                        <Field label="E-mail" name="email" defaultValue={utilizadorEditando.email} readOnly />
                        <SelectField label="Perfil" name="perfil" defaultValue={old.perfil ?? utilizadorEditando.perfil} required>
                            {Object.entries(profileNames).map(([value, name]) => <option value={value} key={value}>{name}</option>)}
                        </SelectField>
                        <SelectField label="Estado" name="ativo" defaultValue={String(old.ativo ?? (utilizadorEditando.ativo ? 1 : 0))} required>
                            <option value="1">Ativo</option><option value="0">Desativado</option>
                        </SelectField>
                        <p className="admin-permission-note admin-field-wide">A alteração do perfil aplica-se imediatamente. Não é possível remover ou desativar o último administrador ativo.</p>
                        <div className="admin-form-actions admin-field-wide">
                            <a className="admin-button secondary" href="/admin/utilizadores">Cancelar</a>
                            <button className="admin-button primary" type="submit">Guardar perfil</button>
                        </div>
                    </form>
                ) : (
                    <form className="admin-form-grid" method="POST" action="/admin/utilizadores">
                        <MethodAndToken state={state} />
                        <Field label="Nome" name="nome" required defaultValue={old.nome} />
                        <Field label="E-mail" name="email" type="email" required defaultValue={old.email} />
                        <Field label="Palavra-passe inicial (mín. 12 caracteres)" name="password" type="password" required minLength="12" autoComplete="new-password" />
                        <SelectField label="Perfil" name="perfil" defaultValue={old.perfil ?? 'UTILIZADOR'} required>
                            {Object.entries(profileNames).map(([value, name]) => <option value={value} key={value}>{name}</option>)}
                        </SelectField>
                        <div className="admin-form-actions admin-field-wide">
                            <a className="admin-button secondary" href="/admin/utilizadores">Cancelar</a>
                            <button className="admin-button primary" type="submit">Criar utilizador</button>
                        </div>
                    </form>
                )}
            </section>
            <section className="admin-card admin-readonly"><strong>Proteção do último administrador</strong><p>O sistema impede a remoção ou desativação do último administrador ativo. Crie ou promova outro administrador antes de alterar o perfil.</p></section>
        </>
    );
}

function OccupancyFilters({ action, filters, inicio, fim, edificios, pisos, tipos }) {
    return (
        <form className="admin-filter-row admin-occupancy-filters" method="GET" action={action}>
            <Field label="Início" name="inicio" type="date" defaultValue={filters.inicio ?? inicio} />
            <Field label="Fim" name="fim" type="date" defaultValue={filters.fim ?? fim} />
            <SelectField label="Edifício" name="edificio" defaultValue={filters.edificio ?? ''}>
                <option value="">Todos os edifícios</option>{edificios.map((edificio) => <option value={edificio} key={edificio}>{edificio}</option>)}
            </SelectField>
            <SelectField label="Piso" name="piso" defaultValue={filters.piso ?? ''}>
                <option value="">Todos os pisos</option>{pisos.map((piso) => <option value={piso} key={piso}>{piso}</option>)}
            </SelectField>
            <SelectField label="Tipo de espaço" name="tipo" defaultValue={filters.tipo ?? ''}>
                <option value="">Todos os tipos</option>{tipos.map((tipo) => <option value={tipo} key={tipo}>{spaceTypes[tipo] ?? tipo}</option>)}
            </SelectField>
            <button className="admin-button primary" type="submit">Aplicar filtros</button>
            <a className="admin-button secondary" href={action}>Limpar</a>
        </form>
    );
}

function OccupancyPage({ inicio, fim, filtros, opcoesEdificios, opcoesPisos, opcoesTipos, grupos, totalEspacos, totalReservas, ocupacaoGlobal, horasDisponiveis }) {
    return (
        <>
            <PageHeading title="Ocupação global" description="Consulte a utilização por edifício, piso e tipo de espaço." action={<CsvLink type="ocupacao" />} />
            <Stats items={[
                ['Ocupação global', `${ocupacaoGlobal}%`, 'Horas reservadas / horas disponíveis'],
                ['Espaços analisados', totalEspacos, `${totalReservas} reservas aprovadas no período`],
                ['Capacidade disponível', `${horasDisponiveis} h`, `${inicio} a ${fim}`],
            ]} />
            <section className="admin-card">
                <h3>Filtros de análise</h3>
                <OccupancyFilters action="/admin/ocupacao" filters={filtros} inicio={inicio} fim={fim} edificios={opcoesEdificios} pisos={opcoesPisos} tipos={opcoesTipos} />
                <div className="admin-table-wrap">
                    <table>
                        <thead><tr><th>Edifício / piso / tipo</th><th>Espaços</th><th>Capacidade</th><th>Horas reservadas</th><th>Ocupação</th></tr></thead>
                        <tbody>
                            {grupos.length === 0 && <EmptyRow columns={5} message="Não existem espaços para os filtros selecionados." />}
                            {grupos.map((grupo, index) => (
                                <tr key={`${grupo.edificio}-${grupo.piso}-${grupo.tipo}-${index}`}>
                                    <td><strong>{grupo.edificio}</strong><small>Piso {grupo.piso ?? '—'} · {spaceTypes[grupo.tipo] ?? grupo.tipo}</small></td>
                                    <td>{grupo.espacos}</td><td>{grupo.capacidade}</td>
                                    <td>{grupo.horasReservadas} h / {grupo.horasDisponiveis} h</td>
                                    <td><span className="admin-occupancy-value">{grupo.ocupacao}%</span></td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
            </section>
            <section className="admin-card">
                <div className="admin-card-heading"><div><h3>Exportar ocupação</h3><p>O relatório inclui apenas espaços e o período selecionados.</p></div><span className="admin-requirement">US-21</span></div>
                <a className="admin-button primary" href={`/admin/exportar/ocupacao${window.location.search}`}>Exportar relatório CSV (UTF-8)</a>
            </section>
        </>
    );
}

function ReportsPage({ inicio, fim, filtros, opcoesEdificios, opcoesPisos, opcoesTipos, linhas, totalEspacos, totalReservas, horasReservadas, horasDisponiveis, ocupacaoGlobal, conflitos }) {
    return (
        <>
            <PageHeading title="Relatórios de utilização" description="Indicadores calculados a partir das reservas aprovadas no período." action={<CsvLink type="ocupacao" />} />
            <Stats items={[
                ['Período selecionado', `${inicio} – ${fim}`],
                ['Horas reservadas', `${horasReservadas} h`, `${totalReservas} reservas aprovadas`],
                ['Taxa de ocupação', `${ocupacaoGlobal}%`, 'Horas reservadas / horas disponíveis'],
                ['Conflitos detetados', conflitos, 'Sobreposições entre reservas aprovadas'],
            ]} />
            <section className="admin-card">
                <h3>Selecionar período e âmbito</h3>
                <OccupancyFilters action="/admin/relatorios" filters={filtros} inicio={inicio} fim={fim} edificios={opcoesEdificios} pisos={opcoesPisos} tipos={opcoesTipos} />
            </section>
            <section className="admin-card">
                <div className="admin-card-heading"><div><h3>Resultado do relatório</h3><p>{totalEspacos} espaços · {horasDisponiveis} horas disponíveis no total</p></div><span className="admin-requirement">US-22</span></div>
                <div className="admin-notice"><strong>Fórmula de ocupação</strong><br />Taxa = (horas de reservas aprovadas ÷ horas disponíveis) × 100. Os conflitos correspondem a intervalos sobrepostos no mesmo espaço.</div>
                <div className="admin-table-wrap">
                    <table>
                        <thead><tr><th>Espaço</th><th>Localização</th><th>Capacidade</th><th>Horas disponíveis</th><th>Horas reservadas</th><th>Ocupação</th><th>Conflitos</th></tr></thead>
                        <tbody>
                            {linhas.length === 0 && <EmptyRow columns={7} message="Não existem dados para o período selecionado." />}
                            {linhas.map((linha) => (
                                <tr key={linha.espaco.id}>
                                    <td><strong>{linha.espaco.nome}</strong><small>{spaceTypes[linha.espaco.tipo] ?? linha.espaco.tipo}</small></td>
                                    <td>{linha.espaco.edificio}<small>Piso {linha.espaco.piso ?? '—'}</small></td>
                                    <td>{linha.espaco.capacidade}</td><td>{linha.horasDisponiveis} h</td><td>{linha.horasReservadas} h</td>
                                    <td><span className="admin-occupancy-value">{linha.ocupacao}%</span></td><td>{linha.conflitos}</td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
            </section>
        </>
    );
}

function ExportPage({ tipo, tipos, cabecalhos, linhas, filtros }) {
    return (
        <>
            <PageHeading title="Exportação de dados" description="Configure e pré-visualize os dados antes de exportar um ficheiro CSV UTF-8." />
            <Stats items={[
                ['Tipo de dados', tipo],
                ['Período', `${filtros.inicio ?? 'Todas as datas'} – ${filtros.fim ?? 'Hoje'}`],
                ['Âmbito', filtros.espaco_id ? `Espaço #${filtros.espaco_id}` : 'Todos os espaços'],
                ['Codificação', 'UTF-8', 'Compatível com caracteres portugueses'],
            ]} />
            <section className="admin-card">
                <h3>Configurar exportação</h3>
                <form className="admin-form-grid" method="GET" action="/admin/exportacao">
                    <SelectField label="Tipo de dados" name="tipo" defaultValue={tipo}>
                        {tipos.map((value) => <option value={value} key={value}>{value[0].toUpperCase()+value.slice(1)}</option>)}
                    </SelectField>
                    <Field label="Data inicial (reservas/auditoria)" name="inicio" type="date" defaultValue={filtros.inicio} />
                    <Field label="Data final (reservas/auditoria)" name="fim" type="date" defaultValue={filtros.fim} />
                    <Field label="ID do espaço (opcional)" name="espaco_id" type="number" min="1" defaultValue={filtros.espaco_id} />
                    <SelectField label="Estado da reserva" name="estado" defaultValue={filtros.estado ?? ''}>
                        <option value="">Todos os estados</option><option value="PENDENTE">Pendente</option><option value="APROVADA">Aprovada</option><option value="RECUSADA">Recusada</option><option value="CANCELADA">Cancelada</option><option value="CONCLUIDA">Concluída</option>
                    </SelectField>
                    <div className="admin-form-actions admin-field-wide">
                        <button className="admin-button primary" type="submit">Pré-visualizar</button>
                        <a className="admin-button secondary" href={`/admin/exportar/${tipo}${window.location.search}`}>Exportar CSV UTF-8</a>
                    </div>
                </form>
            </section>
            <section className="admin-card">
                <div className="admin-card-heading"><div><h3>Pré-visualização do ficheiro CSV</h3><p>São apresentadas até cinco linhas de exemplo.</p></div><span className="admin-requirement">UTF-8</span></div>
                <div className="admin-table-wrap">
                    <table>
                        <thead><tr>{cabecalhos.map((header) => <th key={header}>{header}</th>)}</tr></thead>
                        <tbody>
                            {linhas.length === 0 && <EmptyRow columns={cabecalhos.length} message="Não existem linhas para os filtros selecionados." />}
                            {linhas.map((linha, index) => <tr key={index}>{linha.map((value, cell) => <td key={cell}>{value ?? '—'}</td>)}</tr>)}
                        </tbody>
                    </table>
                </div>
                <p className="admin-caption">{linhas.length} linhas de exemplo · {cabecalhos.length} colunas.</p>
            </section>
            <section className="admin-card admin-readonly"><strong>Exportação segura</strong><p>O ficheiro usa codificação UTF-8 e os filtros selecionados. O conteúdo é escapado para folhas de cálculo e não altera os registos do sistema.</p></section>
        </>
    );
}

function AuditPage({ registos, registoSelecionado, totalRegistos, registosRecentes, alteracoesEspacos, alteracoesEquipamentos, alteracoesPerfis, filtros = {} }) {
    return (
        <>
            <PageHeading title="Consulta do registo de auditoria" description="Registos de leitura apenas: as alterações não podem ser editadas ou removidas." action={<CsvLink type="auditoria" />} />
            <Stats items={[
                ['Registos totais', totalRegistos],
                ['Alterações a espaços', alteracoesEspacos, 'Últimos 30 dias'],
                ['Alterações a equipamentos', alteracoesEquipamentos, 'Últimos 30 dias'],
                ['Alterações a perfis', alteracoesPerfis, 'Últimos 30 dias'],
            ]} />
            <section className="admin-card">
                <h3>Pesquisar registo</h3>
                <form className="admin-filter-row" method="GET" action="/admin/auditoria">
                    <Field label="Autor ou ação" name="q" defaultValue={filtros.q} />
                    <SelectField label="Entidade" name="entidade" defaultValue={filtros.entidade ?? ''}>
                        <option value="">Todas as entidades</option><option value="ESPACO">Espaços</option><option value="EQUIPAMENTO">Equipamentos</option><option value="UTILIZADOR">Utilizadores</option><option value="RESERVA">Reservas</option>
                    </SelectField>
                    <Field label="Desde" name="inicio" type="date" defaultValue={filtros.inicio} />
                    <Field label="Até" name="fim" type="date" defaultValue={filtros.fim} />
                    <button className="admin-button secondary" type="submit">Pesquisar</button>
                    <a className="admin-button secondary" href="/admin/auditoria">Limpar</a>
                </form>
                <div className="admin-table-wrap">
                    <table>
                        <thead><tr><th>Autor</th><th>Ação</th><th>Data / hora</th><th>Entidade</th><th>Detalhes</th></tr></thead>
                        <tbody>
                            {registos.data.length === 0 && <EmptyRow columns={5} message="Não foram encontrados registos." />}
                            {registos.data.map((registo) => (
                                <tr key={registo.id}>
                                    <td>{registo.autor ?? 'Sistema'}</td><td>{registo.acao}</td>
                                    <td>{new Date(registo.ocorrido_em).toLocaleString('pt-PT')}</td>
                                    <td>{registo.entidade}{registo.entidade_id ? ` #${registo.entidade_id}` : ''}</td>
                                    <td><a className="admin-button small secondary" href={`/admin/auditoria${window.location.search ? `${window.location.search}&` : '?'}registo=${registo.id}`}>Ver detalhes</a></td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
                <Pagination data={registos} />
            </section>
            {registoSelecionado && (
                <section className="admin-card">
                    <div className="admin-card-heading"><div><h3>Detalhes do registo</h3><p>Este registo é apenas de leitura e não pode ser editado ou removido.</p></div><span className="admin-requirement">AUD-{registoSelecionado.id}</span></div>
                    <dl className="admin-audit-details">
                        <div><dt>Autor</dt><dd>{registoSelecionado.autor ?? 'Sistema'}</dd></div>
                        <div><dt>Ação</dt><dd>{registoSelecionado.acao}</dd></div>
                        <div><dt>Data / hora</dt><dd>{new Date(registoSelecionado.ocorrido_em).toLocaleString('pt-PT')}</dd></div>
                        <div><dt>Entidade</dt><dd>{registoSelecionado.entidade} {registoSelecionado.entidade_id && `#${registoSelecionado.entidade_id}`}</dd></div>
                        <div className="admin-audit-context"><dt>Contexto da alteração</dt><dd><pre>{JSON.stringify(registoSelecionado.detalhes ?? {}, null, 2)}</pre></dd></div>
                    </dl>
                    <a className="admin-button secondary" href={`/admin/auditoria${window.location.search.replace(/([&?])registo=\d+/, '$1').replace(/[?&]$/, '')}`}>Voltar à lista</a>
                </section>
            )}
            <p className="admin-caption">{registosRecentes} registos nos últimos 30 dias. Auditoria apenas para consulta.</p>
        </>
    );
}

const sections = {
    'admin.spaces': SpacesPage,
    'admin.space-history': SpaceHistoryPage,
    'admin.equipment': EquipmentPage,
    'admin.users': UsersPage,
    'admin.occupancy': OccupancyPage,
    'admin.reports': ReportsPage,
    'admin.export': ExportPage,
    'admin.audit': AuditPage,
};

export default function AdminPage({ section, ...props }) {
    const Page = sections[section];

    return Page ? <Page {...props} /> : <section className="admin-card"><h2>Página de administração não encontrada.</h2></section>;
}
