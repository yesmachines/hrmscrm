import { Link, router, usePage } from '@inertiajs/react';
import { Bell, CheckCheck } from 'lucide-react';
import {
    index as notificationsIndex,
    markAllAsRead,
    markAsRead,
} from '@/actions/App/Http/Controllers/NotificationController';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import type { AppNotification } from '@/types';

export function HeaderNotifications() {
    const { notifications } = usePage().props;
    const unreadCount = notifications?.unread_count ?? 0;
    const recent = notifications?.recent ?? [];

    const handleNotificationClick = (item: AppNotification) => {
        const target = item.route ?? notificationsIndex.url();

        if (!item.is_read) {
            router.post(
                markAsRead.url(item.id),
                {},
                {
                    preserveScroll: true,
                    onSuccess: () => {
                        if (item.route) {
                            router.visit(target);
                        }
                    },
                },
            );

            return;
        }

        router.visit(target);
    };

    const handleMarkAllRead = () => {
        router.post(markAllAsRead.url(), {}, { preserveScroll: true });
    };

    return (
        <DropdownMenu>
            <DropdownMenuTrigger asChild>
                <Button
                    type="button"
                    variant="ghost"
                    size="icon"
                    className="relative text-muted-foreground hover:bg-muted hover:text-foreground"
                    aria-label="Notifications"
                    data-test="header-notifications-trigger"
                >
                    <Bell className="size-5" aria-hidden="true" />
                    {unreadCount > 0 && (
                        <span className="absolute -top-0.5 -right-0.5 flex h-4 min-w-4 items-center justify-center rounded-full bg-destructive px-1 text-[10px] font-semibold text-destructive-foreground">
                            {unreadCount > 99 ? '99+' : unreadCount}
                        </span>
                    )}
                </Button>
            </DropdownMenuTrigger>
            <DropdownMenuContent
                className="w-80 rounded-xl p-0 sm:w-96"
                align="end"
                sideOffset={8}
            >
                <div className="flex items-center justify-between border-b border-border px-4 py-3">
                    <div className="flex items-center gap-2">
                        <span className="text-sm font-semibold">
                            Notifications
                        </span>
                        {unreadCount > 0 && (
                            <Badge variant="secondary" className="text-xs">
                                {unreadCount} unread
                            </Badge>
                        )}
                    </div>
                    {unreadCount > 0 && (
                        <button
                            type="button"
                            onClick={handleMarkAllRead}
                            className="inline-flex items-center gap-1 text-xs font-medium text-primary hover:underline"
                        >
                            <CheckCheck className="size-3.5" />
                            Mark all read
                        </button>
                    )}
                </div>

                <div className="max-h-96 overflow-y-auto">
                    {recent.length === 0 ? (
                        <div className="px-4 py-8 text-center text-sm text-muted-foreground">
                            No notifications yet.
                        </div>
                    ) : (
                        recent.map((item) => (
                            <DropdownMenuItem
                                key={item.id}
                                onSelect={(event) => {
                                    event.preventDefault();
                                    handleNotificationClick(item);
                                }}
                                className={`flex cursor-pointer flex-col items-start gap-1 rounded-none border-b border-border/60 px-4 py-3 last:border-b-0 ${
                                    item.is_read
                                        ? 'opacity-75'
                                        : 'bg-primary/5 font-medium'
                                }`}
                            >
                                <div className="flex w-full items-center justify-between gap-2">
                                    <span className="truncate text-sm font-medium text-foreground">
                                        {item.title}
                                    </span>
                                    {!item.is_read && (
                                        <span className="size-2 shrink-0 rounded-full bg-primary" />
                                    )}
                                </div>
                                <p className="line-clamp-2 text-xs font-normal text-muted-foreground">
                                    {item.body}
                                </p>
                                <div className="flex w-full items-center justify-between text-[11px] text-muted-foreground">
                                    <span className="capitalize">
                                        {item.module ?? 'system'}
                                    </span>
                                    <span>{item.created_at_human ?? ''}</span>
                                </div>
                            </DropdownMenuItem>
                        ))
                    )}
                </div>

                <DropdownMenuSeparator className="my-0" />
                <div className="p-2">
                    <Button
                        asChild
                        variant="ghost"
                        size="sm"
                        className="w-full justify-center text-xs font-medium text-primary"
                    >
                        <Link href={notificationsIndex.url()}>
                            View all notifications
                        </Link>
                    </Button>
                </div>
            </DropdownMenuContent>
        </DropdownMenu>
    );
}
