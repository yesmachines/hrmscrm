<?php

namespace App\Services;

use App\Models\LeaveRequest;
use App\Models\SalesCrm\Employee;
use App\Services\Notifications\NotificationService;
use App\Support\NotificationModule;
use App\Support\NotificationType;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class LeaveDecisionService
{
    public function __construct(
        private readonly LeaveValidationService $validationService,
        private readonly LeaveRequestBalanceService $balanceService,
        private readonly WorkFromHomeService $workFromHomeService,
        private readonly LeavePdfGenerationService $pdfService,
    ) {}

    /**
     * @param  Builder<LeaveRequest>  $requests
     * @param  'approved'|'rejected'  $status
     */
    public function decide(
        Builder $requests,
        int $id,
        string $status,
        int $actorId,
        ?string $remarks,
    ): ?LeaveRequest {
        $leave = DB::transaction(function () use ($requests, $id, $status, $actorId, $remarks): ?LeaveRequest {
            $leave = $this->balanceService->lockRequest($requests, $id);
            if ($leave === null) {
                return null;
            }

            $type = $leave->leaveType;
            $isWfh = $this->workFromHomeService->isWorkFromHomeType($type);
            if ($leave->status !== 'applied') {
                $subject = $isWfh ? 'WFH' : 'leave';

                throw ValidationException::withMessages([
                    'status' => ["Only applied {$subject} requests can be {$status}."],
                ]);
            }

            $validation = $status === 'approved'
                ? $this->validationService->validateApplication(
                    Employee::query()->findOrFail($leave->employee_id),
                    $this->validationService->dataForUpdate($leave, []),
                    $leave->files()->exists(),
                    (int) $leave->id,
                    true,
                    false,
                )
                : null;

            if ($isWfh) {
                $oldScheduleId = $this->workFromHomeService->scheduleIdForRequest($leave);
                $schedule = $validation['wfh_schedule'] ?? null;
                if ($schedule !== null) {
                    $this->workFromHomeService->linkRequestToSchedule($leave, $schedule);
                }

                $this->workFromHomeService->applyRequestBalanceTransition(
                    $leave,
                    'applied',
                    $leave->total_days,
                    $oldScheduleId,
                    $status,
                    $leave->total_days,
                    $schedule?->id,
                );
            } else {
                $this->balanceService->releasePending($leave);
                if ($validation !== null) {
                    $this->balanceService->deductApproved($leave, $type, $validation['policy']);
                }
            }

            $leave->update(['status' => $status]);
            $leave->histories()->create([
                'action_type' => $status,
                'remarks' => $remarks,
                'done_by' => $actorId,
                'action_on' => now(),
            ]);
            if ($isWfh || $type->requires_approval) {
                $leave->approvals()->create([
                    'approval_level' => 'Final',
                    'approver_id' => $actorId,
                    'remarks' => $remarks,
                    'approved_date' => now(),
                ]);
            }

            return $leave;
        });

        if ($leave !== null && $status === 'approved') {
            $this->pdfService->generateIfAvailable($leave, $actorId);
        }

        if ($leave !== null) {
            $this->dispatchDecisionNotifications($leave, $status, $remarks);
        }

        return $leave;
    }

    /**
     * @param  'approved'|'rejected'  $status
     */
    private function dispatchDecisionNotifications(LeaveRequest $leave, string $status, ?string $remarks): void
    {
        $leave->loadMissing(['leaveType', 'employee.user:id,name']);
        $notifications = app(NotificationService::class);
        $isWfh = $this->workFromHomeService->isWorkFromHomeType($leave->leaveType);
        $module = $isWfh ? NotificationModule::Wfh : NotificationModule::Leave;
        $event = match ([$isWfh, $status]) {
            [true, 'approved'] => NotificationType::WfhApproved,
            [true, 'rejected'] => NotificationType::WfhRejected,
            [false, 'approved'] => NotificationType::LeaveApproved,
            default => NotificationType::LeaveRejected,
        };
        $leaveName = $leave->leaveType?->leave_name ?? ($isWfh ? 'Work From Home' : 'Leave');
        $start = $leave->start_date?->format('d M Y') ?? '';
        $end = $leave->end_date?->format('d M Y') ?? '';
        $statusLabel = ucfirst($status);

        $body = "Your {$leaveName} request ({$start} – {$end}) was {$status}.";
        if ($status === 'rejected' && $remarks !== null && trim($remarks) !== '') {
            $body .= ' Reason: '.trim($remarks);
        }

        $notifications->notifyEmployee(
            employee: (int) $leave->employee_id,
            event: $event,
            module: $module,
            title: "{$leaveName} {$statusLabel}",
            body: $body,
            entityId: (int) $leave->id,
            route: "/leave-requests/{$leave->id}",
        );

        if ($status === 'approved') {
            $handoverId = $leave->details()
                ->where('field_key', 'handover_person_id')
                ->value('field_value');

            if (is_numeric($handoverId) && (int) $handoverId > 0) {
                $employeeName = $leave->employee?->user?->name ?? 'a colleague';
                $notifications->notifyEmployee(
                    employee: (int) $handoverId,
                    event: NotificationType::LeaveHandoverAssigned,
                    module: NotificationModule::Leave,
                    title: 'Handover Cover Assigned',
                    body: "You are assigned as handover cover for {$employeeName} ({$start} – {$end}).",
                    entityId: (int) $leave->id,
                    route: "/leave-requests/{$leave->id}",
                    actorName: $employeeName,
                );
            }
        }
    }
}
