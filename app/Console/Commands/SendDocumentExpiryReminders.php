<?php

namespace App\Console\Commands;

use App\Models\DocumentReminder;
use App\Models\EmployeeDocument;
use App\Services\EmployeeDocumentReminderService;
use App\Services\Notifications\NotificationService;
use App\Support\NotificationModule;
use App\Support\NotificationType;
use Carbon\Carbon;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('documents:send-expiry-reminders')]
#[Description('Send milestone expiry reminders for employee documents (30d, 7d, expired)')]
class SendDocumentExpiryReminders extends Command
{
    public function handle(
        EmployeeDocumentReminderService $reminderService,
        NotificationService $notifications,
    ): int {
        $today = Carbon::today();
        $sentCount = 0;

        $documents = $reminderService->remindersQuery()
            ->where('employee_id', '>', 0)
            ->with([
                'documentType:id,document_name',
                'employee:id,user_id,emp_num',
                'employee.user:id,name',
            ])
            ->get();

        foreach ($documents as $document) {
            /** @var EmployeeDocument $document */
            $daysRemaining = $reminderService->daysRemaining($document->expiry_date, $today);
            if ($daysRemaining === null || $daysRemaining > 30) {
                continue;
            }

            $milestone = match (true) {
                $daysRemaining < 0 => 0,
                $daysRemaining <= 7 => 7,
                default => 30,
            };

            $alreadySent = DocumentReminder::query()
                ->where('employee_document_id', $document->id)
                ->where('days_before', $milestone)
                ->whereNotNull('notification_sent')
                ->exists();

            if ($alreadySent) {
                continue;
            }

            $docName = $document->documentType?->document_name ?? $document->document_title ?? 'Document';
            $expiryLabel = $document->expiry_date?->format('d M Y') ?? '';
            $employeeName = $document->employee?->user?->name ?? $document->employee?->emp_num ?? 'Employee';

            if ($milestone === 0) {
                $employeeTitle = 'Document Expired';
                $employeeBody = "Your {$docName} expired on {$expiryLabel}. Please upload a renewed copy.";
                $hrTitle = 'Employee Document Expired';
                $hrBody = "{$employeeName}'s {$docName} expired on {$expiryLabel}.";
            } else {
                $employeeTitle = 'Document Expiring Soon';
                $employeeBody = "Your {$docName} expires in {$daysRemaining} day(s) ({$expiryLabel}).";
                $hrTitle = 'Critical Document Expiry';
                $hrBody = "{$employeeName}'s {$docName} expires in {$daysRemaining} day(s) ({$expiryLabel}).";
            }

            $notifications->notifyEmployee(
                employee: (int) $document->employee_id,
                event: $milestone === 0 ? NotificationType::DocumentExpired : NotificationType::DocumentExpiring,
                module: NotificationModule::Document,
                title: $employeeTitle,
                body: $employeeBody,
                entityId: (int) $document->id,
                route: "/employee-documents/{$document->id}",
                meta: ['days_remaining' => $daysRemaining, 'milestone' => $milestone],
            );

            if ($milestone <= 7) {
                $notifications->notifyRoles(
                    roles: ['hr', 'admin'],
                    event: $milestone === 0 ? NotificationType::DocumentHrExpired : NotificationType::DocumentHrCriticalExpiring,
                    module: NotificationModule::Document,
                    title: $hrTitle,
                    body: $hrBody,
                    entityId: (int) $document->id,
                    route: "/employee-documents/{$document->id}",
                    push: false,
                    meta: ['days_remaining' => $daysRemaining, 'milestone' => $milestone],
                    employeeId: (int) $document->employee_id,
                );
            }

            DocumentReminder::query()->updateOrCreate(
                [
                    'employee_document_id' => $document->id,
                    'days_before' => $milestone,
                ],
                [
                    'reminder_date' => $today,
                    'notification_sent' => now(),
                ],
            );

            $sentCount++;
        }

        $this->info("Sent {$sentCount} document expiry reminder(s).");

        return self::SUCCESS;
    }
}
