import { useState } from 'react';
import { CsrfField, FieldError } from '../components/Forms.jsx';

const spaceName = (space) => [space?.edificio, space?.nome].filter(Boolean).join(' - ');
const oldValue = (state, name, fallback = '') => state.old?.[name] ?? fallback ?? '';

function formatDate(value) {
    return new Intl.DateTimeFormat('pt-PT', {
        dateStyle: 'short',
        timeZone: 'Europe/Lisbon',
    }).format(new Date(value));
}

function formatTime(value) {
    return new Intl.DateTimeFormat('pt-PT', {
        hour: '2-digit',
        minute: '2-digit',
        timeZone: 'Europe/Lisbon',
    }).format(new Date(value));
}

function localDateParts(value) {
    if (!value) {
        return { date: '', time: '' };
    }

    const parsed = new Date(value);

    if (Number.isNaN(parsed.getTime())) {
        return { date: value.slice(0, 10), time: value.slice(11, 16) };
    }

    const parts = new Intl.DateTimeFormat('en-GB', {
        timeZone: 'Europe/Lisbon',
        year: 'numeric',
        month: '2-digit',
        day: '2-digit',
        hour: '2-digit',
        minute: '2-digit',
        hourCycle: 'h23',
    }).formatToParts(parsed);
    const values = Object.fromEntries(parts.map(({ type, value: part }) => [type, part]));

    return {
        date: `${values.year}-${values.month}-${values.day}`,
        time: `${values.hour}:${values.minute}`,
    };
}

function formatReservationDate(reservation) {
    const firstDate = localDateParts(reservation.inicio).date;
    const lastDate = localDateParts(reservation.fim).date;

    return firstDate === lastDate
        ? formatDate(reservation.inicio)
        : `${formatDate(reservation.inicio)} – ${formatDate(reservation.fim)}`;
}

function addHour(time) {
    if (!time) {
        return '';
    }

    const [hour, minute] = time.split(':').map(Number);
    const totalMinutes = hour * 60 + minute + 60;

    return `${String(Math.floor(totalMinutes / 60) % 24).padStart(2, '0')}:${String(totalMinutes % 60).padStart(2, '0')}`;
}

function ReservationStatus({ status }) {
    const names = {
        APROVADA: 'Aprovada',
        PENDENTE: 'Pendente',
        RECUSADA: 'Recusada',
        CANCELADO: 'Cancelada',
    };

    return <span className={`estado estado-${status.toLowerCase()}`}>{names[status] ?? status}</span>;
}

export function DashboardPage({ state }) {
    return (
        <div className="cliente-dashboard">
            <section className="cliente-hero">
                <div className="cliente-hero-copy">
                    <span className="cliente-eyebrow">RESERVAR. SIMPLIFICAR. AVANÇAR.</span>
                    <h2>O espaço certo.<br />À hora certa.</h2>
                    <p>Olá, {state.auth?.nome}. Encontra o espaço ideal para estudar, reunir e criar.</p>
                    <a className="botao botao-principal cliente-cta" href="/utilizador/reservar">Encontrar um espaço</a>
                </div>
                <div className="cliente-hero-visual" aria-hidden="true">
                    <svg viewBox="0 0 480 340" role="presentation">
                        <rect width="480" height="340" rx="18" fill="#e8f1f2" />
                        <path d="M25 35h185v205H25z" fill="#cde4e5" />
                        <path d="M38 48h78v177H38zm91 0h68v177h-68z" fill="#f8fbfa" />
                        <path d="M116 48v177m13-88h68" stroke="#9bbdc1" strokeWidth="5" />
                        <path d="M0 248h480v92H0z" fill="#d6e5e3" />
                        <path d="M0 274h480M0 305h480" stroke="#c1d5d3" strokeWidth="2" />
                        <path d="M213 150h220v20H213z" fill="#0b293d" />
                        <path d="M230 170v77m184-77v77" stroke="#0b293d" strokeWidth="8" />
                        <path d="M240 132h164v18H240z" fill="#17c5b2" />
                        <path d="M252 193h30v45h-30zm134 0h30v45h-30z" fill="#08789b" />
                        <path d="M244 238h46m90 0h46" stroke="#0b293d" strokeWidth="7" strokeLinecap="round" />
                        <path d="M225 116h194" stroke="#fff" strokeWidth="8" strokeLinecap="round" />
                        <circle cx="360" cy="68" r="20" fill="#17c5b2" opacity=".8" />
                    </svg>
                    <span>ESPAÇOS PARA AS TUAS IDEIAS</span>
                </div>
            </section>
            <section className="cliente-passos" aria-label="Como reservar um espaço">
                <article>
                    <span>01</span>
                    <h3>Escolhe o espaço</h3>
                    <p>Descobre salas adequadas ao que precisas.</p>
                </article>
                <article>
                    <span>02</span>
                    <h3>Indica o horário</h3>
                    <p>Escolhe a data e o período pretendido.</p>
                </article>
                <article>
                    <span>03</span>
                    <h3>Acompanha o pedido</h3>
                    <p>Consulta o estado dos teus pedidos no painel.</p>
                </article>
            </section>
        </div>
    );
}

