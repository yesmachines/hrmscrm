<?php

namespace App\Notifications;

use App\Notifications\Channels\FcmChannel;
use App\Notifications\Channels\HrmsDatabaseChannel;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;

class HrmsNotification extends Notification implements ShouldQueue
{
    use Queueable;

    /**
     * @param  list<string>  $targetRoles
     * @param  array<string, mixed>  $meta
     */
    public function __construct(
        public readonly string $recipientType,
        public readonly string $event,
        public readonly string $module,
        public readonly string $title,
        public readonly string $body,
        public readonly ?int $entityId = null,
        public readonly ?string $route = null,
        public readonly array $targetRoles = [],
        public readonly ?string $actorName = null,
        public readonly array $meta = [],
        public readonly bool $sendPush = true,
        public readonly ?int $employeeId = null,
    ) {
        if (! app()->runningUnitTests()) {
            $this->afterCommit();
        }
    }

    public function databaseType(mixed $notifiable): string
    {
        return $this->event;
    }

    /**
     * @return list<class-string>
     */
    public function via(mixed $notifiable): array
    {
        return $this->sendPush
            ? [HrmsDatabaseChannel::class, FcmChannel::class]
            : [HrmsDatabaseChannel::class];
    }

    /**
     * @return array<string, mixed>
     */
    public function toDatabase(mixed $notifiable): array
    {
        return [
            'recipient_type' => $this->recipientType,
            'employee_id' => $this->employeeId,
            'event' => $this->event,
            'module' => $this->module,
            'title' => $this->title,
            'body' => $this->body,
            'entity_id' => $this->entityId,
            'route' => $this->route,
            'target_roles' => $this->targetRoles,
            'actor_name' => $this->actorName,
            'meta' => $this->meta,
        ];
    }

    /**
     * @return array{title: string, body: string, data: array<string, string>}
     */
    public function toFcm(mixed $notifiable): array
    {
        $data = [
            'notification_id' => (string) $this->id,
            'recipient_type' => $this->recipientType,
            'event' => $this->event,
            'module' => $this->module,
            'entity_id' => $this->entityId !== null ? (string) $this->entityId : '',
            'employee_id' => $this->employeeId !== null ? (string) $this->employeeId : '',
            'route' => $this->route ?? '',
        ];

        if ($this->targetRoles !== []) {
            $data['target_roles'] = implode(',', $this->targetRoles);
        }

        return [
            'title' => $this->title,
            'body' => $this->body,
            'data' => $data,
        ];
    }
}
