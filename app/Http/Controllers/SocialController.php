<?php

namespace App\Http\Controllers;

use App\Models\SocialPost;
use App\Services\Notifications\NotificationService;
use App\Support\NotificationModule;
use App\Support\NotificationType;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class SocialController extends Controller
{
    /**
     * Display the moderation page for HR/Admins.
     */
    public function moderation(Request $request): Response
    {
        $posts = SocialPost::with([
            'author.user:id,name',
            'media',
        ])
            ->withCount('reactions')
            ->orderByDesc('created_at')
            ->paginate(15);

        return Inertia::render('socials/moderation', [
            'posts' => $posts,
        ]);
    }

    /**
     * Update post status (e.g., mark as removed/hidden by Admin).
     */
    public function updateStatus(Request $request, SocialPost $post): RedirectResponse
    {
        $validated = $request->validate([
            'status' => ['required', 'in:published,hidden,removed,pending'],
        ]);

        $post->update([
            'status' => $validated['status'],
        ]);

        if (in_array($validated['status'], ['hidden', 'removed'], true) && $post->posted_by) {
            app(NotificationService::class)->notifyEmployee(
                employee: (int) $post->posted_by,
                event: NotificationType::SocialModerated,
                module: NotificationModule::Social,
                title: 'Social Post Moderated',
                body: "Your social post was marked as {$validated['status']} by moderation.",
                entityId: (int) $post->id,
                route: '/socials/moderation',
            );
        }

        return back()->with('success', "Post status updated to {$validated['status']}.");
    }
}
