<?php

namespace App\Services;

use App\Models\BenefitDocument;
use App\Models\BenefitRequest;
use App\Models\BenefitType;
use App\Models\EmployeeProfile;
use App\Models\SalesCrm\Employee;
use App\Support\BenefitRequestStatus;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

class BenefitEligibilityService
{
    /**
     * @return Collection<int, BenefitType>
     */
    public function eligibleTypesFor(Employee $employee): Collection
    {
        $profile = EmployeeProfile::query()
            ->where('employee_id', $employee->id)
            ->first();

        return BenefitType::query()
            ->where('organisation_id', $employee->organisation_id)
            ->where('status', 1)
            ->orderBy('name')
            ->get()
            ->filter(fn (BenefitType $benefitType): bool => $this->eligibilityErrors(
                $employee,
                $benefitType,
                $profile,
            ) === [])
            ->values();
    }

    /**
     * @throws ValidationException
     */
    public function assertCanApply(
        Employee $employee,
        BenefitType $benefitType,
        ?string $relationship,
    ): void {
        $profile = EmployeeProfile::query()
            ->where('employee_id', $employee->id)
            ->first();
        $errors = $this->eligibilityErrors($employee, $benefitType, $profile, $relationship, true);

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        $duplicateQuery = BenefitRequest::query()
            ->where('employee_id', $employee->id)
            ->where('benefit_type_id', $benefitType->id)
            ->whereDate('request_date', today()->toDateString());

        if ($benefitType->applies_to === 'dependent') {
            $duplicateQuery->where('relationship', $relationship);
        } else {
            $duplicateQuery->whereNull('relationship');
        }

        if ($duplicateQuery->exists()) {
            throw ValidationException::withMessages([
                'benefit_type_id' => ['A claim for this benefit type and relationship was already submitted today.'],
            ]);
        }
    }

    /**
     * @return array<string, list<string>>
     */
    private function eligibilityErrors(
        Employee $employee,
        BenefitType $benefitType,
        ?EmployeeProfile $profile = null,
        ?string $relationship = null,
        bool $requireRelationship = false,
    ): array {
        $errors = [];

        if (
            $employee->status !== 1
            || $employee->organisation_id === null
            || $employee->organisation_id !== $benefitType->organisation_id
            || $benefitType->status !== 1
        ) {
            $errors['benefit_type_id'][] = 'The selected benefit is not active or available to this employee.';

            return $errors;
        }

        if ($benefitType->minimum_service_year > 0) {
            $eligibleFrom = $employee->joining_date?->copy()
                ->addYears($benefitType->minimum_service_year)
                ->startOfDay();

            if ($eligibleFrom === null || $eligibleFrom->isAfter(today())) {
                $errors['benefit_type_id'][] = 'The employee has not completed the minimum service period.';
            }
        }

        $maritalStatus = strtolower(trim((string) $profile?->marital_status));
        $maritalStatusMatches = $benefitType->marital_status === 'any'
            || ($benefitType->marital_status === 'married' && $maritalStatus === 'married')
            || ($benefitType->marital_status === 'unmarried' && $maritalStatus === 'single');

        if (! $maritalStatusMatches) {
            $errors['benefit_type_id'][] = 'The employee does not meet the marital-status eligibility for this benefit.';
        }

        if ($benefitType->applies_to === 'dependent') {
            $allowedRelationships = array_map(
                fn (string $allowedRelationship): string => strtolower(trim($allowedRelationship)),
                $benefitType->allowed_relationships ?? [],
            );

            if ($requireRelationship && blank($relationship)) {
                $errors['relationship'][] = 'Select a relationship for this benefit.';
            } elseif (
                $relationship !== null
                && ! in_array(strtolower(trim($relationship)), $allowedRelationships, true)
            ) {
                $errors['relationship'][] = 'The selected relationship is not allowed for this benefit.';
            } elseif (! $requireRelationship && $allowedRelationships === []) {
                $errors['benefit_type_id'][] = 'No eligible relationships are configured for this benefit.';
            }
        }

        $yearStart = today()->startOfYear()->toDateString();
        $yearEnd = today()->endOfYear()->toDateString();
        $claimCount = BenefitRequest::query()
            ->where('employee_id', $employee->id)
            ->where('benefit_type_id', $benefitType->id)
            ->whereBetween('request_date', [$yearStart, $yearEnd])
            ->whereIn('status', BenefitRequest::ACTIVE_CLAIM_STATUSES)
            ->count();

        if ($claimCount >= $benefitType->claim_count) {
            $errors['benefit_type_id'][] = 'The annual claim limit for this benefit has been reached.';
        }

        $previousRequestIsIncomplete = BenefitRequest::query()
            ->with([
                'benefitType:id,allowed_documents',
                'documents:id,benefit_request_id,document_name,status',
            ])
            ->where('employee_id', $employee->id)
            ->where('benefit_type_id', $benefitType->id)
            ->whereDate('request_date', '<', today()->toDateString())
            ->whereIn('status', BenefitRequest::ACTIVE_CLAIM_STATUSES)
            ->get()
            ->contains(fn (BenefitRequest $previousRequest): bool => $this->hasUnsatisfiedPreviousRequestRequirements(
                $previousRequest,
            ));

        if ($previousRequestIsIncomplete) {
            $errors['benefit_type_id'][] = 'Complete the previous benefit request and satisfy its document requirements first.';
        }

        return $errors;
    }

    private function hasUnsatisfiedPreviousRequestRequirements(BenefitRequest $previousRequest): bool
    {
        if ($previousRequest->status !== BenefitRequestStatus::Paid->value) {
            return true;
        }

        if ($previousRequest->is_imported && $previousRequest->documents->isEmpty()) {
            return false;
        }

        $hasUnapprovedDocument = $previousRequest->documents->contains(
            fn (BenefitDocument $document): bool => $document->status !== 'approved'
                && ! (
                    strtolower(trim($document->document_name)) === 'approved claim form'
                    && $document->status === 'expired'
                ),
        );

        if ($hasUnapprovedDocument) {
            return true;
        }

        $requiredDocumentNames = $previousRequest->benefitType->allowed_documents ?? [];

        return collect($requiredDocumentNames)->contains(
            fn (string $requiredDocumentName): bool => ! $previousRequest->documents->contains(
                fn (BenefitDocument $document): bool => strtolower(trim($document->document_name))
                    === strtolower(trim($requiredDocumentName)),
            ),
        );
    }
}
