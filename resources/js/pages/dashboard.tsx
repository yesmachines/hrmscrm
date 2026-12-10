import { Head, Link, usePage } from '@inertiajs/react';
import {
    ArrowUpRight,
    Boxes,
    CalendarCheck,
    CalendarDays,
    CalendarOff,
    FileClock,
    FileText,
    Gift,
    Lightbulb,
    Plus,
    UserCheck,
    UserPlus,
    Users,
} from 'lucide-react';
import type { ComponentType, ReactNode } from 'react';
import {
    BarList,
    ColumnChart,
    DonutChart,
} from '@/components/dashboard/charts';
import type { ChartDatum } from '@/components/dashboard/charts';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { formatDate, formatDateTime } from '@/lib/date-format';
import { cn } from '@/lib/utils';
import { dashboard } from '@/routes';

type DashboardProps = {
    stats: {
        employees: { active: number; inactive: number; total: number };
        organisations: number;
        departments: number;
        pending_leave_requests: number;
        documents: {
            awaiting_review: number;
            expiring_soon: number;
            expired: number;
        };
        pending_asset_requests: number;
        pending_visits: number;
        pending_rewards: number;
        pending_ideas: number;
    };
    charts: {
        leave_by_status: ChartDatum[];
        leave_by_month: { year: number; months: ChartDatum[] };
        employees_by_division: ChartDatum[];
        documents_by_type: ChartDatum[];
    };
    upcoming_events: {
        id: number;
        title: string;
        type: string | null;
        start_datetime: string | null;
        is_upcoming: boolean;
    }[];
    expiring_documents: {
        id: number;
        employee_name: string;
        document_name: string | null;
        expiry_date: string | null;
        days_remaining: number;
    }[];
    recent_leave_requests: {
        id: number;
        employee_name: string;
        leave_type: string | null;
        start_date: string | null;
        end_date: string | null;
        total_days: number | null;
        status: string;
    }[];
};

const leaveStatusColors = ['#f59e0b', '#10b981', '#f43f5e', '#94a3b8'];

const leaveStatusBadge: Record<string, string> = {
    applied: 'border-amber-200 bg-amber-50 text-amber-700',
    approved: 'border-emerald-200 bg-emerald-50 text-emerald-700',
    rejected: 'border-rose-200 bg-rose-50 text-rose-700',
    cancelled: 'border-slate-200 bg-slate-50 text-slate-600',
};

const quickActions = [
    { label: 'Add employee', href: '/employees/create', icon: UserPlus },
    { label: 'Apply leave', href: '/leave-requests/create', icon: CalendarDays },
    { label: 'Add event', href: '/events/create', icon: Plus },
] as const;

type KpiCardProps = {
    title: string;
    value: number;
    description: ReactNode;
    href: string;
    icon: ComponentType<{ className?: string }>;
    tone: string;
};

function KpiCard({
    title,
    value,
    description,
    href,
    icon: Icon,
    tone,
}: KpiCardProps) {
    return (
        <Link
            href={href}
            className="group relative flex flex-col gap-4 rounded-2xl border border-border/60 bg-card p-5 shadow-sm transition-all duration-300 hover:-translate-y-1 hover:border-primary/30 hover:shadow-lg hover:shadow-primary/5"
        >
            <div className="flex items-start justify-between">
                <div
                    className={cn(
                        'flex size-11 items-center justify-center rounded-xl',
                        tone,
                    )}
                >
                    <Icon className="size-5" />
                </div>
                <ArrowUpRight className="size-4 text-muted-foreground opacity-0 transition-opacity group-hover:opacity-100" />
            </div>
            <div>
                <p className="text-3xl font-bold tracking-tight text-foreground">
                    {value}
                </p>
                <p className="mt-1 text-sm font-medium text-foreground">
                    {title}
                </p>
                <p className="mt-0.5 text-xs text-muted-foreground">
                    {description}
                </p>
            </div>
        </Link>
    );
}

