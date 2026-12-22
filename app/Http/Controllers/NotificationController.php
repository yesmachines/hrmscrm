<?php

namespace App\Http\Controllers;

use App\Models\SalesCrm\User;
use App\Services\Notifications\NotificationService;
use App\Support\NotificationModule;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class NotificationController extends Controller
{
    public function __construct(
        private readonly NotificationService $notifications,
    ) {}

    public function index(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();

        $validated = $request->validate([
            'module' => ['nullable', 'string', 'max:64'],
            'status' => ['nullable', 'string', 'in:all,unread'],
            'per_page' => ['nullable', 'integer', 'in:10,25,50'],
        ]);

        $module = $validated['module'] ?? '';
        $status = $validated['status'] ?? 'all';
        $perPage = (int) ($validated['per_page'] ?? 15);

        $notifications = $this->notifications->listForUser(
            user: $user,
            recipientType: NotificationService::RECIPIENT_HR,
            module: $module !== '' ? $module : null,
            unreadOnly: $status === 'unread',
            perPage: $perPage,
        )->withQueryString();

        return Inertia::render('notifications/index', [
            'notifications' => $notifications,
            'unreadCount' => $this->notifications->unreadCountForUser($user, NotificationService::RECIPIENT_HR),
            'filters' => [
                'module' => $module,
                'status' => $status,
            ],
            'modules' => NotificationModule::hrOptions(),
        ]);
    }

    public function markAsRead(Request $request, string $id): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $this->notifications->markAsRead($user, $id, NotificationService::RECIPIENT_HR);

        return back();
    }

    public function markAllAsRead(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $this->notifications->markAllAsRead($user, NotificationService::RECIPIENT_HR);

        return back()->with('success', 'All notifications marked as read.');
    }
}
