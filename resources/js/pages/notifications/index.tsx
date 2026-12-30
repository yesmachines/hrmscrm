import { Head, Link, router } from '@inertiajs/react';
import { Bell, Check, CheckCheck, ExternalLink } from 'lucide-react';
import {
    index as notificationsIndex,
    markAllAsRead,
    markAsRead,
} from '@/actions/App/Http/Controllers/NotificationController';
import Heading from '@/components/heading';
import type { PaginationLink } from '@/components/pagination';
import { PaginationFooter } from '@/components/pagination';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import type { AppNotification } from '@/types';

type PaginatedNotifications = {
    data: AppNotification[];
    links: PaginationLink[];
    per_page: number;
    total: number;
};

type ModuleOption = {
    value: string;
    label: string;
};

export default function NotificationsIndex({
    notifications,
    unreadCount,
    filters,
    modules,
}: {
    notifications: PaginatedNotifications;
    unreadCount: number;
    filters: {
        module: string;
        status: string;
    };
    modules: ModuleOption[];
}) {
    const applyFilters = (
        next: Partial<{ module: string; status: string }>,
    ) => {
        router.get(
            notificationsIndex.url({
                query: {
                    module: next.module ?? filters.module,
                    status: next.status ?? filters.status,
                },
            }),
            {},
            { preserveState: true, preserveScroll: true },
        );
    };

    const handleMarkRead = (id: string) => {
        router.post(markAsRead.url(id), {}, { preserveScroll: true });
    };

    const handleMarkAllRead = () => {
        router.post(markAllAsRead.url(), {}, { preserveScroll: true });
    };

    return (
        <>
            <Head title="Notifications" />

            <div className="mx-auto flex w-full max-w-full flex-1 flex-col gap-6 p-6 md:p-8 2xl:max-w-[1400px]">
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <Heading
                        title="Notifications"
                        description="Role-based HR, Admin, and Finance alerts requiring review or follow-up"
                    />
                    {unreadCount > 0 && (
                        <Button
                            type="button"
                            variant="outline"
                            onClick={handleMarkAllRead}
                        >
                            <CheckCheck className="mr-2 size-4" />
                            Mark all as read ({unreadCount})
                        </Button>
                    )}
                </div>

                <div className="flex flex-wrap items-center gap-3">
                    <div className="flex rounded-lg border border-border bg-white p-1">
                        {[
                            { value: 'all', label: 'All' },
                            { value: 'unread', label: 'Unread' },
                        ].map((tab) => (
                            <button
                                key={tab.value}
                                type="button"
                                onClick={() =>
                                    applyFilters({ status: tab.value })
                                }
                                className={`rounded-md px-3 py-1.5 text-sm font-medium transition-colors ${
                                    filters.status === tab.value
                                        ? 'bg-primary text-primary-foreground'
                                        : 'text-muted-foreground hover:text-foreground'
                                }`}
                            >
                                {tab.label}
                            </button>
                        ))}
                    </div>

                    <select
                        value={filters.module}
                        onChange={(event) =>
                            applyFilters({ module: event.target.value })
                        }
                        className="h-9 rounded-md border border-input bg-white px-3 text-sm text-foreground"
                        aria-label="Filter by module"
                    >
                        <option value="">All modules</option>
                        {modules.map((mod) => (
                            <option key={mod.value} value={mod.value}>
                                {mod.label}
                            </option>
                        ))}
                    </select>
                </div>

                <div className="overflow-hidden rounded-2xl border border-border bg-white shadow-sm">
                    {notifications.data.length === 0 ? (
                        <div className="flex flex-col items-center justify-center gap-2 px-6 py-16 text-center text-muted-foreground">
                            <Bell className="size-8 opacity-40" />
                            <p className="text-sm font-medium">
                                No notifications match the current filters.
                            </p>
                        </div>
                    ) : (
                        <ul className="divide-y divide-border">
                            {notifications.data.map((item) => (
                                <li
                                    key={item.id}
                                    className={`flex flex-wrap items-start justify-between gap-4 px-5 py-4 transition-colors ${
                                        item.is_read
                                            ? 'bg-white'
                                            : 'bg-primary/5'
                                    }`}
                                >
                                    <div className="min-w-0 flex-1 space-y-1">
                                        <div className="flex flex-wrap items-center gap-2">
                                            {!item.is_read && (
                                                <span className="size-2 rounded-full bg-primary" />
                                            )}
                                            <span className="text-sm font-semibold text-foreground">
                                                {item.title}
                                            </span>
                                            {item.module && (
                                                <Badge
                                                    variant="secondary"
                                                    className="capitalize"
                                                >
                                                    {item.module}
                                                </Badge>
                                            )}
                                        </div>
                                        <p className="text-sm text-muted-foreground">
                                            {item.body}
                                        </p>
                                        <p className="text-xs text-muted-foreground">
                                            {item.created_at_human ??
                                                item.created_at ??
                                                ''}
                                        </p>
                                    </div>

                                    <div className="flex shrink-0 items-center gap-2">
                                        {item.route && (
                                            <Button
                                                asChild
                                                variant="outline"
                                                size="sm"
                                            >
                                                <Link href={item.route}>
                                                    <ExternalLink className="mr-1.5 size-3.5" />
                                                    Open
                                                </Link>
                                            </Button>
                                        )}
                                        {!item.is_read && (
                                            <Button
                                                type="button"
                                                variant="ghost"
                                                size="sm"
                                                onClick={() =>
                                                    handleMarkRead(item.id)
                                                }
                                            >
                                                <Check className="mr-1.5 size-3.5" />
                                                Mark read
                                            </Button>
                                        )}
                                    </div>
                                </li>
                            ))}
                        </ul>
                    )}

                    <PaginationFooter
                        currentPage={notifications.current_page}
                        lastPage={notifications.last_page}
                        total={notifications.total}
                        itemLabel="notifications"
                        links={notifications.links}
                        perPage={notifications.per_page}
                    />
                </div>
            </div>
        </>
    );
}