export function MyReservationsPage({ reservas = [], estadoAtual, state }) {
    const tabs = [
        ['APROVADAS', 'Aprovadas'],
        ['PENDENTES', 'Pendentes'],
        ['RECUSADAS', 'Recusadas'],
        ['TODAS', 'Todas'],
    ];

    return (
        <section className="user-page user-reservations">
            <div className="user-page-heading">
                <div>
                    <h2>As minhas reservas</h2>
                    <p>Acompanha os teus pedidos e gere as próximas reservas.</p>
                </div>
                <a className="botao botao-principal" href="/utilizador/reservar">Reservar espaço</a>
            </div>
            <section className="cartao">
                <div className="separadores" role="tablist" aria-label="Filtrar reservas por estado">
                    {tabs.map(([value, label]) => (
                        <a
                            key={value}
                            className={estadoAtual === value ? 'ativo' : ''}
                            href={`/utilizador/reservas?estado=${value}`}
                            role="tab"
                            aria-selected={estadoAtual === value}
                        >
                            {label}
                        </a>
                    ))}
                </div>
                <div className="tabela">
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
                            {reservas.map((reserva) => (
                                <tr key={reserva.id}>
                                    <td>{spaceName(reserva.espaco) || 'Espaço indisponível'}</td>
                                    <td>
                                        <span className="user-reservation-type">{reserva.tipo_utilizacao}</span>
                                        <span className="user-reservation-date">{formatReservationDate(reserva)}</span>
                                    </td>
                                    <td>{formatTime(reserva.inicio)} – {formatTime(reserva.fim)}</td>
                                    <td>
                                        {reserva.motivo}
                                        {reserva.justificacao_decisao && (
                                            <span className="user-refusal-reason">{reserva.justificacao_decisao}</span>
                                        )}
                                    </td>
                                    <td><ReservationStatus status={reserva.estado} /></td>
                                    <td>
                                        {reserva.editavel ? (
                                            <div className="acoes user-reservation-actions">
                                                <a className="botao botao-secundario" href={`/utilizador/reservas/${reserva.id}/editar`}>Alterar</a>
                                                <form method="POST" action={`/utilizador/reservas/${reserva.id}/cancelar`}>
                                                    <CsrfField token={state.csrfToken} />
                                                    <button className="botao botao-secundario" type="submit">Cancelar</button>
                                                </form>
                                            </div>
                                        ) : <span className="acao-concluida">—</span>}
                                    </td>
                                </tr>
                            ))}
                            {reservas.length === 0 && (
                                <tr>
                                    <td colSpan="6" className="vazio">Não existem reservas nesta lista.</td>
                                </tr>
                            )}
                        </tbody>
                    </table>
                </div>
            </section>
        </section>
    );
}
export { default as AdminPage } from './AdminUsersPage.jsx';