function Panel({
    title,
    description,
    action,
    className,
    children,
}: {
    title: string;
    description?: string;
    action?: { label: string; href: string };
    className?: string;
    children: ReactNode;
}) {
    return (
        <section
            className={cn(
                'flex flex-col gap-5 rounded-2xl border border-border/60 bg-card p-5 shadow-sm',
                className,
            )}
        >
            <div className="flex items-start justify-between gap-3">
                <div>
                    <h2 className="text-base font-semibold tracking-tight text-foreground">
                        {title}
                    </h2>
                    {description && (
                        <p className="mt-0.5 text-xs text-muted-foreground">
                            {description}
                        </p>
                    )}
                </div>
                {action && (
                    <Link
                        href={action.href}
                        className="shrink-0 text-xs font-medium text-primary hover:underline"
                    >
                        {action.label}
                    </Link>
                )}
            </div>
            {children}
        </section>
    );
}

function EmptyState({ message }: { message: string }) {
    return (
        <div className="flex flex-1 items-center justify-center rounded-xl border border-dashed border-border py-10 text-center text-sm text-muted-foreground">
            {message}
        </div>
    );
}

function greeting(): string {
    const hour = new Date().getHours();

    if (hour < 12) {
        return 'Good morning';
    }

    return hour < 18 ? 'Good afternoon' : 'Good evening';
}

function expiryLabel(daysRemaining: number): { text: string; className: string } {
    if (daysRemaining < 0) {
        return {
            text: `Expired ${Math.abs(daysRemaining)}d ago`,
            className: 'border-rose-200 bg-rose-50 text-rose-700',
        };
    }

    if (daysRemaining <= 7) {
        return {
            text: daysRemaining === 0 ? 'Expires today' : `In ${daysRemaining}d`,
            className: 'border-amber-200 bg-amber-50 text-amber-700',
        };
    }

    return {
        text: `In ${daysRemaining}d`,
        className: 'border-sky-200 bg-sky-50 text-sky-700',
    };
}

