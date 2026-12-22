<?php

namespace App\Services;

use App\Models\LeavePolicy;
use App\Models\LeavePolicyTier;
use App\Models\LeaveType;
use App\Models\Organisation;
use Illuminate\Support\Facades\DB;

class LeavePolicyService
{
    public function __construct(private readonly LeaveTypeRules $leaveTypeRules) {}

    /**
     * Synchronize per-organisation policies for a leave type in a single transaction.
     *
     * @param  list<array<string, mixed>>  $policyPayloads
     */
    public function syncForLeaveType(LeaveType $leaveType, array $policyPayloads): void
    {
        DB::transaction(function () use ($leaveType, $policyPayloads): void {
            $existingPolicies = $leaveType->policies()
                ->get()
                ->keyBy('organisation_id');

            $retainedOrganisationIds = [];

            foreach ($policyPayloads as $payload) {
                $organisationId = (int) $payload['organisation_id'];
                $retainedOrganisationIds[] = $organisationId;

                $tiers = $payload['tiers'] ?? null;
                unset($payload['tiers']);

                $existing = $existingPolicies->get($organisationId);

                if ($existing instanceof LeavePolicy) {
                    $existing->update([
                        ...$payload,
                        'leave_type_id' => $leaveType->id,
                        'organisation_id' => $organisationId,
                    ]);
                    $policy = $existing;
                } else {
                    $policy = LeavePolicy::query()->create([
                        ...$payload,
                        'leave_type_id' => $leaveType->id,
                        'organisation_id' => $organisationId,
                    ]);
                }

                if ($tiers !== null) {
                    $policy->tiers()->delete();
                    if ($tiers !== []) {
                        $policy->tiers()->createMany($tiers);
                    }
                }
            }

            foreach ($existingPolicies as $organisationId => $policyToRemove) {
                if (! in_array((int) $organisationId, $retainedOrganisationIds, true)) {
                    $policyToRemove->delete();
                }
            }
        });
    }

    /**
     * @return list<array{id: int, name: string, status: int}>
     */
    public function organisations(): array
    {
        return Organisation::query()
            ->orderByDesc('status')
            ->orderBy('org_name')
            ->get(['id', 'org_name', 'status'])
            ->map(fn (Organisation $organisation): array => [
                'id' => $organisation->id,
                'name' => $organisation->status === 1
                    ? $organisation->org_name
                    : $organisation->org_name.' (Inactive)',
                'status' => (int) $organisation->status,
            ])
            ->all();
    }

    /**
     * @return array<string, mixed>
     */
    public function payload(LeavePolicy $policy, ?LeaveType $leaveType = null): array
    {
        $resolvedLeaveType = $leaveType ?? $policy->leaveType;

        return [
            'id' => $policy->id,
            'leave_type_id' => $policy->leave_type_id,
            'organisation_id' => $policy->organisation_id,
            'annual_limit' => $this->leaveTypeRules->visibleAnnualLimit($resolvedLeaveType, $policy),
            'allow_once' => (int) $policy->allow_once,
            'allow_balance' => (int) $policy->allow_balance,
            'requires_document_after_days' => $policy->requires_document_after_days,
            'requires_weekend_document' => (int) $policy->requires_weekend_document,
            'requires_handover' => (int) $policy->requires_handover,
            'carry_forward_weeks' => $policy->carry_forward_weeks,
            'encashment' => (int) $policy->encashment,
            'remarks' => $policy->remarks,
            'requires_attachment' => (int) $policy->requires_attachment,
            'probation_applicable' => (int) $policy->probation_applicable,
            'minimum_service_months' => $policy->minimum_service_months,
            'exclude_rules' => $policy->exclude_rules,
            'tiers' => $policy->tiers
                ->sortBy('from_day')
                ->values()
                ->map(fn (LeavePolicyTier $tier): array => [
                    'id' => $tier->id,
                    'from_day' => $tier->from_day,
                    'to_day' => $tier->to_day,
                    'pay_percentage' => $tier->pay_percentage,
                ])
                ->all(),
            'leave_type' => $policy->leaveType ? [
                'id' => $policy->leaveType->id,
                'name' => $policy->leaveType->leave_name,
                'code' => $policy->leaveType->code,
            ] : null,
            'organisation' => $policy->organisation ? [
                'id' => $policy->organisation->id,
                'name' => $policy->organisation->org_name,
            ] : null,
        ];
    }
}
