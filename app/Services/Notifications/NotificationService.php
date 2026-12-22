<?php

namespace App\Services\Notifications;

use App\Models\DeviceToken;
use App\Models\HrmsNotification;
use App\Models\SalesCrm\Employee;
use App\Models\SalesCrm\User;
use App\Notifications\HrmsNotification as HrmsNotificationMessage;
use App\Support\NotificationModule;
use App\Support\NotificationRecipientType;
use App\Support\NotificationType;
use App\Support\SalesCrmRoles;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Common notification service for both Web CRM (role-based list) and Mobile App (FCM push + API list).
 */
class NotificationService
{
    public const RECIPIENT_EMPLOYEE = NotificationRecipientType::Employee->value;

    public const RECIPIENT_HR = NotificationRecipientType::Hr->value;

    /**
     * Send an employee-scoped notification to a single employee.
     *
     * @param  array<string, mixed>  $meta
     */
    public function notifyEmployee(
        Employee|int $employee,
        NotificationType|string $event,
        NotificationModule|string $module,
        string $title,
        string $body,
        ?int $entityId = null,
        ?string $route = null,
        bool $push = true,
        array $meta = [],
        ?string $actorName = null,
    ): void {
        $eventValue = $event instanceof NotificationType ? $event->value : $event;
        $moduleValue = $module instanceof NotificationModule ? $module->value : $module;
        $employeeModel = $employee instanceof Employee
            ? $employee
            : Employee::query()->find($employee);

        if ($employeeModel === null || ! $employeeModel->user_id) {
            return;
        }

        $user = User::query()->find($employeeModel->user_id);
        if ($user === null) {
            return;
        }

        $employeeId = (int) $employeeModel->id;

        $this->dispatchAfterCommit(function () use (
            $user,
            $employeeId,
            $eventValue,
            $moduleValue,
            $title,
            $body,
            $entityId,
            $route,
            $push,
            $meta,
            $actorName,
        ): void {
            $user->notify(new HrmsNotificationMessage(
                recipientType: self::RECIPIENT_EMPLOYEE,
                event: $eventValue,
                module: $moduleValue,
                title: $title,
                body: $body,
                entityId: $entityId,
                route: $route,
                targetRoles: [],
                actorName: $actorName,
                meta: $meta,
                sendPush: $push,
                employeeId: $employeeId,
            ));
        });
    }

    /**
     * Send an employee-scoped notification to multiple employees.
     *
     * @param  iterable<int, int>  $employeeIds
     * @param  array<string, mixed>  $meta
     */
    public function notifyEmployees(
        iterable $employeeIds,
        NotificationType|string $event,
        NotificationModule|string $module,
        string $title,
        string $body,
        ?int $entityId = null,
        ?string $route = null,
        bool $push = true,
        array $meta = [],
        ?string $actorName = null,
        ?int $excludeUserId = null,
    ): void {
        $eventValue = $event instanceof NotificationType ? $event->value : $event;
        $moduleValue = $module instanceof NotificationModule ? $module->value : $module;
        $ids = collect($employeeIds)
            ->map(fn (mixed $id): int => (int) $id)
            ->filter(fn (int $id): bool => $id > 0)
            ->unique()
            ->values();

        if ($ids->isEmpty()) {
            return;
        }

        $employeeIdByUserId = Employee::query()
            ->whereIn('id', $ids->all())
            ->whereNotNull('user_id')
            ->get(['id', 'user_id'])
            ->filter(fn (Employee $emp): bool => (int) $emp->user_id > 0 && ($excludeUserId === null || (int) $emp->user_id !== $excludeUserId))
            ->mapWithKeys(fn (Employee $emp): array => [(int) $emp->user_id => (int) $emp->id])
            ->all();

        if ($employeeIdByUserId === []) {
            return;
        }

        $this->dispatchToUserEmployeeMap(
            employeeIdByUserId: $employeeIdByUserId,
            recipientType: self::RECIPIENT_EMPLOYEE,
            targetRoles: [],
            event: $eventValue,
            module: $moduleValue,
            title: $title,
            body: $body,
            entityId: $entityId,
            route: $route,
            push: $push,
            meta: $meta,
            actorName: $actorName,
        );
    }

