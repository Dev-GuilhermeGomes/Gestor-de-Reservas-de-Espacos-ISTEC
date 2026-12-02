import { useEffect } from 'react';
import AppLayout from './components/AppLayout.jsx';
import AdminLayout from './components/AdminLayout.jsx';
import { ChallengePage, LoginPage } from './pages/AuthPages.jsx';
import AdminPage from './pages/AdminPages.jsx';
import { AdminPage as AdminUsersPage, DashboardPage, ReservationPage } from './pages/DashboardPages.jsx';
import SecurityPage from './pages/SecurityPage.jsx';
import {
    CreateRoomPage,
    CreateUnavailabilityPage,
    EditReservationPage,
    EditRoomPage,
    EditUnavailabilityPage,
    ManagerRequestsPage,
    OccupancyPage,
    RefusalPage,
    RefusalReasonPage,
    RoomsPage,
    UnavailabilitiesPage,
} from './pages/ManagerPages.jsx';
import { ServerErrors } from './components/Forms.jsx';

const pages = {
    'auth.login': LoginPage,
    'auth.two-factor-challenge': ChallengePage,
    dashboard: DashboardPage,
    admin: AdminUsersPage,
    'user.reservation': ReservationPage,
    'user.security': SecurityPage,
    'manager.requests': ManagerRequestsPage,
    'manager.reject': RefusalPage,
    'manager.reason': RefusalReasonPage,
    'manager.edit-reservation': EditReservationPage,
    'manager.occupancy': OccupancyPage,
    'manager.unavailabilities': UnavailabilitiesPage,
    'manager.create-unavailability': CreateUnavailabilityPage,
    'manager.edit-unavailability': EditUnavailabilityPage,
    'manager.rooms': RoomsPage,
    'manager.create-room': CreateRoomPage,
    'manager.edit-room': EditRoomPage,
    'admin.spaces': AdminPage,
    'admin.space-history': AdminPage,
    'admin.equipment': AdminPage,
    'admin.users': AdminPage,
    'admin.occupancy': AdminPage,
    'admin.reports': AdminPage,
    'admin.export': AdminPage,
    'admin.audit': AdminPage,
};

const pageTitles = {
    'auth.login': 'Entrar',
    'auth.two-factor-challenge': 'Verificação',
    dashboard: 'Início',
    admin: 'Área da Administração',
    'admin.spaces': 'Gestão de espaços',
    'admin.space-history': 'Histórico do espaço',
    'admin.equipment': 'Gestão de equipamentos reserváveis',
    'admin.users': 'Gestão de utilizadores e perfis',
    'admin.occupancy': 'Ocupação global',
    'admin.reports': 'Relatórios de utilização',
    'admin.export': 'Exportação de dados',
    'admin.audit': 'Consulta de auditoria',
    'user.reservation': 'Reservar espaço',
    'user.security': 'Segurança da conta',
    'manager.requests': 'Pedidos de reserva',
    'manager.reject': 'Recusar reserva',
    'manager.reason': 'Motivo da recusa',
    'manager.edit-reservation': 'Editar reserva',
    'manager.occupancy': 'Ocupação global',
    'manager.unavailabilities': 'Indisponibilidades',
    'manager.create-unavailability': 'Criar indisponibilidade',
    'manager.edit-unavailability': 'Editar indisponibilidade',
    'manager.rooms': 'Salas',
    'manager.create-room': 'Criar sala',
    'manager.edit-room': 'Editar sala',
};

export default function App({ initialPage }) {
    const page = initialPage?.page;
    const Page = pages[page?.component];
    const title = pageTitles[page?.component] ?? 'Reservas ISTEC';

    useEffect(() => {
        document.title = `${title} · Reservas ISTEC`;
    }, [title]);

    if (!Page) {
        return <main className="cartao"><h1>Página não encontrada</h1></main>;
    }

    const state = {
        auth: initialPage.auth,
        csrfToken: initialPage.csrfToken,
        errors: initialPage.errors ?? {},
        flash: initialPage.flash ?? {},
        old: initialPage.old ?? {},
    };

    if (page.component.startsWith('auth.')) {
        return <Page {...page.props} state={state} />;
    }

    if (page.component.startsWith('admin.')) {
        return (
            <AdminLayout user={state.auth} state={state} title={title}>
                <Page {...page.props} section={page.component} state={state} />
            </AdminLayout>
        );
    }

    return (
        <AppLayout user={state.auth} state={state} title={title}>
            <Page {...page.props} state={state} />
        </AppLayout>
    );
}
