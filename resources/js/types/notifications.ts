export type AppNotification = {
    id: string;
    type: string;
    recipient_type: 'employee' | 'hr';
    employee_id: number | null;
    module: string | null;
    event: string | null;
    title: string;
    body: string;
    entity_id: number | null;
    route: string | null;
    target_roles: string[];
    actor_name: string | null;
    meta: Record<string, unknown>;
    is_read: boolean;
    read_at: string | null;
    created_at: string | null;
    created_at_human: string | null;
};

export type SharedNotifications = {
    unread_count: number;
    recent: AppNotification[];
};
