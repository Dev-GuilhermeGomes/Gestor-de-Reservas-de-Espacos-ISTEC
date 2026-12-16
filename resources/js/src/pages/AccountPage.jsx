import { useState } from 'react';
import { CsrfField, FieldError } from '../components/Forms.jsx';

function calcularIdade(dataNascimento) {
    if (!dataNascimento) {
        return null;
    }

    const hoje = new Date();
    const nascimento = new Date(`${dataNascimento}T00:00:00`);
    if (Number.isNaN(nascimento.getTime()) || nascimento > hoje) {
        return null;
    }

    let idade = hoje.getFullYear() - nascimento.getFullYear();
    if (
        hoje.getMonth() < nascimento.getMonth()
        || (hoje.getMonth() === nascimento.getMonth() && hoje.getDate() < nascimento.getDate())
    ) {
        idade -= 1;
    }

    return idade;
}

export default function AccountPage({ profile, state }) {
    const [dataNascimento, setDataNascimento] = useState(state.old.data_nascimento ?? profile.dataNascimento ?? '');
    const idade = calcularIdade(dataNascimento);

    return (
        <div className="conta-pagina">
            <section className="conta-intro">
                <span className="cliente-eyebrow">A TUA CONTA</span>
                <h2>Gere os teus dados pessoais e a segurança da conta.</h2>
                <p>Mantém a informação atualizada para uma experiência mais segura no ISTEC.</p>
            </section>

            <div className="conta-grelha">
                <div className="conta-coluna">
                    <section className="cartao conta-cartao">
                        <div className="conta-cabecalho">
                            <div>
                                <h2 className="titulo-cartao">Dados pessoais</h2>
                                <p>Atualiza os teus dados. As alterações ao e-mail só ficam ativas após confirmação.</p>
                            </div>
                        </div>
                        <form method="POST" action="/utilizador/conta" encType="multipart/form-data">
                            <CsrfField token={state.csrfToken} />
                            <input type="hidden" name="_method" value="PUT" />
                            <div className="conta-perfil-forma">
                                <div className="conta-fotografia">
                                    <div className="conta-avatar">
                                        {profile.photoUrl
                                            ? <img src={profile.photoUrl} alt="Fotografia de perfil atual" />
                                            : <span aria-hidden="true">{profile.nome?.charAt(0)?.toUpperCase()}</span>}
                                    </div>
                                    <label htmlFor="profile_photo">Fotografia de perfil</label>
                                    <input id="profile_photo" name="profile_photo" type="file" accept="image/jpeg,image/png,image/webp" />
                                    <FieldError errors={state.errors} name="profile_photo" />
                                    <span className="conta-ajuda">JPG, PNG ou WEBP. Máximo 2 MB.</span>
                                </div>

                                <div className="conta-dados">
                                    <label htmlFor="nome">Nome completo</label>
                                    <input id="nome" name="nome" type="text" defaultValue={state.old.nome ?? profile.nome} autoComplete="name" required />
                                    <FieldError errors={state.errors} name="nome" />

                                    <label htmlFor="email">E-mail</label>
                                    <input id="email" name="email" type="email" defaultValue={state.old.email ?? profile.email} autoComplete="email" required />
                                    <FieldError errors={state.errors} name="email" />

                                    <label htmlFor="morada">Morada</label>
                                    <input id="morada" name="morada" type="text" defaultValue={state.old.morada ?? profile.morada ?? ''} autoComplete="street-address" />
                                    <FieldError errors={state.errors} name="morada" />

                                    <div className="form-grelha">
                                        <div>
                                            <label htmlFor="data_nascimento">Data de nascimento</label>
                                            <input
                                                id="data_nascimento"
                                                name="data_nascimento"
                                                type="date"
                                                value={dataNascimento}
                                                onChange={(event) => setDataNascimento(event.target.value)}
                                            />
                                            <FieldError errors={state.errors} name="data_nascimento" />
                                        </div>
                                        <div>
                                            <label htmlFor="idade">Idade</label>
                                            <input id="idade" value={idade === null ? '' : `${idade} anos`} readOnly />
                                        </div>
                                    </div>

                                    <div className="acoes-formulario">
                                        <button className="botao botao-principal" type="submit">Guardar alterações</button>
                                    </div>
                                </div>
                            </div>
                        </form>
                        {profile.pendingEmail && (
                            <div className="conta-email-pendente">
                                <strong>Confirmação de e-mail pendente</strong>
                                <p>Enviámos um link para <strong>{profile.pendingEmail}</strong>. O endereço atual continua ativo até confirmares.</p>
                                <div className="acoes">
                                    <form method="POST" action="/utilizador/conta/email/reenviar">
                                        <CsrfField token={state.csrfToken} />
                                        <button className="botao botao-secundario" type="submit">Reenviar link</button>
                                    </form>
                                    <form method="POST" action="/utilizador/conta/email">
                                        <CsrfField token={state.csrfToken} />
                                        <input type="hidden" name="_method" value="DELETE" />
                                        <button className="botao botao-secundario" type="submit">Cancelar alteração</button>
                                    </form>
                                </div>
                            </div>
                        )}
                    </section>

                    <section className="cartao conta-cartao">
                        <div className="conta-cabecalho">
                            <div>
                                <h2 className="titulo-cartao">Alterar palavra-passe</h2>
                                <p>Usa uma palavra-passe forte que não utilizes noutros serviços.</p>
                            </div>
                        </div>
                        <form method="POST" action="/utilizador/conta/palavra-passe">
                            <CsrfField token={state.csrfToken} />
                            <input type="hidden" name="_method" value="PUT" />

                            <label htmlFor="current_password">Palavra-passe atual</label>
                            <input id="current_password" name="current_password" type="password" autoComplete="current-password" required />
                            <FieldError errors={state.errors} name="current_password" />

                            <div className="form-grelha">
                                <div>
                                    <label htmlFor="password">Nova palavra-passe</label>
                                    <input id="password" name="password" type="password" autoComplete="new-password" minLength="8" required />
                                    <FieldError errors={state.errors} name="password" />
                                </div>
                                <div>
                                    <label htmlFor="password_confirmation">Confirmar nova palavra-passe</label>
                                    <input id="password_confirmation" name="password_confirmation" type="password" autoComplete="new-password" minLength="8" required />
                                </div>
                            </div>

                            <div className="acoes-formulario">
                                <button className="botao botao-principal" type="submit">Alterar palavra-passe</button>
                            </div>
                        </form>
                    </section>
                </div>

                <aside className="cartao conta-seguranca">
                    <span className="conta-seguranca-icone" aria-hidden="true">✓</span>
                    <h2 className="titulo-cartao">Segurança da conta</h2>
                    <p>A autenticação em dois fatores acrescenta uma proteção extra ao início de sessão.</p>
                    <div className={`conta-estado ${profile.twoFactorEnabled ? 'conta-estado-ativa' : ''}`}>
                        <span className="conta-estado-ponto" />
                        {profile.twoFactorEnabled ? 'Autenticação em dois fatores ativa' : 'Configuração necessária no próximo início de sessão'}
                    </div>
                    <p className="conta-seguranca-nota">
                        {profile.twoFactorEnabled
                            ? 'Quando iniciares sessão, confirma a tua identidade com o código da aplicação autenticadora.'
                            : 'A aplicação vai pedir-te para configurar uma aplicação autenticadora antes de acederes à conta.'}
                    </p>
                </aside>
            </div>
        </div>
    );
}
