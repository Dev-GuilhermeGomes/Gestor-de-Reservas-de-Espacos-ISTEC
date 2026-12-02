import { useEffect, useState } from 'react';
import { FieldError } from '../components/Forms.jsx';

const perfis = [
    { valor: 'UTILIZADOR', nome: 'Utilizador' },
    { valor: 'GESTOR_ESPACOS', nome: 'Gestor de Espaços' },
    { valor: 'ADMINISTRADOR', nome: 'Administrador' },
];

const dadosVazios = {
    nome: '',
    email: '',
    perfil: 'UTILIZADOR',
    password: '',
    password_confirmation: '',
};

const filtrosVazios = {
    pesquisa: '',
    perfil: '',
    ativo: '',
};

export default function AdminUsersPage({ state }) {
    const [utilizadores, setUtilizadores] = useState([]);
    const [resumo, setResumo] = useState({ total: 0, administradores: 0, gestores: 0, ativos: 0 });
    const [paginacao, setPaginacao] = useState({ current_page: 1, last_page: 1, total: 0 });
    const [filtros, setFiltros] = useState(filtrosVazios);
    const [filtrosAplicados, setFiltrosAplicados] = useState(filtrosVazios);
    const [pagina, setPagina] = useState(1);
    const [carregando, setCarregando] = useState(true);
    const [erros, setErros] = useState({});
    const [mensagem, setMensagem] = useState(null);
    const [utilizadorEmEdicao, setUtilizadorEmEdicao] = useState(null);
    const [dados, setDados] = useState(dadosVazios);

    useEffect(() => {
        let ativo = true;
        const parametros = new URLSearchParams();

        Object.entries(filtrosAplicados).forEach(([campo, valor]) => {
            if (valor !== '') {
                parametros.set(campo, valor);
            }
        });
        parametros.set('page', String(pagina));

        setCarregando(true);
        fetch(`/api/v1/utilizadores?${parametros.toString()}`, {
            credentials: 'same-origin',
            headers: { Accept: 'application/json' },
        })
            .then(async (resposta) => {
                const resultado = await resposta.json().catch(() => ({}));
                if (!resposta.ok) {
                    throw new Error(resultado.message ?? 'Não foi possível carregar os utilizadores.');
                }
                return resultado;
            })
            .then((resultado) => {
                if (!ativo) return;
                setUtilizadores(resultado.data ?? []);
                setResumo(resultado.resumo ?? { total: 0, administradores: 0, gestores: 0, ativos: 0 });
                setPaginacao(resultado.meta ?? { current_page: 1, last_page: 1, total: 0 });
            })
            .catch((erro) => {
                if (ativo) setMensagem({ tipo: 'erro', texto: erro.message });
            })
            .finally(() => {
                if (ativo) setCarregando(false);
            });

        return () => { ativo = false; };
    }, [filtrosAplicados, pagina]);

    async function enviarPedido(url, metodo, corpo) {
        const resposta = await fetch(url, {
            method: metodo,
            credentials: 'same-origin',
            headers: {
                Accept: 'application/json',
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': state.csrfToken,
            },
            body: JSON.stringify(corpo),
        });
        const resultado = await resposta.json().catch(() => ({}));
        return { resposta, resultado };
    }

    function alterarFiltro(campo, valor) {
        setFiltros((atuais) => ({ ...atuais, [campo]: valor }));
    }

    function aplicarFiltros(evento) {
        evento.preventDefault();
        setMensagem(null);
        setPagina(1);
        setFiltrosAplicados({ ...filtros, pesquisa: filtros.pesquisa.trim() });
    }

    function limparFiltros() {
        setFiltros(filtrosVazios);
        setFiltrosAplicados({ ...filtrosVazios });
        setPagina(1);
        setMensagem(null);
    }

    function iniciarEdicao(utilizador) {
        setUtilizadorEmEdicao(utilizador.id);
        setDados({
            nome: utilizador.nome,
            email: utilizador.email,
            perfil: utilizador.perfil,
            password: '',
            password_confirmation: '',
        });
        setErros({});
        setMensagem(null);
        document.getElementById('form-utilizador')?.scrollIntoView({ behavior: 'smooth', block: 'start' });
    }

    function cancelarEdicao() {
        setUtilizadorEmEdicao(null);
        setDados({ ...dadosVazios });
        setErros({});
    }

    async function guardarUtilizador(evento) {
        evento.preventDefault();
        setErros({});
        setMensagem(null);

        const aEditar = utilizadorEmEdicao !== null;
        const corpo = {
            nome: dados.nome,
            email: dados.email,
            perfil: dados.perfil,
        };

        if (!aEditar || dados.password) {
            corpo.password = dados.password;
            corpo.password_confirmation = dados.password_confirmation;
        }

        try {
            const url = aEditar
                ? `/api/v1/utilizadores/${utilizadorEmEdicao}`
                : '/api/v1/utilizadores';
            const { resposta, resultado } = await enviarPedido(url, aEditar ? 'PATCH' : 'POST', corpo);

            if (resposta.status === 422) {
                setErros(resultado.errors ?? {});
                setMensagem({ tipo: 'erro', texto: 'Revê os campos assinalados.' });
                return;
            }
            if (!resposta.ok) {
                throw new Error(resultado.message ?? 'Não foi possível guardar o utilizador.');
            }

            setMensagem({
                tipo: 'sucesso',
                texto: aEditar ? 'Perfil atualizado.' : 'Utilizador criado.',
            });
            cancelarEdicao();
            setPagina(1);
            setFiltrosAplicados((atuais) => ({ ...atuais }));
        } catch (erro) {
            setMensagem({ tipo: 'erro', texto: erro.message ?? 'O pedido falhou. Tenta novamente.' });
        }
    }

    async function alterarEstado(utilizador) {
        setMensagem(null);

        try {
            const { resposta, resultado } = await enviarPedido(
                `/api/v1/utilizadores/${utilizador.id}`,
                'PATCH',
                { ativo: !utilizador.ativo },
            );
            if (!resposta.ok) {
                throw new Error(resultado.message ?? 'Não foi possível atualizar o estado.');
            }

            setMensagem({ tipo: 'sucesso', texto: `Conta de ${utilizador.nome} atualizada.` });
            setFiltrosAplicados((atuais) => ({ ...atuais }));
        } catch (erro) {
            setMensagem({ tipo: 'erro', texto: erro.message ?? 'O pedido falhou. Tenta novamente.' });
        }
    }

    return (
        <section>
            <div className="cabecalho-cartao">
                <div>
                    <h2 className="titulo-cartao">Gestão de utilizadores e perfis</h2>
                    <p className="nota">Cria contas e gere os perfis e o acesso à plataforma.</p>
                </div>
                <a className="botao botao-principal" href="#form-utilizador" onClick={cancelarEdicao}>Novo utilizador</a>
            </div>

            {mensagem && (
                <p className={mensagem.tipo === 'erro' ? 'erro' : 'sucesso'} role="status">
                    {mensagem.texto}
                </p>
            )}

            <div className="resumo">
                <div className="cartao"><strong>{resumo.total}</strong>Utilizadores registados</div>
                <div className="cartao"><strong>{resumo.administradores}</strong>Administradores</div>
                <div className="cartao"><strong>{resumo.gestores}</strong>Gestores de espaços</div>
                <div className="cartao"><strong>{resumo.ativos}</strong>Contas ativas</div>
            </div>

            <section className="cartao">
                <div className="cabecalho-cartao">
                    <h3 className="titulo-cartao">Contas registadas</h3>
                    <span className="etiqueta">{paginacao.total} resultado(s)</span>
                </div>

                <form className="filtros" onSubmit={aplicarFiltros}>
                    <label htmlFor="filtro-pesquisa">
                        Pesquisar
                        <input
                            id="filtro-pesquisa"
                            type="search"
                            placeholder="Nome ou e-mail"
                            value={filtros.pesquisa}
                            onChange={(evento) => alterarFiltro('pesquisa', evento.target.value)}
                        />
                    </label>
                    <label htmlFor="filtro-perfil">
                        Perfil
                        <select id="filtro-perfil" value={filtros.perfil} onChange={(evento) => alterarFiltro('perfil', evento.target.value)}>
                            <option value="">Todos os perfis</option>
                            {perfis.map((perfil) => <option key={perfil.valor} value={perfil.valor}>{perfil.nome}</option>)}
                        </select>
                    </label>
                    <label htmlFor="filtro-estado">
                        Estado
                        <select id="filtro-estado" value={filtros.ativo} onChange={(evento) => alterarFiltro('ativo', evento.target.value)}>
                            <option value="">Todos os estados</option>
                            <option value="1">Ativo</option>
                            <option value="0">Inativo</option>
                        </select>
                    </label>
                    <div className="acoes">
                        <button className="botao botao-principal" type="submit">Filtrar</button>
                        <button className="botao botao-secundario" type="button" onClick={limparFiltros}>Limpar</button>
                    </div>
                </form>

                <div className="tabela">
                    <table>
                        <thead>
                            <tr><th>Nome</th><th>E-mail</th><th>Perfil</th><th>Estado</th><th>Ações</th></tr>
                        </thead>
                        <tbody>
                            {utilizadores.map((utilizador) => (
                                <tr key={utilizador.id}>
                                    <td>{utilizador.nome}</td>
                                    <td>{utilizador.email}</td>
                                    <td>{perfis.find((perfil) => perfil.valor === utilizador.perfil)?.nome ?? utilizador.perfil}</td>
                                    <td>
                                        <span className={utilizador.ativo ? 'estado estado-aprovada' : 'estado estado-recusada'}>
                                            {utilizador.ativo ? 'Ativo' : 'Inativo'}
                                        </span>
                                    </td>
                                    <td>
                                        <div className="acoes">
                                            <button className="botao botao-secundario" type="button" onClick={() => iniciarEdicao(utilizador)}>
                                                Editar
                                            </button>
                                            <button
                                                className="botao botao-secundario"
                                                type="button"
                                                disabled={state.auth?.id === utilizador.id && utilizador.ativo}
                                                onClick={() => alterarEstado(utilizador)}
                                                aria-label={`${utilizador.ativo ? 'Desativar' : 'Ativar'} ${utilizador.nome}`}
                                            >
                                                {utilizador.ativo ? 'Desativar' : 'Ativar'}
                                            </button>
                                        </div>
                                    </td>
                                </tr>
                            ))}
                            {!carregando && !utilizadores.length && (
                                <tr><td className="vazio" colSpan="5">Não foram encontrados utilizadores.</td></tr>
                            )}
                            {carregando && (
                                <tr><td className="vazio" colSpan="5" role="status">A carregar utilizadores…</td></tr>
                            )}
                        </tbody>
                    </table>
                </div>

                <div className="acoes-formulario">
                    <button className="botao botao-secundario" type="button" disabled={carregando || paginacao.current_page <= 1} onClick={() => setPagina((atual) => atual - 1)}>
                        Anterior
                    </button>
                    <span className="nota">Página {paginacao.current_page} de {paginacao.last_page}</span>
                    <button className="botao botao-secundario" type="button" disabled={carregando || paginacao.current_page >= paginacao.last_page} onClick={() => setPagina((atual) => atual + 1)}>
                        Seguinte
                    </button>
                </div>
            </section>

            <form id="form-utilizador" className="cartao" onSubmit={guardarUtilizador}>
                <div className="cabecalho-cartao">
                    <div>
                        <h3 className="titulo-cartao">{utilizadorEmEdicao === null ? 'Registar utilizador' : 'Editar perfil'}</h3>
                        <p className="nota">
                            {utilizadorEmEdicao === null
                                ? 'Define os dados da conta e o respetivo perfil de acesso.'
                                : 'Atualiza os dados e o perfil. Deixa a palavra-passe vazia para a manter.'}
                        </p>
                    </div>
                    {utilizadorEmEdicao !== null && (
                        <button className="botao botao-secundario" type="button" onClick={cancelarEdicao}>Cancelar edição</button>
                    )}
                </div>

                <div className="form-grelha">
                    <div>
                        <label htmlFor="utilizador-nome">Nome</label>
                        <input id="utilizador-nome" autoComplete="name" maxLength="150" required value={dados.nome}
                            onChange={(evento) => setDados((atuais) => ({ ...atuais, nome: evento.target.value }))} />
                        <FieldError errors={erros} name="nome" />
                    </div>
                    <div>
                        <label htmlFor="utilizador-email">E-mail</label>
                        <input id="utilizador-email" type="email" autoComplete="email" required value={dados.email}
                            onChange={(evento) => setDados((atuais) => ({ ...atuais, email: evento.target.value }))} />
                        <FieldError errors={erros} name="email" />
                    </div>
                    <div>
                        <label htmlFor="utilizador-perfil">Perfil</label>
                        <select id="utilizador-perfil" required value={dados.perfil}
                            onChange={(evento) => setDados((atuais) => ({ ...atuais, perfil: evento.target.value }))}>
                            {perfis.map((perfil) => <option key={perfil.valor} value={perfil.valor}>{perfil.nome}</option>)}
                        </select>
                        <FieldError errors={erros} name="perfil" />
                    </div>
                    <div>
                        <label htmlFor="utilizador-password">{utilizadorEmEdicao === null ? 'Palavra-passe inicial' : 'Nova palavra-passe (opcional)'}</label>
                        <input id="utilizador-password" type="password" autoComplete="new-password" minLength="12"
                            required={utilizadorEmEdicao === null} value={dados.password}
                            onChange={(evento) => setDados((atuais) => ({ ...atuais, password: evento.target.value }))} />
                        <FieldError errors={erros} name="password" />
                    </div>
                    <div>
                        <label htmlFor="utilizador-password-confirmacao">Confirmar palavra-passe</label>
                        <input id="utilizador-password-confirmacao" type="password" autoComplete="new-password" minLength="12"
                            required={utilizadorEmEdicao === null || Boolean(dados.password)} value={dados.password_confirmation}
                            onChange={(evento) => setDados((atuais) => ({ ...atuais, password_confirmation: evento.target.value }))} />
                        <FieldError errors={erros} name="password_confirmation" />
                    </div>
                </div>

                <div className="acoes-formulario">
                    <button className="botao botao-principal" type="submit">
                        {utilizadorEmEdicao === null ? 'Criar utilizador' : 'Guardar alterações'}
                    </button>
                </div>
            </form>
        </section>
    );
}