    /**
     * Send an employee-scoped notification to all active employees (optionally scoped by organisation).
     *
     * @param  array<string, mixed>  $meta
     */
    public function notifyActiveEmployees(
        NotificationType|string $event,
        NotificationModule|string $module,
        string $title,
        string $body,
        ?int $organisationId = null,
        ?int $entityId = null,
        ?string $route = null,
        bool $push = true,
        array $meta = [],
        ?string $actorName = null,
        ?int $excludeUserId = null,
    ): void {
        $eventValue = $event instanceof NotificationType ? $event->value : $event;
        $moduleValue = $module instanceof NotificationModule ? $module->value : $module;
        $employeeIdByUserId = Employee::query()
            ->where('status', 1)
            ->whereNotNull('user_id')
            ->when($organisationId !== null, fn (Builder $query) => $query->where('organisation_id', $organisationId))
            ->get(['id', 'user_id'])
            ->filter(fn (Employee $emp): bool => (int) $emp->user_id > 0 && ($excludeUserId === null || (int) $emp->user_id !== $excludeUserId))
            ->mapWithKeys(fn (Employee $emp): array => [(int) $emp->user_id => (int) $emp->id])
            ->all();

        if ($employeeIdByUserId === []) {
            return;
        }

        $this->dispatchToUserEmployeeMap(
            employeeIdByUserId: $employeeIdByUserId,
            recipientType: self::RECIPIENT_EMPLOYEE,
            targetRoles: [],
            event: $eventValue,
            module: $moduleValue,
            title: $title,
            body: $body,
            entityId: $entityId,
            route: $route,
            push: $push,
            meta: $meta,
            actorName: $actorName,
        );
    }

    /**
     * Send a role-targeted management notification to users holding any of the given Sales CRM roles.
     *
     * @param  list<string>  $roles
     * @param  array<string, mixed>  $meta
     */
    public function notifyRoles(
        array $roles,
        NotificationType|string $event,
        NotificationModule|string $module,
        string $title,
        string $body,
        ?int $entityId = null,
        ?string $route = null,
        ?int $excludeUserId = null,
        bool $push = true,
        array $meta = [],
        ?string $actorName = null,
        ?int $employeeId = null,
    ): void {
        $eventValue = $event instanceof NotificationType ? $event->value : $event;
        $moduleValue = $module instanceof NotificationModule ? $module->value : $module;
        $normalizedRoles = array_values(array_unique(array_filter(array_map(
            fn (string $role): string => strtolower(trim($role)),
            $roles,
        ))));

        if ($normalizedRoles === []) {
            return;
        }

        $userIds = DB::connection('salescrm')
            ->table('model_has_roles as mhr')
            ->join('roles', 'roles.id', '=', 'mhr.role_id')
            ->where('mhr.model_type', SalesCrmRoles::MODEL_TYPE)
            ->whereIn('roles.name', $normalizedRoles)
            ->when($excludeUserId !== null, fn ($query) => $query->where('mhr.model_id', '<>', $excludeUserId))
            ->distinct()
            ->pluck('mhr.model_id')
            ->map(fn (mixed $id): int => (int) $id)
            ->filter(fn (int $id): bool => $id > 0)
            ->values()
            ->all();

        if ($userIds === []) {
            return;
        }

        $this->dispatchToUserIds(
            userIds: $userIds,
            recipientType: self::RECIPIENT_HR,
            targetRoles: $normalizedRoles,
            event: $eventValue,
            module: $moduleValue,
            title: $title,
            body: $body,
            entityId: $entityId,
            route: $route,
            push: $push,
            meta: $meta,
            actorName: $actorName,
            employeeId: $employeeId,
        );
    }

