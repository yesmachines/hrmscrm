<?php

namespace App\Http\Controllers;

use App\Models\Idea;
use App\Services\Notifications\NotificationService;
use App\Support\NotificationModule;
use App\Support\NotificationType;
use Illuminate\Http\Request;
use Inertia\Inertia;

class IdeaController extends Controller
{
    public function index(Request $request)
    {
        $search = trim($request->string('search')->toString());
        $status = $request->string('status')->toString();

        $ideas = Idea::with([
            'employee:id,user_id,employee_code,image_url',
            'employee.user:id,name',
        ])
            ->when($search !== '', function ($query) use ($search): void {
                $query->where(function ($sub) use ($search): void {
                    $sub->where('title', 'like', "%{$search}%")
                        ->orWhere('description', 'like', "%{$search}%")
                        ->orWhereHas('employee', function ($emp) use ($search): void {
                            $emp->where('employee_code', 'like', "%{$search}%")
                                ->orWhereHas('user', fn ($u) => $u->where('name', 'like', "%{$search}%"));
                        });
                });
            })
            ->when($status !== '', fn ($query) => $query->where('status', $status))
            ->orderBy('created_at', 'desc')
            ->paginate(15)
            ->withQueryString();

        return Inertia::render('ideas/index', [
            'ideas' => $ideas,
            'filters' => [
                'search' => $search,
                'status' => $status,
            ],
        ]);
    }

    public function show(Idea $idea)
    {
        $idea->load([
            'employee:id,user_id,employee_code,designation,department_id,image_url',
            'employee.user:id,name',
            'employee.department:id,name',
            'tracks' => function ($query) {
                $query->orderBy('action_on', 'desc');
            },
            'tracks.doneBy:id,name',
        ]);

        return Inertia::render('ideas/show', [
            'idea' => $idea,
        ]);
    }

    public function updateStatus(Request $request, Idea $idea)
    {
        $validated = $request->validate([
            'status' => 'required|in:submitted,accepted,approved,rejected,implemented',
            'remarks' => 'nullable|string',
            'review_comment' => 'nullable|string',
        ]);

        $idea->update([
            'status' => $validated['status'],
            'review_comment' => $validated['review_comment'] ?? $idea->review_comment,
        ]);

        $idea->tracks()->create([
            'action_type' => $validated['status'],
            'remarks' => $validated['remarks'],
            'done_by' => $request->user()?->id,
            'action_on' => now(),
        ]);

        if ($validated['status'] !== 'submitted') {
            app(NotificationService::class)->notifyEmployee(
                employee: (int) $idea->employee_id,
                event: NotificationType::IdeaStatusUpdated,
                module: NotificationModule::Idea,
                title: 'Idea '.ucfirst($validated['status']),
                body: "Your idea \"{$idea->title}\" was {$validated['status']}.",
                entityId: (int) $idea->id,
                route: "/ideas/{$idea->id}",
            );
        }

        return back()->with('success', 'Idea status updated successfully.');
    }
}
