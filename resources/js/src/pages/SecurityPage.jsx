import { CsrfField, FieldError } from '../components/Forms.jsx';

export default function SecurityPage({ twoFactorEnabled, secret, qrCode, state }) {
    const estaACriar = Boolean(secret && qrCode);

    return (
        <section>
            <div className="cabecalho-cartao">
                <div>
                    <h2 className="titulo-cartao">Segurança da conta</h2>
                    <p className="nota">Escolhe se queres proteger o início de sessão com um código adicional.</p>
                </div>
            </div>

            {estaACriar ? (
                <section className="cartao">
                    <h3 className="titulo-cartao">Ativar autenticação de dois fatores</h3>
                    <p>Lê o QR com uma aplicação autenticadora e introduz o código de 6 dígitos que ela gerar.</p>
                    <div className="codigo-qr" aria-label="Código QR para configurar a autenticação" dangerouslySetInnerHTML={{ __html: qrCode }} />
                    <label htmlFor="secret">Chave para configuração manual</label>
                    <input id="secret" value={secret} readOnly autoComplete="off" />

                    <form method="POST" action="/two-factor/setup">
                        <CsrfField token={state.csrfToken} />
                        <label htmlFor="code-ativar">Código de 6 dígitos</label>
                        <input id="code-ativar" type="text" name="code" inputMode="numeric" pattern="[0-9]{6}" maxLength="6" autoComplete="one-time-code" required autoFocus />
                        <FieldError errors={state.errors} name="code" />
                        <div className="acoes-formulario">
                            <a className="botao botao-secundario" href="/utilizador/seguranca">Cancelar</a>
                            <button className="botao botao-principal" type="submit">Confirmar ativação</button>
                        </div>
                    </form>
                </section>
            ) : twoFactorEnabled ? (
                <section className="cartao">
                    <h3 className="titulo-cartao">Autenticação de dois fatores ativa</h3>
                    <p>Ao iniciar sessão, depois da palavra-passe será pedido o código atual da tua aplicação autenticadora.</p>
                    <form method="POST" action="/two-factor/disable">
                        <CsrfField token={state.csrfToken} />
                        <div className="form-grelha">
                            <div>
                                <label htmlFor="password-desativar">Palavra-passe atual</label>
                                <input id="password-desativar" type="password" name="password" autoComplete="current-password" required />
                                <FieldError errors={state.errors} name="password" />
                            </div>
                            <div>
                                <label htmlFor="code-desativar">Código da aplicação</label>
                                <input id="code-desativar" type="text" name="code" inputMode="numeric" pattern="[0-9]{6}" maxLength="6" autoComplete="one-time-code" required />
                                <FieldError errors={state.errors} name="code" />
                            </div>
                        </div>
                        <div className="acoes-formulario">
                            <button className="botao botao-secundario" type="submit">Desativar proteção</button>
                        </div>
                    </form>
                </section>
            ) : (
                <section className="cartao">
                    <h3 className="titulo-cartao">Proteção adicional desativada</h3>
                    <p>Podes continuar a iniciar sessão apenas com a palavra-passe. Se quiseres, ativa um código adicional através de uma aplicação autenticadora.</p>
                    <p className="nota">Depois de ativares esta opção, a aplicação autenticadora será pedida nos próximos inícios de sessão.</p>
                    <a className="botao botao-principal" href="/two-factor/setup">Ativar autenticação de dois fatores</a>
                </section>
            )}
        </section>
    );
}