export default function Dashboard({
    stats,
    charts,
    upcoming_events: events,
    expiring_documents: expiringDocuments,
    recent_leave_requests: recentLeaveRequests,
}: DashboardProps) {
    const { auth } = usePage<{ auth: { user: { name: string } | null } }>()
        .props;
    const firstName = auth.user?.name?.split(' ')[0] ?? 'there';
    const today = new Intl.DateTimeFormat('en-GB', {
        weekday: 'long',
        day: 'numeric',
        month: 'long',
        year: 'numeric',
    }).format(new Date());

    const documentAlerts = stats.documents.expired + stats.documents.expiring_soon;
    const leaveTotal = charts.leave_by_status.reduce(
        (sum, item) => sum + item.value,
        0,
    );
    const pendingActions = [
        {
            label: 'Leave requests',
            count: stats.pending_leave_requests,
            href: '/leave-requests?status=applied',
            icon: CalendarCheck,
        },
        {
            label: 'Documents to review',
            count: stats.documents.awaiting_review,
            href: '/employee-documents',
            icon: FileText,
        },
        {
            label: 'Asset requests',
            count: stats.pending_asset_requests,
            href: '/asset-requests',
            icon: Boxes,
        },
        {
            label: 'Visit approvals',
            count: stats.pending_visits,
            href: '/visits',
            icon: UserCheck,
        },
        {
            label: 'Reward claims',
            count: stats.pending_rewards,
            href: '/rewards',
            icon: Gift,
        },
        {
            label: 'Ideas to review',
            count: stats.pending_ideas,
            href: '/ideas',
            icon: Lightbulb,
        },
    ];

    return (
        <>
            <Head title="Dashboard" />
            <div className="mx-auto flex w-full max-w-full flex-1 flex-col gap-6 p-6 md:p-8 2xl:max-w-[1600px]">
                <div className="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                    <div>
                        <h1 className="text-2xl font-bold tracking-tight text-foreground">
                            {greeting()}, {firstName}
                        </h1>
                        <p className="mt-1 text-sm text-muted-foreground">
                            {today} · Here is what is happening across your
                            workspace.
                        </p>
                    </div>
                    <div className="flex flex-wrap gap-2">
                        {quickActions.map((action) => (
                            <Button
                                key={action.label}
                                asChild
                                variant="outline"
                                size="sm"
                                className="gap-1.5 rounded-lg"
                            >
                                <Link href={action.href}>
                                    <action.icon className="size-4" />
                                    {action.label}
                                </Link>
                            </Button>
                        ))}
                    </div>
                </div>

                <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                    <KpiCard
                        title="Active employees"
                        value={stats.employees.active}
                        description={`${stats.employees.inactive} inactive · ${stats.employees.total} total`}
                        href="/employees"
                        icon={Users}
                        tone="bg-sky-50 text-sky-600"
                    />
                    <KpiCard
                        title="Organisations"
                        value={stats.organisations}
                        description={`${stats.departments} active departments`}
                        href="/organisations"
                        icon={Boxes}
                        tone="bg-violet-50 text-violet-600"
                    />
                    <KpiCard
                        title="Pending leave requests"
                        value={stats.pending_leave_requests}
                        description="Awaiting approval"
                        href="/leave-requests?status=applied"
                        icon={CalendarOff}
                        tone="bg-amber-50 text-amber-600"
                    />
                    <KpiCard
                        title="Document alerts"
                        value={documentAlerts}
                        description={`${stats.documents.expired} expired · ${stats.documents.expiring_soon} expiring in 30 days`}
                        href="/document-reminders"
                        icon={FileClock}
                        tone="bg-rose-50 text-rose-600"
                    />
                </div>

                <div className="grid gap-4 xl:grid-cols-3">
                    <Panel
                        title="Leave requests by month"
                        description={`Requests starting in ${charts.leave_by_month.year}`}
                        action={{ label: 'View all', href: '/leave-requests' }}
                        className="xl:col-span-2"
                    >
                        <ColumnChart
                            data={charts.leave_by_month.months}
                            highlightIndex={new Date().getMonth()}
                        />
                    </Panel>

                    <Panel
                        title="Leave status"
                        description="All leave requests"
                        action={{ label: 'Manage', href: '/leave-requests' }}
                    >
                        {leaveTotal > 0 ? (
                            <DonutChart
                                data={charts.leave_by_status}
                                colors={leaveStatusColors}
                                centerLabel="Requests"
                            />
                        ) : (
                            <EmptyState message="No leave requests yet." />
                        )}
                    </Panel>
                </div>

                <div className="grid gap-4 lg:grid-cols-2 xl:grid-cols-3">
                    <Panel
                        title="Pending actions"
                        description="Items waiting for review"
                    >
                        <ul className="grid gap-2">
                            {pendingActions.map((item) => (
                                <li key={item.label}>
                                    <Link
                                        href={item.href}
                                        className="group flex items-center justify-between gap-3 rounded-xl border border-border/60 px-3.5 py-2.5 transition-colors hover:border-primary/30 hover:bg-accent/50"
                                    >
                                        <span className="flex items-center gap-3 text-sm font-medium text-foreground">
                                            <span className="flex size-8 items-center justify-center rounded-lg bg-primary/10 text-primary">
                                                <item.icon className="size-4" />
                                            </span>
                                            {item.label}
                                        </span>
                                        <Badge
                                            variant="outline"
                                            className={cn(
                                                'min-w-8 justify-center rounded-full px-2.5',
                                                item.count > 0
                                                    ? 'border-amber-200 bg-amber-50 text-amber-700'
                                                    : 'text-muted-foreground',
                                            )}
                                        >
                                            {item.count}
                                        </Badge>
                                    </Link>
                                </li>
                            ))}
                        </ul>
                    </Panel>

                    <Panel
                        title="Employees by division"
                        description="Active employees, top divisions"
                        action={{ label: 'View all', href: '/employees' }}
                    >
                        {charts.employees_by_division.length > 0 ? (
                            <BarList data={charts.employees_by_division} />
                        ) : (
                            <EmptyState message="No division data available." />
                        )}
                    </Panel>

                    <Panel
                        title="Documents by type"
                        description="Most used document types"
                        action={{
                            label: 'View all',
                            href: '/employee-documents',
                        }}
                        className="lg:col-span-2 xl:col-span-1"
                    >
                        {charts.documents_by_type.length > 0 ? (
                            <BarList data={charts.documents_by_type} />
                        ) : (
                            <EmptyState message="No documents uploaded yet." />
                        )}
                    </Panel>
                </div>

                <div className="grid gap-4 lg:grid-cols-2 xl:grid-cols-3">
                    <Panel
                        title="Events"
                        description="Upcoming first, then most recent"
                        action={{ label: 'Calendar', href: '/events' }}
                    >
                        {events.length > 0 ? (
                            <ul className="grid gap-3">
                                {events.map((event) => (
                                    <li
                                        key={event.id}
                                        className="flex items-start justify-between gap-3 rounded-xl border border-border/60 px-3.5 py-3"
                                    >
                                        <div className="min-w-0">
                                            <p className="truncate text-sm font-medium text-foreground">
                                                {event.title}
                                            </p>
                                            <p className="mt-0.5 text-xs text-muted-foreground">
                                                {formatDateTime(
                                                    event.start_datetime,
                                                )}
                                                {event.type
                                                    ? ` · ${event.type}`
                                                    : ''}
                                            </p>
                                        </div>
                                        <Badge
                                            variant="outline"
                                            className={cn(
                                                'rounded-full',
                                                event.is_upcoming
                                                    ? 'border-emerald-200 bg-emerald-50 text-emerald-700'
                                                    : 'text-muted-foreground',
                                            )}
                                        >
                                            {event.is_upcoming
                                                ? 'Upcoming'
                                                : 'Past'}
                                        </Badge>
                                    </li>
                                ))}
                            </ul>
                        ) : (
                            <EmptyState message="No events scheduled." />
                        )}
                    </Panel>

                    <Panel
                        title="Document expiry alerts"
                        description="Expired or expiring within 30 days"
                        action={{ label: 'View all', href: '/document-reminders' }}
                    >
                        {expiringDocuments.length > 0 ? (
                            <ul className="grid gap-3">
                                {expiringDocuments.map((document) => {
                                    const label = expiryLabel(
                                        document.days_remaining,
                                    );

                                    return (
                                        <li
                                            key={document.id}
                                            className="flex items-start justify-between gap-3 rounded-xl border border-border/60 px-3.5 py-3"
                                        >
                                            <div className="min-w-0">
                                                <p className="truncate text-sm font-medium text-foreground">
                                                    {document.employee_name}
                                                </p>
                                                <p className="mt-0.5 truncate text-xs text-muted-foreground">
                                                    {document.document_name ??
                                                        'Document'}{' '}
                                                    ·{' '}
                                                    {formatDate(
                                                        document.expiry_date,
                                                    )}
                                                </p>
                                            </div>
                                            <Badge
                                                variant="outline"
                                                className={cn(
                                                    'rounded-full',
                                                    label.className,
                                                )}
                                            >
                                                {label.text}
                                            </Badge>
                                        </li>
                                    );
                                })}
                            </ul>
                        ) : (
                            <EmptyState message="No documents are expiring soon." />
                        )}
                    </Panel>

                    <Panel
                        title="Recent leave requests"
                        description="Latest submissions"
                        action={{ label: 'View all', href: '/leave-requests' }}
                        className="lg:col-span-2 xl:col-span-1"
                    >
                        {recentLeaveRequests.length > 0 ? (
                            <ul className="grid gap-3">
                                {recentLeaveRequests.map((leave) => (
                                    <li key={leave.id}>
                                        <Link
                                            href={`/leave-requests/${leave.id}`}
                                            className="flex items-start justify-between gap-3 rounded-xl border border-border/60 px-3.5 py-3 transition-colors hover:border-primary/30 hover:bg-accent/50"
                                        >
                                            <div className="min-w-0">
                                                <p className="truncate text-sm font-medium text-foreground">
                                                    {leave.employee_name}
                                                </p>
                                                <p className="mt-0.5 truncate text-xs text-muted-foreground">
                                                    {leave.leave_type ??
                                                        'Leave'}{' '}
                                                    ·{' '}
                                                    {formatDate(
                                                        leave.start_date,
                                                    )}{' '}
                                                    –{' '}
                                                    {formatDate(leave.end_date)}
                                                </p>
                                            </div>
                                            <Badge
                                                variant="outline"
                                                className={cn(
                                                    'rounded-full capitalize',
                                                    leaveStatusBadge[
                                                        leave.status
                                                    ],
                                                )}
                                            >
                                                {leave.status}
                                            </Badge>
                                        </Link>
                                    </li>
                                ))}
                            </ul>
                        ) : (
                            <EmptyState message="No leave requests yet." />
                        )}
                    </Panel>
                </div>
            </div>
        </>
    );
}

Dashboard.layout = {
    breadcrumbs: [
        {
            title: 'Dashboard',
            href: dashboard(),
        },
    ],
};
