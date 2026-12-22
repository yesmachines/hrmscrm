<?php

namespace App\Http\Requests\Leave;

use App\Concerns\LeavePolicyValidationRules;
use App\Models\LeaveType;
use App\Models\Organisation;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateLeaveTypeRequest extends FormRequest
{
    use LeavePolicyValidationRules;

    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        foreach ([
            'is_paid',
            'requires_approval',
        ] as $field) {
            if ($this->has($field)) {
                $this->merge([$field => $this->boolean($field)]);
            }
        }

        foreach (['gender', 'religion'] as $field) {
            if ($this->input($field) === '') {
                $this->merge([$field => null]);
            }
        }

        foreach (['gender', 'religion'] as $field) {
            $value = $this->input($field);
            if (is_string($value)) {
                $this->merge([
                    $field => $field === 'gender'
                        ? LeaveType::normalizeGender($value)
                        : LeaveType::normalizeReligion($value),
                ]);
            }
        }

        if ($this->has('status') && $this->input('status') !== null && $this->input('status') !== '') {
            $this->merge(['status' => (int) $this->input('status')]);
        }

        $policies = $this->input('policies');
        if (is_array($policies)) {
            /** @var LeaveType|null $leaveType */
            $leaveType = $this->route('leave_type');
            $existingPolicies = $leaveType instanceof LeaveType
                ? $leaveType->policies()->get()->keyBy('organisation_id')
                : collect();

            $this->merge([
                'policies' => array_map(
                    function (mixed $policy) use ($existingPolicies): mixed {
                        if (! is_array($policy)) {
                            return $policy;
                        }

                        $organisationId = isset($policy['organisation_id']) ? (int) $policy['organisation_id'] : null;
                        $existingPolicy = $organisationId !== null ? $existingPolicies->get($organisationId) : null;

                        return $this->preparePolicyFieldsForValidation($policy, $existingPolicy);
                    },
                    $policies,
                ),
            ]);
        }
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        /** @var LeaveType $leaveType */
        $leaveType = $this->route('leave_type');

        return [
            'leave_name' => ['required', 'string', 'max:255'],
            'code' => [
                'required',
                'string',
                'uppercase',
                'max:255',
                Rule::unique('leave_types', 'code')->ignore($leaveType->id),
            ],
            'is_paid' => ['nullable', 'boolean'],
            'requires_approval' => ['nullable', 'boolean'],
            'gender' => ['nullable', 'string', Rule::in(array_keys(config('params.leave_type.gender_options', [])))],
            'religion' => ['nullable', 'string', 'max:100', Rule::in(config('params.leave_type.religion_options', []))],
            'status' => ['nullable', 'integer', Rule::in([0, 1])],
            'policies' => ['sometimes', 'array'],
            'policies.*.organisation_id' => ['required', 'integer', 'distinct', Rule::exists(Organisation::class, 'id')],
            ...$this->policyFieldRules('policies.*.'),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            ...$this->policyValidationMessages('policies.*.'),
            'policies.*.organisation_id.distinct' => 'Only one policy per organisation is allowed for a leave type.',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function payload(): array
    {
        $validated = $this->validated();

        return [
            'leave_name' => $validated['leave_name'],
            'code' => $validated['code'],
            'is_paid' => (bool) ($validated['is_paid'] ?? true),
            'requires_approval' => (bool) ($validated['requires_approval'] ?? true),
            'gender' => LeaveType::normalizeGender($validated['gender'] ?? null),
            'religion' => LeaveType::normalizeReligion($validated['religion'] ?? null),
            'status' => (int) ($validated['status'] ?? 1),
        ];
    }

    /**
     * @return list<array<string, mixed>>|null
     */
    public function policiesPayload(): ?array
    {
        if (! $this->exists('policies') && ! $this->boolean('policies_present')) {
            return null;
        }

        $validated = $this->validated();

        return array_values(array_map(
            fn (array $policy): array => [
                'organisation_id' => (int) $policy['organisation_id'],
                ...$this->policyAttributesFromValidated($policy),
            ],
            $validated['policies'] ?? [],
        ));
    }
}
