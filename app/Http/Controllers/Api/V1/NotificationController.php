<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\DeviceToken;
use App\Models\SalesCrm\User;
use App\Services\Notifications\NotificationService;
use App\Support\NotificationRecipientType;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use OpenApi\Attributes as OA;

class NotificationController extends Controller
{
    use ApiResponse;

    public function __construct(
        private readonly NotificationService $notifications,
    ) {}

    #[OA\Get(
        path: '/api/v1/notifications',
        summary: 'List employee notifications',
        description: 'Returns only employee-audience notifications for the authenticated user.',
        security: [['sanctum' => []]],
        tags: ['Notifications'],
        parameters: [
            new OA\Parameter(name: 'module', in: 'query', required: false, schema: new OA\Schema(type: 'string')),
            new OA\Parameter(name: 'unread_only', in: 'query', required: false, schema: new OA\Schema(type: 'boolean')),
            new OA\Parameter(name: 'per_page', in: 'query', required: false, schema: new OA\Schema(type: 'integer', default: 15)),
            new OA\Parameter(name: 'page', in: 'query', required: false, schema: new OA\Schema(type: 'integer', default: 1)),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Notifications retrieved successfully'),
            new OA\Response(response: 401, description: 'Unauthenticated'),
        ]
    )]
    public function index(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $validated = $request->validate([
            'module' => ['nullable', 'string', 'max:64'],
            'unread_only' => ['nullable', 'boolean'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $paginator = $this->notifications->listForUser(
            user: $user,
            recipientType: NotificationService::RECIPIENT_EMPLOYEE,
            module: $validated['module'] ?? null,
            unreadOnly: (bool) ($validated['unread_only'] ?? false),
            perPage: (int) ($validated['per_page'] ?? 15),
        );

        return $this->successPaginatedResponse(
            $paginator,
            'notifications',
            'Notifications retrieved successfully.',
            200,
            [
                'unread_count' => $this->notifications->unreadCountForUser($user, NotificationService::RECIPIENT_EMPLOYEE),
            ],
        );
    }

    #[OA\Get(
        path: '/api/v1/notifications/unread-count',
        summary: 'Get unread employee notification count',
        security: [['sanctum' => []]],
        tags: ['Notifications'],
        responses: [
            new OA\Response(response: 200, description: 'Unread count retrieved successfully'),
            new OA\Response(response: 401, description: 'Unauthenticated'),
        ]
    )]
    public function unreadCount(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return $this->successResponse([
            'unread_count' => $this->notifications->unreadCountForUser($user, NotificationService::RECIPIENT_EMPLOYEE),
        ], 'Unread notification count retrieved successfully.');
    }

    #[OA\Get(
        path: '/api/v1/notifications/meta',
        summary: 'List notification recipient types, modules, and employee event types',
        security: [['sanctum' => []]],
        tags: ['Notifications'],
        responses: [
            new OA\Response(response: 200, description: 'Notification metadata retrieved successfully'),
            new OA\Response(response: 401, description: 'Unauthenticated'),
        ]
    )]
    public function meta(): JsonResponse
    {
        return $this->successResponse(
            $this->notifications->catalog(NotificationRecipientType::Employee),
            'Notification metadata retrieved successfully.',
        );
    }

    #[OA\Post(
        path: '/api/v1/notifications/{id}/read',
        summary: 'Mark an employee notification as read',
        security: [['sanctum' => []]],
        tags: ['Notifications'],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'string', format: 'uuid')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Notification marked as read'),
            new OA\Response(response: 401, description: 'Unauthenticated'),
            new OA\Response(response: 404, description: 'Notification not found'),
        ]
    )]
    public function markAsRead(Request $request, string $id): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $notification = $this->notifications->markAsRead($user, $id, NotificationService::RECIPIENT_EMPLOYEE);

        if ($notification === null) {
            return $this->errorResponse('Notification not found.', 404);
        }

        return $this->successResponse([
            'notification' => $this->notifications->formatNotification($notification),
            'unread_count' => $this->notifications->unreadCountForUser($user, NotificationService::RECIPIENT_EMPLOYEE),
        ], 'Notification marked as read.');
    }

    #[OA\Post(
        path: '/api/v1/notifications/read-all',
        summary: 'Mark all employee notifications as read',
        security: [['sanctum' => []]],
        tags: ['Notifications'],
        responses: [
            new OA\Response(response: 200, description: 'All notifications marked as read'),
            new OA\Response(response: 401, description: 'Unauthenticated'),
        ]
    )]
    public function markAllAsRead(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $updated = $this->notifications->markAllAsRead($user, NotificationService::RECIPIENT_EMPLOYEE);

        return $this->successResponse([
            'marked_count' => $updated,
            'unread_count' => 0,
        ], 'All notifications marked as read.');
    }

    #[OA\Post(
        path: '/api/v1/device-tokens',
        summary: 'Register or refresh an FCM device token',
        security: [['sanctum' => []]],
        tags: ['Notifications'],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['token'],
                properties: [
                    new OA\Property(property: 'token', type: 'string', example: 'fcm-device-token'),
                    new OA\Property(property: 'platform', type: 'string', enum: ['android', 'ios', 'web'], example: 'android'),
                    new OA\Property(property: 'device_name', type: 'string', example: 'Pixel 8'),
                ],
            ),
        ),
        responses: [
            new OA\Response(response: 200, description: 'Device token registered successfully'),
            new OA\Response(response: 401, description: 'Unauthenticated'),
            new OA\Response(response: 422, description: 'Validation error'),
        ]
    )]
    public function registerDeviceToken(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $validated = $request->validate([
            'token' => ['required', 'string', 'max:512'],
            'platform' => ['nullable', 'string', Rule::in(DeviceToken::PLATFORMS)],
            'device_name' => ['nullable', 'string', 'max:255'],
        ]);

        $deviceToken = $this->notifications->registerDeviceToken(
            user: $user,
            token: trim((string) $validated['token']),
            platform: isset($validated['platform']) ? (string) $validated['platform'] : null,
            deviceName: $validated['device_name'] ?? null,
        );

        return $this->successResponse([
            'id' => $deviceToken->id,
            'platform' => $deviceToken->platform,
            'device_name' => $deviceToken->device_name,
        ], 'Device token registered successfully.');
    }

    #[OA\Delete(
        path: '/api/v1/device-tokens',
        summary: 'Remove a registered FCM device token',
        security: [['sanctum' => []]],
        tags: ['Notifications'],
        requestBody: new OA\RequestBody(
            required: false,
            content: new OA\JsonContent(
                properties: [
                    new OA\Property(property: 'token', type: 'string'),
                ],
            ),
        ),
        responses: [
            new OA\Response(response: 200, description: 'Device token removed successfully'),
            new OA\Response(response: 401, description: 'Unauthenticated'),
        ]
    )]
    public function unregisterDeviceToken(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $validated = $request->validate([
            'token' => ['nullable', 'string', 'max:512'],
        ]);

        $deleted = $this->notifications->unregisterDeviceToken($user, $validated['token'] ?? null);

        return $this->successResponse([
            'deleted_count' => $deleted,
        ], 'Device token removed successfully.');
    }
}
