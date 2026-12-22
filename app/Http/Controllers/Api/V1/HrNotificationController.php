<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\SalesCrm\User;
use App\Services\Notifications\NotificationService;
use App\Support\NotificationRecipientType;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use OpenApi\Attributes as OA;

class HrNotificationController extends Controller
{
    use ApiResponse;

    public function __construct(
        private readonly NotificationService $notifications,
    ) {}

    #[OA\Get(
        path: '/api/v1/hr/notifications',
        summary: 'List role-scoped HR/Admin/Finance notifications',
        description: 'Returns only management-audience notifications matching the authenticated user roles (never employee-audience notifications).',
        security: [['sanctum' => []]],
        tags: ['HR Notifications'],
        parameters: [
            new OA\Parameter(name: 'module', in: 'query', required: false, schema: new OA\Schema(type: 'string')),
            new OA\Parameter(name: 'unread_only', in: 'query', required: false, schema: new OA\Schema(type: 'boolean')),
            new OA\Parameter(name: 'per_page', in: 'query', required: false, schema: new OA\Schema(type: 'integer', default: 15)),
            new OA\Parameter(name: 'page', in: 'query', required: false, schema: new OA\Schema(type: 'integer', default: 1)),
        ],
        responses: [
            new OA\Response(response: 200, description: 'HR notifications retrieved successfully'),
            new OA\Response(response: 401, description: 'Unauthenticated'),
            new OA\Response(response: 403, description: 'Forbidden'),
        ]
    )]
    public function index(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $validated = $request->validate([
            'module' => ['nullable', 'string', 'max:64'],
            'employee_id' => ['nullable', 'integer', 'min:1'],
            'unread_only' => ['nullable', 'boolean'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $paginator = $this->notifications->listForUser(
            user: $user,
            recipientType: NotificationService::RECIPIENT_HR,
            module: $validated['module'] ?? null,
            unreadOnly: (bool) ($validated['unread_only'] ?? false),
            perPage: (int) ($validated['per_page'] ?? 15),
            employeeId: isset($validated['employee_id']) ? (int) $validated['employee_id'] : null,
        );

        return $this->successPaginatedResponse(
            $paginator,
            'notifications',
            'HR notifications retrieved successfully.',
            200,
            [
                'unread_count' => $this->notifications->unreadCountForUser($user, NotificationService::RECIPIENT_HR),
            ],
        );
    }

    #[OA\Get(
        path: '/api/v1/hr/notifications/unread-count',
        summary: 'Get unread HR/Admin/Finance notification count',
        security: [['sanctum' => []]],
        tags: ['HR Notifications'],
        responses: [
            new OA\Response(response: 200, description: 'Unread count retrieved successfully'),
            new OA\Response(response: 401, description: 'Unauthenticated'),
            new OA\Response(response: 403, description: 'Forbidden'),
        ]
    )]
    public function unreadCount(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return $this->successResponse([
            'unread_count' => $this->notifications->unreadCountForUser($user, NotificationService::RECIPIENT_HR),
        ], 'Unread HR notification count retrieved successfully.');
    }

    #[OA\Get(
        path: '/api/v1/hr/notifications/meta',
        summary: 'List HR notification recipient types, modules, and event types',
        security: [['sanctum' => []]],
        tags: ['HR Notifications'],
        responses: [
            new OA\Response(response: 200, description: 'HR notification metadata retrieved successfully'),
            new OA\Response(response: 401, description: 'Unauthenticated'),
            new OA\Response(response: 403, description: 'Forbidden'),
        ]
    )]
    public function meta(): JsonResponse
    {
        return $this->successResponse(
            $this->notifications->catalog(NotificationRecipientType::Hr),
            'HR notification metadata retrieved successfully.',
        );
    }

    #[OA\Post(
        path: '/api/v1/hr/notifications/{id}/read',
        summary: 'Mark an HR/Admin/Finance notification as read',
        security: [['sanctum' => []]],
        tags: ['HR Notifications'],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'string', format: 'uuid')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Notification marked as read'),
            new OA\Response(response: 401, description: 'Unauthenticated'),
            new OA\Response(response: 403, description: 'Forbidden'),
            new OA\Response(response: 404, description: 'Notification not found'),
        ]
    )]
    public function markAsRead(Request $request, string $id): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $notification = $this->notifications->markAsRead($user, $id, NotificationService::RECIPIENT_HR);

        if ($notification === null) {
            return $this->errorResponse('Notification not found.', 404);
        }

        return $this->successResponse([
            'notification' => $this->notifications->formatNotification($notification),
            'unread_count' => $this->notifications->unreadCountForUser($user, NotificationService::RECIPIENT_HR),
        ], 'Notification marked as read.');
    }

    #[OA\Post(
        path: '/api/v1/hr/notifications/read-all',
        summary: 'Mark all HR/Admin/Finance notifications as read',
        security: [['sanctum' => []]],
        tags: ['HR Notifications'],
        responses: [
            new OA\Response(response: 200, description: 'All notifications marked as read'),
            new OA\Response(response: 401, description: 'Unauthenticated'),
            new OA\Response(response: 403, description: 'Forbidden'),
        ]
    )]
    public function markAllAsRead(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $updated = $this->notifications->markAllAsRead($user, NotificationService::RECIPIENT_HR);

        return $this->successResponse([
            'marked_count' => $updated,
            'unread_count' => 0,
        ], 'All HR notifications marked as read.');
    }
}
