import { useEffect } from 'react';
import AppLayout from './components/AppLayout.jsx';
import { ChallengePage, LoginPage, TwoFactorSetupPage } from './pages/AuthPages.jsx';
import {
    DashboardPage,
    MyReservationsPage,
    ReservationPage,
    UserEditReservationPage,
} from './pages/DashboardPages.jsx';
import {
    AdminAuditPage,
    AdminCreateSpacePage,
    AdminDashboardPage,
    AdminDeactivateSpacePage,
    AdminEquipmentPage,
    AdminExportPage,
    AdminReportsPage,
    AdminSpacesPage,
    AdminUsersPage,
} from './pages/AdminPages.jsx';
import AccountPage from './pages/AccountPage.jsx';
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
    'auth.two-factor-setup': TwoFactorSetupPage,
    dashboard: DashboardPage,
    'admin.dashboard': AdminDashboardPage,
    'admin.spaces': AdminSpacesPage,
    'admin.create-space': AdminCreateSpacePage,
    'admin.deactivate-space': AdminDeactivateSpacePage,
    'admin.equipment': AdminEquipmentPage,
    'admin.users': AdminUsersPage,
    'admin.reports': AdminReportsPage,
    'admin.export': AdminExportPage,
    'admin.audit': AdminAuditPage,
    'user.reservation': ReservationPage,
    'user.reservations': MyReservationsPage,
    'user.edit-reservation': UserEditReservationPage,
    'account.profile': AccountPage,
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
};

const pageTitles = {
    'auth.login': 'Entrar',
    'auth.two-factor-challenge': 'Verificação',
    'auth.two-factor-setup': 'Configurar autenticação',
    dashboard: 'Início',
    'admin.dashboard': 'Área da Administração',
    'admin.spaces': 'Gestão de espaços',
    'admin.create-space': 'Criar espaço',
    'admin.deactivate-space': 'Desativar espaço',
    'admin.equipment': 'Equipamentos reserváveis',
    'admin.users': 'Utilizadores e perfis',
    'admin.reports': 'Relatórios de utilização',
    'admin.export': 'Exportação de dados',
    'admin.audit': 'Consulta de auditoria',
    'user.reservation': 'Reservar espaço',
    'user.reservations': 'As minhas reservas',
    'user.edit-reservation': 'Alterar reserva',
    'account.profile': 'Gestão da conta',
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

    return (
        <AppLayout user={state.auth} state={state} title={title}>
            <Page {...page.props} state={state} />
        </AppLayout>
    );
}
