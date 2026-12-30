import { Link } from '@inertiajs/react';
import {
    AlertTriangle,
    Award,
    Briefcase,
    Building2,
    Calendar,
    CalendarDays,
    CalendarPlus,
    DollarSign,
    FileStack,
    FileText,
    Files,
    FolderTree,
    Inbox,
    Laptop,
    LayoutGrid,
    Lightbulb,
    Mail,
    MapPin,
    Shield,
    Tags,
    TrendingUp,
    UserCheck,
    Users,
    Wallet,
} from 'lucide-react';
import { index as designationsIndex } from '@/actions/App/Http/Controllers/Designation/DesignationController';
import { index as documentCategoriesIndex } from '@/actions/App/Http/Controllers/Documents/DocumentCategoryController';
import { index as documentTemplatesIndex } from '@/actions/App/Http/Controllers/Documents/DocumentTemplateController';
import { index as documentTypesIndex } from '@/actions/App/Http/Controllers/Documents/DocumentTypeController';
import { index as employeesIndex } from '@/actions/App/Http/Controllers/Employees/EmployeeController';
import { index as employeeManagersIndex } from '@/actions/App/Http/Controllers/Employees/EmployeeManagerController';
import { index as ideasIndex } from '@/actions/App/Http/Controllers/IdeaController';
import { index as festivalsIndex } from '@/actions/App/Http/Controllers/Leave/FestivalController';
import { index as leaveBalancesIndex } from '@/actions/App/Http/Controllers/Leave/LeaveBalanceController';
import { index as leaveHistoriesIndex } from '@/actions/App/Http/Controllers/Leave/LeaveHistoryController';
import { index as leaveRequestsIndex } from '@/actions/App/Http/Controllers/Leave/LeaveRequestController';
import { index as leaveTemplatesIndex } from '@/actions/App/Http/Controllers/Leave/LeaveTemplateController';
import { index as leaveTypesIndex } from '@/actions/App/Http/Controllers/Leave/LeaveTypeController';
import { index as departmentsIndex } from '@/actions/App/Http/Controllers/Organisation/DepartmentController';
import { index as officeLocationsIndex } from '@/actions/App/Http/Controllers/Organisation/OfficeLocationController';
import { index as organisationsIndex } from '@/actions/App/Http/Controllers/Organisation/OrganisationController';
import AppLogo from '@/components/app-logo';
import { NavMain } from '@/components/nav-main';
import {
    Sidebar,
    SidebarContent,
    SidebarHeader,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
} from '@/components/ui/sidebar';
import { dashboard } from '@/routes';
import type { NavItem } from '@/types';

