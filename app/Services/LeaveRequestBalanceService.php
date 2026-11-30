<?php

namespace App\Services;

use App\Models\LeaveBalance;
use App\Models\LeavePolicy;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Models\SalesCrm\Employee;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\ValidationException;

class LeaveRequestBalanceService
{
    public const API_SUBMITTED = 'Leave application submitted via API.';

    public const API_UPDATED = 'Leave request updated via API.';

    public function __construct(private readonly LeaveTypeRules $leaveTypeRules) {}

    /** @param Builder<LeaveRequest> $requests */
    public function lockRequest(Builder $requests, int|string $id): ?LeaveRequest
    {
        $leave = (clone $requests)->find($id);
        if ($leave === null) {
            return null;
        }

        // Regular transitions lock the balance before requests to match reservation lock order.
        if ($leave->leaveType->code !== WorkFromHomeService::LEAVE_TYPE_CODE) {
            $this->lockBalance($leave);
        }

        return $requests->lockForUpdate()->find($id);
    }

    public function validateBalance(Employee $employee, LeaveType $type, ?LeavePolicy $policy, Carbon $startDate, float $days, ?int $ignoreRequestId): void
    {
        if (! $this->leaveTypeRules->allowsBalance($type, $policy)) {
            return;
        }

        $balance = LeaveBalance::query()
            ->where('employee_id', $employee->id)
            ->where('leave_type_id', $type->id)
            ->where('year', $startDate->year)
            ->lockForUpdate()
            ->first();
        $creditedDays = 0.0;
        if ($ignoreRequestId !== null) {
            $existing = LeaveRequest::query()
                ->where('employee_id', $employee->id)
                ->where('leave_type_id', $type->id)
                ->whereYear('start_date', $startDate->year)
                ->where('status', 'approved')
                ->find($ignoreRequestId);
            $creditedDays = $existing?->total_days ?? 0.0;
        }

        $this->assertAvailable($balance, $type, $days, $ignoreRequestId, $creditedDays);
    }

    public function reservePending(LeaveRequest $leave, LeaveType $type, ?LeavePolicy $policy): void
    {
        if (! $this->leaveTypeRules->allowsBalance($type, $policy)) {
            return;
        }

        $balance = $this->lockBalance($leave);
        $pending = $this->assertAvailable($balance, $type, $leave->total_days, (int) $leave->id);
        $balance->pending = $pending + $leave->total_days;
        $balance->save();
    }

    public function releasePending(LeaveRequest $leave): void
    {
        if ($leave->status !== 'applied' || ! $this->tracksBalance($leave)) {
            return;
        }

        $balance = $this->lockBalance($leave);
        if ($balance !== null) {
            $balance->pending = $this->pendingDays($balance, (int) $leave->id);
            $balance->save();
        }
    }

    public function deductApproved(LeaveRequest $leave, LeaveType $type, ?LeavePolicy $policy): void
    {
        if (! $this->leaveTypeRules->allowsBalance($type, $policy)) {
            return;
        }

        $balance = $this->lockBalance($leave);
        $balancePending = $this->assertAvailable($balance, $type, $leave->total_days, (int) $leave->id);
        $balance->pending = $balancePending;
        $balance->used += $leave->total_days;
        $balance->balance -= $leave->total_days;
        $balance->save();
    }

    public function refundApproved(LeaveRequest $leave): void
    {
        if ($leave->status !== 'approved' || ! $this->tracksBalance($leave)) {
            return;
        }

        $balance = $this->lockBalance($leave);
        if ($balance !== null) {
            $balance->used = max(0.0, $balance->used - $leave->total_days);
            $balance->balance += $leave->total_days;
            $balance->save();
        }
    }

    private function tracksBalance(LeaveRequest $leave): bool
    {
        return $this->leaveTypeRules->allowsBalance(
            $leave->leaveType,
            $leave->leaveType->policyForOrganisation($leave->employee?->organisation_id),
        );
    }

    /** @phpstan-assert LeaveBalance $balance */
    private function assertAvailable(?LeaveBalance $balance, LeaveType $type, float $days, ?int $ignoreRequestId, float $creditedDays = 0.0): float
    {
        if ($balance === null) {
            throw ValidationException::withMessages([
                'leave_type_id' => ["No {$type->leave_name} balance is allocated for this year. Please contact HR."],
            ]);
        }
        if ($balance->leave_validity?->isPast()) {
            throw ValidationException::withMessages([
                'leave_type_id' => ["Your {$type->leave_name} balance validity has expired. Please contact HR."],
            ]);
        }

        $pending = $this->pendingDays($balance, $ignoreRequestId);
        $available = max(0.0, $balance->balance + $creditedDays - $pending);
        if ($available < $days) {
            throw ValidationException::withMessages([
                'total_days' => ["Insufficient leave balance for {$type->leave_name}. Available: {$available} days, requested: {$days} days."],
            ]);
        }

        return $pending;
    }

    private function pendingDays(LeaveBalance $balance, ?int $ignoreRequestId = null): float
    {
        // Rebuild from applied requests so legacy requests and later balance allocations cannot release another request's days.
        return (float) LeaveRequest::query()
            ->where('employee_id', $balance->employee_id)
            ->where('leave_type_id', $balance->leave_type_id)
            ->whereYear('start_date', $balance->year)
            ->where('status', 'applied')
            ->when($ignoreRequestId !== null, fn ($query) => $query->whereKeyNot($ignoreRequestId))
            ->lockForUpdate()
            ->get(['total_days'])
            ->sum('total_days');
    }

    private function lockBalance(LeaveRequest $leave): ?LeaveBalance
    {
        return LeaveBalance::query()
            ->where('employee_id', $leave->employee_id)
            ->where('leave_type_id', $leave->leave_type_id)
            ->where('year', $leave->start_date->year)
            ->lockForUpdate()
            ->first();
    }
}
