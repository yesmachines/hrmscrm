<?php

namespace App\Notifications\Channels;

use App\Notifications\HrmsNotification;
use Illuminate\Notifications\Channels\DatabaseChannel;
use Illuminate\Notifications\Notification;

class HrmsDatabaseChannel extends DatabaseChannel
{
    /**
     * Build an array payload for the HrmsNotification model.
     *
     * @param  mixed  $notifiable
     * @return array<string, mixed>
     */
    protected function buildPayload($notifiable, Notification $notification): array
    {
        $payload = parent::buildPayload($notifiable, $notification);

        if ($notification instanceof HrmsNotification) {
            $payload['recipient_type'] = $notification->recipientType;
            $payload['module'] = $notification->module;
            $payload['employee_id'] = $notification->employeeId;
        } else {
            $data = $payload['data'] ?? [];
            $payload['recipient_type'] = is_array($data) ? ($data['recipient_type'] ?? 'employee') : 'employee';
            $payload['module'] = is_array($data) ? ($data['module'] ?? null) : null;
            $payload['employee_id'] = is_array($data) && isset($data['employee_id']) ? (int) $data['employee_id'] : null;
        }

        return $payload;
    }
}