    /**
     * Central catalog of recipient types, modules, and notification event types.
     *
     * @return array{
     *     recipient_types: list<array{value: string, label: string}>,
     *     modules: list<array{value: string, label: string}>,
     *     types: list<array{value: string, label: string, module: string, recipient_type: string}>,
     * }
     */
    public function catalog(?NotificationRecipientType $recipientType = null): array
    {
        return [
            'recipient_types' => NotificationRecipientType::options(),
            'modules' => $recipientType === NotificationRecipientType::Hr
                ? NotificationModule::hrOptions()
                : NotificationModule::options(),
            'types' => NotificationType::options($recipientType),
        ];
    }

    /**
     * Paginated notifications strictly isolated by recipient_type and (for HR/management) user roles.
     *
     * @return LengthAwarePaginator<int, array<string, mixed>>
     */
    public function listForUser(
        User $user,
        string $recipientType,
        ?string $module = null,
        bool $unreadOnly = false,
        int $perPage = 15,
        ?int $employeeId = null,
    ): LengthAwarePaginator {
        $perPage = max(1, min(100, $perPage));

        return $this->baseQueryForUser($user, $recipientType)
            ->when($module !== null && $module !== '', fn (Builder $query) => $query->where('module', $module))
            ->when($employeeId !== null, fn (Builder $query) => $query->where('employee_id', $employeeId))
            ->when($unreadOnly, fn (Builder $query) => $query->whereNull('read_at'))
            ->latest('created_at')
            ->paginate($perPage)
            ->through(fn (HrmsNotification $notification): array => $this->formatNotification($notification));
    }

    public function unreadCountForUser(User $user, string $recipientType): int
    {
        return $this->baseQueryForUser($user, $recipientType)
            ->whereNull('read_at')
            ->count();
    }

    /**
     * Recent notifications for the Web CRM header bell (HR/Admin/Finance only).
     *
     * @return list<array<string, mixed>>
     */
    public function recentForAdminHeader(User $user, int $limit = 8): array
    {
        return $this->baseQueryForUser($user, self::RECIPIENT_HR)
            ->latest('created_at')
            ->limit(max(1, min(20, $limit)))
            ->get()
            ->map(fn (HrmsNotification $notification): array => $this->formatNotification($notification))
            ->all();
    }

    public function markAsRead(User $user, string $notificationId, string $recipientType): ?HrmsNotification
    {
        /** @var HrmsNotification|null $notification */
        $notification = $this->baseQueryForUser($user, $recipientType)
            ->where('id', $notificationId)
            ->first();

        if ($notification === null) {
            return null;
        }

        if ($notification->read_at === null) {
            $notification->markAsRead();
        }

        return $notification;
    }

    public function markAllAsRead(User $user, string $recipientType): int
    {
        return $this->baseQueryForUser($user, $recipientType)
            ->whereNull('read_at')
            ->update(['read_at' => now()]);
    }

    public function registerDeviceToken(
        User $user,
        string $token,
        string $platform = 'android',
        ?string $deviceName = null,
    ): DeviceToken {
        return DeviceToken::query()->updateOrCreate(
            ['token' => $token],
            [
                'user_id' => (int) $user->id,
                'platform' => $platform,
                'device_name' => $deviceName,
                'last_used_at' => now(),
            ],
        );
    }

    public function unregisterDeviceToken(User $user, ?string $token = null): int
    {
        $query = DeviceToken::query()->where('user_id', (int) $user->id);

        if ($token !== null && trim($token) !== '') {
            $query->where('token', trim($token));
        }

        return $query->delete();
    }

    /**
     * @return array<string, mixed>
     */
    public function formatNotification(HrmsNotification $notification): array
    {
        $data = is_array($notification->data) ? $notification->data : [];

        return [
            'id' => (string) $notification->id,
            'type' => $notification->type,
            'recipient_type' => $notification->recipient_type,
            'employee_id' => $notification->employee_id ?? (isset($data['employee_id']) ? (int) $data['employee_id'] : null),
            'module' => $notification->module ?? ($data['module'] ?? null),
            'event' => $data['event'] ?? $notification->type,
            'title' => (string) ($data['title'] ?? ''),
            'body' => (string) ($data['body'] ?? ''),
            'entity_id' => isset($data['entity_id']) ? (int) $data['entity_id'] : null,
            'route' => $data['route'] ?? null,
            'target_roles' => is_array($data['target_roles'] ?? null) ? $data['target_roles'] : [],
            'actor_name' => $data['actor_name'] ?? null,
            'meta' => is_array($data['meta'] ?? null) ? $data['meta'] : [],
            'is_read' => $notification->read_at !== null,
            'read_at' => $notification->read_at?->toISOString(),
            'created_at' => $notification->created_at?->toISOString(),
            'created_at_human' => $notification->created_at?->diffForHumans(),
        ];
    }

