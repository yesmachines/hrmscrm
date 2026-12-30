<?php

namespace App\Http\Requests\Deductions;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class UpdateDeductionTypeRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'deduction_name' => ['required', 'string', 'max:255'],
            'short_code' => [
                'required',
                'string',
                'max:255',
                'unique:deduction_types,short_code,'.$this->route('deduction_type')->id,
            ],
            'details' => ['nullable', 'string'],
            'status' => ['required', 'integer', 'in:0,1'],
        ];
    }
}