const mainNavItems: NavItem[] = [
    {
        title: 'Dashboard',
        href: dashboard(),
        icon: LayoutGrid,
    },
    {
        title: 'Employees',
        href: employeesIndex(),
        icon: Users,
        items: [
            {
                title: 'Employees',
                href: employeesIndex(),
                icon: Users,
            },
            {
                title: 'Assign to Manager',
                href: employeeManagersIndex(),
                icon: UserCheck,
            },
        ],
    },
    {
        title: 'Ideas',
        href: ideasIndex(),
        icon: Lightbulb,
    },
    {
        title: 'Organisation',
        icon: Building2,
        href: organisationsIndex(),
        items: [
            {
                title: 'Organisations',
                href: organisationsIndex(),
                icon: Building2,
            },
            {
                title: 'Office locations',
                href: officeLocationsIndex(),
                icon: MapPin,
            },
            {
                title: 'Departments',
                href: departmentsIndex(),
                icon: FolderTree,
            },
            {
                title: 'Designations',
                href: designationsIndex(),
                icon: Briefcase,
            },
        ],
    },
    {
        title: 'Documents',
        icon: Files,
        href: '/employee-documents',
        items: [
            {
                title: 'All Documents',
                href: '/employee-documents',
                icon: FileText,
            },
            {
                title: 'Letter Requests',
                href: '/letter-requests',
                icon: Mail,
            },
            {
                title: 'HR Policies',
                href: '/hr-policies',
                icon: Shield,
            },
            {
                title: 'Expiry Reminders',
                href: '/document-reminders',
                icon: AlertTriangle,
            },
            {
                title: 'Categories',
                href: documentCategoriesIndex(),
                icon: FolderTree,
            },
            {
                title: 'Types',
                href: documentTypesIndex(),
                icon: Files,
            },
            {
                title: 'Templates',
                href: documentTemplatesIndex(),
                icon: FileStack,
            },
        ],
    },
    {
        title: 'Leave',
        icon: CalendarDays,
        href: leaveTypesIndex(),
        items: [
            {
                title: 'Apply leave',
                href: '/leave-requests/create',
                icon: CalendarPlus,
            },
            {
                title: 'Leave requests',
                href: leaveRequestsIndex(),
                icon: CalendarDays,
            },
            {
                title: 'WFH schedules',
                href: '/wfh-schedules',
                icon: CalendarDays,
            },
            {
                title: 'Leave balances',
                href: leaveBalancesIndex(),
                icon: CalendarDays,
            },
            {
                title: 'Leave histories',
                href: leaveHistoriesIndex(),
                icon: CalendarDays,
            },
            {
                title: 'Types & policies',
                href: leaveTypesIndex(),
                icon: CalendarDays,
            },
            {
                title: 'Leave templates',
                href: leaveTemplatesIndex(),
                icon: FileStack,
            },
            {
                title: 'Festivals and holidays',
                href: festivalsIndex(),
                icon: CalendarDays,
            },
        ],
    },
    {
        title: 'Visits',
        icon: UserCheck,
        href: '/visits',
    },
    {
        title: 'Events',
        icon: Calendar,
        href: '/events',
        items: [
            {
                title: 'Events Calendar',
                href: '/events',
                icon: Calendar,
            },
            {
                title: 'Event Types',
                href: '/event-types',
                icon: Tags,
            },
        ],
    },
    {
        title: 'Assets',
        icon: Laptop,
        href: '/assets',
        items: [
            {
                title: 'Assets Inventory',
                href: '/assets',
                icon: Laptop,
            },
            {
                title: 'Asset Requests',
                href: '/asset-requests',
                icon: Inbox,
            },
            {
                title: 'Asset Categories',
                href: '/asset-categories',
                icon: FolderTree,
            },
        ],
    },
    {
        title: 'Wallets',
        icon: Wallet,
        href: '/wallets/average-earnings',
        items: [
            {
                title: 'Net Average Earnings',
                href: '/wallets/average-earnings',
                icon: TrendingUp,
            },
            {
                title: 'Salaries',
                href: '/salaries',
                icon: DollarSign,
            },
            {
                title: 'Rewards',
                icon: Award,
                href: '/rewards',
                items: [
                    {
                        title: 'Reward Claims',
                        href: '/rewards',
                        icon: Award,
                    },
                    {
                        title: 'Reward Categories',
                        href: '/reward-categories',
                        icon: FolderTree,
                    },
                ],
            },
            {
                title: 'Benefits',
                icon: Briefcase,
                href: '/benefit-requests',
                items: [
                    {
                        title: 'Benefit Requests',
                        href: '/benefit-requests',
                        icon: Inbox,
                    },
                    {
                        title: 'Benefit Types',
                        href: '/benefit-types',
                        icon: FolderTree,
                    },
                ],
            },
            {
                title: 'Deductions',
                icon: Wallet,
                href: '/deductions',
                items: [
                    {
                        title: 'Deductions',
                        href: '/deductions',
                        icon: Wallet,
                    },
                    {
                        title: 'Deduction Types',
                        href: '/deduction-types',
                        icon: FolderTree,
                    },
                ],
            },
        ],
    },
    {
        title: 'Socials Moderation',
        icon: UserCheck, // Or a relevant icon, maybe MessageSquare or Shield if imported, but UserCheck is already imported
        href: '/socials/moderation',
    },
];

export function AppSidebar() {
    return (
        <Sidebar collapsible="icon" variant="inset">
            <SidebarHeader>
                <SidebarMenu>
                    <SidebarMenuItem>
                        <SidebarMenuButton size="lg" asChild>
                            <Link href={dashboard()} prefetch>
                                <AppLogo />
                            </Link>
                        </SidebarMenuButton>
                    </SidebarMenuItem>
                </SidebarMenu>
            </SidebarHeader>

            <SidebarContent>
                <NavMain items={mainNavItems} />
            </SidebarContent>
        </Sidebar>
    );
}
