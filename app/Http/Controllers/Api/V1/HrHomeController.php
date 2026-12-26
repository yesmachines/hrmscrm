<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\SalesCrm\User;
use App\Services\DashboardService;
use App\Services\Notifications\NotificationService;
use App\Support\SalesCrmRoles;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use OpenApi\Attributes as OA;

class HrHomeController extends Controller
{
    public function __construct(
        private readonly DashboardService $dashboard,
        private readonly NotificationService $notifications,
    ) {}

    /**
     * Get consolidated HR/Admin/Finance home dashboard overview with unread notification count.
     */
    #[OA\Get(
        path: '/api/v1/hr/home',
        summary: 'Get HR/Admin/Finance home dashboard overview',
        security: [['sanctum' => []]],
        tags: ['Dashboard'],
        responses: [
            new OA\Response(response: 200, description: 'HR home dashboard data retrieved successfully'),
            new OA\Response(response: 401, description: 'Unauthenticated'),
            new OA\Response(response: 403, description: 'Forbidden'),
        ]
    )]
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        if (! $user instanceof User) {
            return $this->errorResponse('Unauthenticated.', 401);
        }

        $includeWorkFromHome = SalesCrmRoles::userHasAnyRole((int) $user->id, ['admin', 'hr']);
        $overview = $this->dashboard->overview($includeWorkFromHome);

        return $this->successResponse([
            ...$overview,
            'unread_notifications_count' => $this->notifications->unreadCountForUser($user, NotificationService::RECIPIENT_HR),
        ], 'HR home dashboard fetched successfully.');
    }
}
