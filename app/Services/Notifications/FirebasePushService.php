<?php

namespace App\Services\Notifications;

use App\Models\DeviceToken;
use Illuminate\Contracts\Container\Container;
use Illuminate\Support\Facades\Log;
use Kreait\Firebase\Contract\Messaging;
use Kreait\Firebase\Messaging\AndroidConfig;
use Kreait\Firebase\Messaging\ApnsConfig;
use Kreait\Firebase\Messaging\CloudMessage;
use Kreait\Firebase\Messaging\Notification as FirebaseNotification;
use Mockery\MockInterface;
use Throwable;

class FirebasePushService
{
    public function __construct(
        private readonly Container $container,
    ) {}

    /**
     * Send a push notification to all registered devices of a user.
     *
     * @param  array<string, string>  $data
     */
    public function sendToUser(int $userId, string $title, string $body, array $data = []): int
    {
        $tokens = DeviceToken::query()
            ->where('user_id', $userId)
            ->pluck('token')
            ->filter()
            ->values()
            ->all();

        if ($tokens === []) {
            return 0;
        }

        return $this->sendToTokens($tokens, $title, $body, $data);
    }

    /**
     * Send a push notification to a list of FCM registration tokens.
     *
     * @param  list<string>  $tokens
     * @param  array<string, string>  $data
     */
    public function sendToTokens(array $tokens, string $title, string $body, array $data = []): int
    {
        $tokens = array_values(array_unique(array_filter($tokens)));

        if ($tokens === []) {
            return 0;
        }

        $messaging = $this->resolveMessaging();

        if ($messaging === null) {
            return 0;
        }

        $stringData = [];
        foreach ($data as $key => $value) {
            $stringData[(string) $key] = (string) $value;
        }

        $message = CloudMessage::new()
            ->withNotification(FirebaseNotification::create($title, $body))
            ->withData($stringData)
            ->withAndroidConfig(AndroidConfig::fromArray([
                'priority' => 'high',
                'notification' => [
                    'sound' => 'default',
                ],
            ]))
            ->withApnsConfig(ApnsConfig::fromArray([
                'payload' => [
                    'aps' => [
                        'sound' => 'default',
                    ],
                ],
            ]));

        $sentCount = 0;
        $staleTokens = [];

        foreach (array_chunk($tokens, 500) as $chunk) {
            try {
                $report = $messaging->sendMulticast($message, $chunk);
                $sentCount += $report->successes()->count();
                $staleTokens = array_merge(
                    $staleTokens,
                    $report->unknownTokens(),
                    $report->invalidTokens(),
                );
            } catch (Throwable $exception) {
                Log::warning('FCM multicast push failed.', [
                    'message' => $exception->getMessage(),
                ]);
            }
        }

        if ($staleTokens !== []) {
            DeviceToken::query()
                ->whereIn('token', array_values(array_unique($staleTokens)))
                ->delete();
        }

        return $sentCount;
    }

    private function resolveMessaging(): ?Messaging
    {
        if (! app()->runningUnitTests() && $this->hasPlaceholderCredentials()) {
            Log::info('Skipping FCM push because Firebase credentials still contain placeholder keys.');

            return null;
        }

        try {
            $messaging = $this->container->make(Messaging::class);

            if ($this->hasPlaceholderCredentials() && ! ($messaging instanceof MockInterface)) {
                return null;
            }

            return $messaging;
        } catch (Throwable $exception) {
            Log::warning('Failed to initialize Firebase Messaging.', [
                'message' => $exception->getMessage(),
            ]);

            return null;
        }
    }

    private function hasPlaceholderCredentials(): bool
    {
        $credentials = config('firebase.projects.app.credentials');
        if (! is_string($credentials) || trim($credentials) === '') {
            return true;
        }

        $resolvedPath = str_starts_with($credentials, '{')
            ? null
            : (str_starts_with($credentials, '/') || str_contains($credentials, ':\\')
                ? $credentials
                : base_path($credentials));

        if ($resolvedPath === null) {
            return str_contains($credentials, 'REPLACE_WITH_YOUR_ORIGINAL_PRIVATE_KEY');
        }

        if (! is_file($resolvedPath)) {
            return true;
        }

        $contents = @file_get_contents($resolvedPath);

        return $contents === false || str_contains($contents, 'REPLACE_WITH_YOUR_ORIGINAL_PRIVATE_KEY');
    }
}
