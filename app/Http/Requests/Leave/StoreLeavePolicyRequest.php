<?php

namespace App\Http\Requests\Leave;

use App\Concerns\LeavePolicyValidationRules;
use App\Models\LeavePolicy;
use App\Models\LeaveType;
use App\Models\Organisation;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreLeavePolicyRequest extends FormRequest
{
    use LeavePolicyValidationRules;

    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->replace($this->preparePolicyFieldsForValidation($this->all()));
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'leave_type_id' => [
                'required',
                'integer',
                Rule::exists(LeaveType::class, 'id'),
                Rule::unique(LeavePolicy::class, 'leave_type_id')
                    ->where(fn ($query) => $query->where('organisation_id', $this->input('organisation_id')))
                    ->withoutTrashed(),
            ],
            'organisation_id' => ['required', 'integer', Rule::exists(Organisation::class, 'id')],
            ...$this->policyFieldRules(),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return $this->policyValidationMessages();
    }

    /**
     * @return array<string, mixed>
     */
    public function payload(): array
    {
        $validated = $this->validated();

        return [
            'leave_type_id' => $validated['leave_type_id'],
            'organisation_id' => $validated['organisation_id'],
            ...$this->policyAttributesFromValidated($validated),
        ];
    }
}