    /**
     * @return Builder<HrmsNotification>
     */
    private function baseQueryForUser(User $user, string $recipientType): Builder
    {
        $query = HrmsNotification::query()
            ->where('notifiable_type', User::class)
            ->where('notifiable_id', $user->id)
            ->forRecipientType($recipientType);

        if ($recipientType === self::RECIPIENT_HR) {
            $query->forRoles($user->roleNames());
        }

        return $query;
    }

    /**
     * @param  array<int, int>  $employeeIdByUserId  Map of user_id => employee_id
     * @param  list<string>  $targetRoles
     * @param  array<string, mixed>  $meta
     */
    private function dispatchToUserEmployeeMap(
        array $employeeIdByUserId,
        string $recipientType,
        array $targetRoles,
        string $event,
        string $module,
        string $title,
        string $body,
        ?int $entityId,
        ?string $route,
        bool $push,
        array $meta,
        ?string $actorName,
    ): void {
        $this->dispatchAfterCommit(function () use (
            $employeeIdByUserId,
            $recipientType,
            $targetRoles,
            $event,
            $module,
            $title,
            $body,
            $entityId,
            $route,
            $push,
            $meta,
            $actorName,
        ): void {
            foreach (array_chunk(array_keys($employeeIdByUserId), 200) as $chunk) {
                $users = User::query()->whereIn('id', $chunk)->get();

                foreach ($users as $user) {
                    $user->notify(new HrmsNotificationMessage(
                        recipientType: $recipientType,
                        event: $event,
                        module: $module,
                        title: $title,
                        body: $body,
                        entityId: $entityId,
                        route: $route,
                        targetRoles: $targetRoles,
                        actorName: $actorName,
                        meta: $meta,
                        sendPush: $push,
                        employeeId: $employeeIdByUserId[(int) $user->id] ?? null,
                    ));
                }
            }
        });
    }

    /**
     * @param  list<int>  $userIds
     * @param  list<string>  $targetRoles
     * @param  array<string, mixed>  $meta
     */
    private function dispatchToUserIds(
        array $userIds,
        string $recipientType,
        array $targetRoles,
        string $event,
        string $module,
        string $title,
        string $body,
        ?int $entityId,
        ?string $route,
        bool $push,
        array $meta,
        ?string $actorName,
        ?int $employeeId = null,
    ): void {
        $this->dispatchAfterCommit(function () use (
            $userIds,
            $recipientType,
            $targetRoles,
            $event,
            $module,
            $title,
            $body,
            $entityId,
            $route,
            $push,
            $meta,
            $actorName,
            $employeeId,
        ): void {
            foreach (array_chunk($userIds, 200) as $chunk) {
                $users = User::query()->whereIn('id', $chunk)->get();

                foreach ($users as $user) {
                    $user->notify(new HrmsNotificationMessage(
                        recipientType: $recipientType,
                        event: $event,
                        module: $module,
                        title: $title,
                        body: $body,
                        entityId: $entityId,
                        route: $route,
                        targetRoles: $targetRoles,
                        actorName: $actorName,
                        meta: $meta,
                        sendPush: $push,
                        employeeId: $employeeId,
                    ));
                }
            }
        });
    }

    private function dispatchAfterCommit(callable $callback): void
    {
        if (! app()->runningUnitTests() && DB::transactionLevel() > 0) {
            DB::afterCommit($callback);

            return;
        }

        $callback();
    }
}