export function ReservationPage({
    espacos = [],
    espacosVisiveis = [],
    tiposUtilizacao = [],
    reservas = [],
    indisponibilidades = [],
    data: initialDate,
    dataMinima,
    dataHoraMinimaEvento,
    tipoAtual = '',
    espacoAtual = '',
    state,
}) {
    const previousStart = localDateParts(state.old?.inicio);
    const previousEnd = localDateParts(state.old?.fim);
    const [date, setDate] = useState(previousStart.date || initialDate);
    const [endDate, setEndDate] = useState(previousEnd.date || previousStart.date || initialDate);
    const [startTime, setStartTime] = useState(previousStart.time);
    const [endTime, setEndTime] = useState(previousEnd.time);
    const [spaceId, setSpaceId] = useState(String(oldValue(state, 'espaco_id', espacoAtual)));
    const [utilizationTypeId, setUtilizationTypeId] = useState(String(oldValue(state, 'tipo_utilizacao_id')));
    const spaceType = tipoAtual;
    const spaceFilter = String(espacoAtual);
    const [participants, setParticipants] = useState(oldValue(state, 'participantes', 1));
    const selectedUtilizationType = tiposUtilizacao.find((type) => String(type.id) === utilizationTypeId);
    const isEvent = selectedUtilizationType?.codigo === 'EVENTO';
    const inicioEventoAntesDoPrazo = isEvent
        && date
        && startTime
        && new Date(`${date}T${startTime}:00`) < new Date(dataHoraMinimaEvento);
    const now = new Date();
    const today = localDateParts(now).date;
    const slots = Array.from({ length: 20 }, (_, index) => {
        const totalMinutes = 8 * 60 + index * 30;

        return `${String(Math.floor(totalMinutes / 60)).padStart(2, '0')}:${String(totalMinutes % 60).padStart(2, '0')}`;
    });

    function selectSlot(space, time) {
        setSpaceId(String(space.id));
        setDate(initialDate);
        setEndDate(initialDate);
        setStartTime(time);
        setEndTime(addHour(time));
    }

    function slotAvailability(space, time) {
        const start = new Date(`${initialDate}T${time}`);
        const end = new Date(start.getTime() + 30 * 60 * 1000);
        const reservation = reservas.find((item) => (
            Number(item.espaco_id) === Number(space.id)
            && new Date(item.inicio) < end
            && new Date(item.fim) > start
        ));
        const unavailable = indisponibilidades.find((item) => (
            Number(item.espaco_id) === Number(space.id)
            && new Date(item.inicio) < end
            && new Date(item.fim) > start
        ));
        const isPastDate = initialDate < today;
        const isPastTimeToday = initialDate === today && start <= now;
        const reservationStartsInSlot = reservation
            && new Date(reservation.inicio) >= start
            && new Date(reservation.inicio) < end;
        const unavailabilityStartsInSlot = unavailable
            && new Date(unavailable.inicio) >= start
            && new Date(unavailable.inicio) < end;

        return {
            blocked: Boolean(reservation || unavailable || isPastDate || isPastTimeToday),
            label: reservationStartsInSlot
                ? reservation.estado === 'PENDENTE' ? 'Pedido pendente' : 'Reservado'
                : unavailabilityStartsInSlot ? 'Indisponível' : '',
        };
    }

    return (
        <section className="user-page user-booking-page">
            <form className="user-space-filters cartao" method="GET" action="/utilizador/reservar">
                <div className="user-filter-field">
                    <label htmlFor="filtro-espaco">Espaço</label>
                    <select id="filtro-espaco" name="espaco" defaultValue={spaceFilter}>
                        <option value="">Todos os espaços</option>
                        {espacos.map((space) => <option key={space.id} value={space.id}>{spaceName(space)}</option>)}
                    </select>
                </div>
                <div className="user-filter-field">
                    <label htmlFor="filtro-tipo">Tipo de espaço</label>
                    <select id="filtro-tipo" name="tipo" defaultValue={spaceType}>
                        <option value="">Todos os tipos</option>
                        {[...new Set(espacos.map((space) => space.tipo).filter(Boolean))].map((type) => (
                            <option key={type} value={type}>{type.replaceAll('_', ' ')}</option>
                        ))}
                    </select>
                </div>
                <div className="user-filter-field">
                    <label htmlFor="filtro-data">Data</label>
                    <input id="filtro-data" name="data" type="date" min={dataMinima} defaultValue={initialDate} />
                </div>
                <button className="botao botao-secundario" type="submit">Pesquisar</button>
            </form>
            <div className="user-booking-layout">
                <section className="cartao user-schedule-card" aria-label="Disponibilidade dos espaços">
                    <div className="user-schedule-heading">
                        <h2>Disponibilidade</h2>
                        <span>{formatDate(`${initialDate}T12:00:00`)}</span>
                    </div>
                    <div className="user-schedule-scroll">
                        <table className="user-schedule">
                            <thead>
                                <tr>
                                    <th>Hora</th>
                                    {espacosVisiveis.map((space) => <th key={space.id}>{spaceName(space)}</th>)}
                                </tr>
                            </thead>
                            <tbody>
                                {slots.map((time) => (
                                    <tr key={time}>
                                        <th>{time}</th>
                                        {espacosVisiveis.map((space) => {
                                            const availability = slotAvailability(space, time);
                                            const selected = String(spaceId) === String(space.id) && startTime === time;

                                            return (
                                                <td key={space.id}>
                                                    <button
                                                        className={`user-slot ${availability.blocked ? 'user-slot-blocked' : ''} ${selected ? 'user-slot-selected' : ''}`}
                                                        type="button"
                                                        disabled={availability.blocked}
                                                        aria-label={`${spaceName(space)}, ${time}, ${availability.blocked ? availability.label || 'Indisponível' : 'Disponível'}`}
                                                        onClick={() => selectSlot(space, time)}
                                                    >
                                                        {availability.label || (selected ? 'Selecionado' : '')}
                                                    </button>
                                                </td>
                                            );
                                        })}
                                    </tr>
                                ))}
                                {espacosVisiveis.length === 0 && (
                                    <tr><td colSpan="4" className="vazio">Não há espaços disponíveis para estes filtros.</td></tr>
                                )}
                            </tbody>
                        </table>
                    </div>
                    <div className="user-schedule-legend">
                        <p><span /> Horário ocupado ou indisponível</p>
                        <p>Para reservar horários anteriores à hora atual, escolhe outra data.</p>
                    </div>
                </section>
                <section className="cartao user-booking-form-card">
                    <h2>Pedido de reserva</h2>
                    <form method="POST" action="/utilizador/reservar">
                        <CsrfField token={state.csrfToken} />
                        <input type="hidden" name="inicio" value={date && startTime ? `${date}T${startTime}` : ''} />
                        <input type="hidden" name="fim" value={endDate && endTime ? `${isEvent ? endDate : date}T${endTime}` : ''} />
                        <label htmlFor="espaco_id">Espaço</label>
                        <select id="espaco_id" name="espaco_id" value={spaceId} onChange={(event) => setSpaceId(event.target.value)} required>
                            <option value="">Seleciona um espaço</option>
                            {espacos.map((space) => (
                                <option key={space.id} value={space.id}>{spaceName(space)} · {space.capacidade} lugares</option>
                            ))}
                        </select>
                        <FieldError errors={state.errors} name="espaco_id" />
                        <label htmlFor="tipo_utilizacao_id">Tipo de utilização</label>
                        <select
                            id="tipo_utilizacao_id"
                            name="tipo_utilizacao_id"
                            value={utilizationTypeId}
                            onChange={(event) => {
                                const nextTypeId = event.target.value;
                                const nextType = tiposUtilizacao.find((type) => String(type.id) === nextTypeId);

                                setUtilizationTypeId(nextTypeId);
                                if (nextType?.codigo !== 'EVENTO') {
                                    setEndDate(date);
                                }
                            }}
                            required
                        >
                            <option value="">Seleciona um tipo</option>
                            {tiposUtilizacao.map((type) => <option key={type.id} value={type.id}>{type.nome}</option>)}
                        </select>
                        <FieldError errors={state.errors} name="tipo_utilizacao_id" />
                        {isEvent && (
                            <p className="user-event-note">
                                O espaço fica reservado continuamente entre a data e hora de início e a data e hora de fim.
                                Os eventos têm de ser pedidos com pelo menos 7 dias de antecedência e ficam pendentes
                                até à decisão do gestor.
                            </p>
                        )}
                        {selectedUtilizationType && !isEvent && (
                            <p className="user-event-note">
                                As reservas sem evento são aprovadas automaticamente se o horário estiver livre.
                            </p>
                        )}
                        <label htmlFor="reserva-data">Data de início</label>
                        <input id="reserva-data" type="date" value={date} readOnly required />
                        {isEvent && (
                            <>
                                <label htmlFor="reserva-data-fim">Data de fim</label>
                                <input
                                    id="reserva-data-fim"
                                    type="date"
                                    min={date}
                                    value={endDate}
                                    onChange={(event) => setEndDate(event.target.value)}
                                    required
                                />
                            </>
                        )}
                        <div className="user-time-fields">
                            <label htmlFor="hora-inicio">Hora de início
                                <input id="hora-inicio" type="time" value={startTime} onChange={(event) => setStartTime(event.target.value)} required />
                            </label>
                            <label htmlFor="hora-fim">Hora de fim
                                <input id="hora-fim" type="time" value={endTime} onChange={(event) => setEndTime(event.target.value)} required />
                            </label>
                        </div>
                        {inicioEventoAntesDoPrazo && !state.errors?.inicio && (
                            <p className="erro" role="alert">
                                Os eventos têm de ser pedidos com pelo menos 7 dias de antecedência.
                            </p>
                        )}
                        <FieldError errors={state.errors} name="inicio" />
                        <FieldError errors={state.errors} name="fim" />
                        <label htmlFor="participantes">Participantes</label>
                        <input id="participantes" name="participantes" type="number" min="1" value={participants} onChange={(event) => setParticipants(event.target.value)} required />
                        <FieldError errors={state.errors} name="participantes" />
                        <label htmlFor="motivo">Finalidade</label>
                        <textarea id="motivo" name="motivo" defaultValue={oldValue(state, 'motivo')} required minLength="3" />
                        <FieldError errors={state.errors} name="motivo" />
                        <button
                            className="botao botao-principal user-booking-submit"
                            type="submit"
                            disabled={!espacos.length || inicioEventoAntesDoPrazo}
                        >
                            Reservar
                        </button>
                    </form>
                </section>
            </div>
        </section>
    );
}

