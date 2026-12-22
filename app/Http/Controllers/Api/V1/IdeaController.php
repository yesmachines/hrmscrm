<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Idea;
use App\Models\SalesCrm\Employee;
use App\Services\Notifications\NotificationService;
use App\Support\NotificationModule;
use App\Support\NotificationType;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use OpenApi\Attributes as OA;

class IdeaController extends Controller
{
    /**
     * Get a listing of the user's ideas.
     */
    #[OA\Get(
        path: '/api/v1/ideas',
        summary: 'Get ideas list',
        security: [['sanctum' => []]],
        tags: ['Ideas'],
        responses: [
            new OA\Response(response: 200, description: 'Ideas retrieved successfully'),
            new OA\Response(response: 401, description: 'Unauthenticated'),
        ]
    )]
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        if (! $user) {
            return $this->errorResponse('Unauthenticated.', 401);
        }

        $employee = Employee::where('user_id', $user->id)->first();
        if (! $employee) {
            return $this->errorResponse('Employee record not found.', 404);
        }

        $ideas = Idea::with('tracks')
            ->where('employee_id', $employee->id)
            ->orderBy('created_at', 'desc')
            ->paginate(15);

        return $this->successPaginatedResponse($ideas, 'ideas');
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request): JsonResponse
    {
        $user = $request->user();
        if (! $user) {
            return $this->errorResponse('Unauthenticated.', 401);
        }

        $employee = Employee::where('user_id', $user->id)->first();
        if (! $employee) {
            return $this->errorResponse('Employee record not found.', 404);
        }

        $validated = $request->validate([
            'title' => 'required|string|max:255',
            'description' => 'required|string',
            'idea_files' => 'nullable|array',
            'idea_files.*' => 'file|mimes:jpeg,png,jpg,gif,svg,pdf,doc,docx|max:10240',
        ]);

        $filePaths = [];
        if ($request->hasFile('idea_files')) {
            foreach ($request->file('idea_files') as $file) {
                $filePaths[] = $file->store('ideas', 'public');
            }
        }

        $idea = Idea::create([
            'employee_id' => $employee->id,
            'title' => $validated['title'],
            'description' => $validated['description'],
            'idea_files' => $filePaths,
            'status' => 'submitted',
        ]);

        $idea->tracks()->create([
            'action_type' => 'submitted',
            'remarks' => 'Idea submitted',
            'done_by' => $request->user()?->id,
            'action_on' => now(),
        ]);

        $employeeName = $user->name ?? $employee->emp_num ?? 'An employee';
        app(NotificationService::class)->notifyRoles(
            roles: ['hr', 'admin'],
            event: NotificationType::IdeaSubmitted,
            module: NotificationModule::Idea,
            title: 'New Idea Submitted',
            body: "{$employeeName} submitted an idea: \"{$idea->title}\".",
            entityId: (int) $idea->id,
            route: "/ideas/{$idea->id}",
            excludeUserId: (int) $user->id,
            push: false,
            actorName: $employeeName,
            employeeId: (int) $employee->id,
        );

        return $this->successResponse([
            'idea' => $idea->load('tracks'),
        ], 'Idea submitted successfully.', 201);
    }
}
