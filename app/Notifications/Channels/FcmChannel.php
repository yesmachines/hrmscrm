<?php

namespace App\Notifications\Channels;

use App\Services\Notifications\FirebasePushService;
use Illuminate\Notifications\Notification;

class FcmChannel
{
    public function __construct(
        private readonly FirebasePushService $firebasePushService,
    ) {}

    public function send(mixed $notifiable, Notification $notification): void
    {
        if (! method_exists($notification, 'toFcm')) {
            return;
        }

        $userId = method_exists($notifiable, 'getKey') ? (int) $notifiable->getKey() : 0;
        if ($userId <= 0) {
            return;
        }

        /** @var array{title?: string, body?: string, data?: array<string, string>} $payload */
        $payload = $notification->toFcm($notifiable);

        $title = (string) ($payload['title'] ?? '');
        $body = (string) ($payload['body'] ?? '');
        $data = is_array($payload['data'] ?? null) ? $payload['data'] : [];

        if ($title === '' && $body === '') {
            return;
        }

        $this->firebasePushService->sendToUser($userId, $title, $body, $data);
    }
}