export function UserEditReservationPage({ reserva, espacos = [], tiposUtilizacao = [], state }) {
    const initialStart = localDateParts(state.old?.inicio ?? reserva.inicio);
    const initialEnd = localDateParts(state.old?.fim ?? reserva.fim);
    const [date, setDate] = useState(initialStart.date);
    const [endDate, setEndDate] = useState(initialEnd.date);
    const [startTime, setStartTime] = useState(initialStart.time);
    const [endTime, setEndTime] = useState(initialEnd.time);
    const [spaceId, setSpaceId] = useState(String(oldValue(state, 'espaco_id', reserva.espaco_id)));
    const [utilizationTypeId, setUtilizationTypeId] = useState(String(oldValue(state, 'tipo_utilizacao_id', reserva.tipo_utilizacao_id)));
    const [participants, setParticipants] = useState(oldValue(state, 'participantes', reserva.participantes));
    const selectedUtilizationType = tiposUtilizacao.find((type) => String(type.id) === utilizationTypeId);
    const isEvent = selectedUtilizationType?.codigo === 'EVENTO';

    return (
        <section className="cartao user-edit-reservation">
            <div className="user-page-heading">
                <div>
                    <h2>Alterar reserva</h2>
                    <p>Atualiza os dados do pedido de reserva.</p>
                </div>
            </div>
            <form method="POST" action={`/utilizador/reservas/${reserva.id}`}>
                <CsrfField token={state.csrfToken} />
                <input type="hidden" name="_method" value="PUT" />
                <input type="hidden" name="inicio" value={date && startTime ? `${date}T${startTime}` : ''} />
                <input type="hidden" name="fim" value={endDate && endTime ? `${isEvent ? endDate : date}T${endTime}` : ''} />
                <label htmlFor="edit-espaco">Espaço</label>
                <select id="edit-espaco" name="espaco_id" value={spaceId} onChange={(event) => setSpaceId(event.target.value)} required>
                    {espacos.map((space) => (
                        <option key={space.id} value={space.id}>{spaceName(space)} · {space.capacidade} lugares</option>
                    ))}
                </select>
                <FieldError errors={state.errors} name="espaco_id" />
                <label htmlFor="edit-tipo-utilizacao">Tipo de utilização</label>
                <select
                    id="edit-tipo-utilizacao"
                    name="tipo_utilizacao_id"
                    value={utilizationTypeId}
                    onChange={(event) => {
                        const nextTypeId = event.target.value;
                        const nextType = tiposUtilizacao.find((type) => String(type.id) === nextTypeId);

                        setUtilizationTypeId(nextTypeId);
                        if (nextType?.codigo !== 'EVENTO') {
                            setEndDate(date);
                        }
                    }}
                    required
                >
                    {tiposUtilizacao.map((type) => <option key={type.id} value={type.id}>{type.nome}</option>)}
                </select>
                <FieldError errors={state.errors} name="tipo_utilizacao_id" />
                <label htmlFor="edit-data">Data de início</label>
                <input
                    id="edit-data"
                    type="date"
                    value={date}
                    onChange={(event) => {
                        const nextDate = event.target.value;

                        setDate(nextDate);
                        if (endDate < nextDate) {
                            setEndDate(nextDate);
                        }
                    }}
                    required
                />
                {isEvent && (
                    <>
                        <p className="user-event-note">
                            O espaço fica reservado continuamente entre a data e hora de início e a data e hora de fim.
                            Ao alterar a data de início, mantém pelo menos 7 dias de antecedência.
                        </p>
                        <label htmlFor="edit-data-fim">Data de fim</label>
                        <input
                            id="edit-data-fim"
                            type="date"
                            min={date}
                            value={endDate}
                            onChange={(event) => setEndDate(event.target.value)}
                            required
                        />
                    </>
                )}
                <div className="user-time-fields">
                    <label htmlFor="edit-hora-inicio">Hora de início
                        <input id="edit-hora-inicio" type="time" value={startTime} onChange={(event) => setStartTime(event.target.value)} required />
                    </label>
                    <label htmlFor="edit-hora-fim">Hora de fim
                        <input id="edit-hora-fim" type="time" value={endTime} onChange={(event) => setEndTime(event.target.value)} required />
                    </label>
                </div>
                <FieldError errors={state.errors} name="inicio" />
                <FieldError errors={state.errors} name="fim" />
                <label htmlFor="edit-participantes">Participantes</label>
                <input id="edit-participantes" name="participantes" type="number" min="1" value={participants} onChange={(event) => setParticipants(event.target.value)} required />
                <FieldError errors={state.errors} name="participantes" />
                <label htmlFor="edit-motivo">Finalidade</label>
                <textarea id="edit-motivo" name="motivo" defaultValue={oldValue(state, 'motivo', reserva.motivo)} required minLength="3" />
                <FieldError errors={state.errors} name="motivo" />
                <div className="acoes-formulario">
                    <a className="botao botao-secundario" href="/utilizador/reservas">Cancelar</a>
                    <button className="botao botao-principal" type="submit">Guardar alterações</button>
                </div>
            </form>
        </section>
    );
}
