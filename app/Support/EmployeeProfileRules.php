<?php

namespace App\Support;

use App\Models\Organisation;
use Illuminate\Validation\Rule;

class EmployeeProfileRules
{
    /** @return array<string, list<mixed>> */
    public static function rules(): array
    {
        return [
            'gender' => ['nullable', 'string', Rule::in(['M', 'F'])],
            'dob_personal' => ['nullable', 'date', 'before_or_equal:today'],
            'marital_status' => ['nullable', 'string', Rule::in(['single', 'married', 'divorced', 'widowed'])],
            'nationality' => ['nullable', 'string', 'max:255'],
            'religion' => ['nullable', 'string', 'max:255'],
            'blood_group' => ['nullable', 'string', 'max:255'],
            'personal_email' => ['nullable', 'email', 'max:255'],
            'personal_mobile' => ['nullable', 'string', 'min:7', 'max:20', 'regex:/^\\+?[0-9]+$/'],
            'address_uae' => ['nullable', 'string', 'max:255'],
            'emergency_contact_name' => ['nullable', 'string', 'max:255'],
            'emergency_relation' => ['nullable', 'string', 'max:255'],
            'emergency_mobile' => ['nullable', 'string', 'min:7', 'max:20', 'regex:/^\\+?[0-9]+$/'],
            'home_country' => ['nullable', 'integer', Rule::exists('salescrm.countries', 'id')],
            'address_home' => ['nullable', 'string', 'max:255'],
            'home_mobile' => ['nullable', 'string', 'min:7', 'max:20', 'regex:/^\\+?[0-9]+$/'],
            'home_emergency_name' => ['nullable', 'string', 'max:255'],
            'home_emergency_relation' => ['nullable', 'string', 'max:255'],
            'home_emergency_mobile' => ['nullable', 'string', 'min:7', 'max:20', 'regex:/^\\+?[0-9]+$/'],
            'visa_type' => ['nullable', 'string', Rule::in(['visa', 'workpermit'])],
            'visa_from' => ['nullable', 'string', 'max:255', Rule::exists(Organisation::class, 'org_name')],
            'dob_passport' => ['nullable', 'date', 'before_or_equal:today'],
            'total_experience' => ['nullable', 'numeric', 'min:0', 'max:80'],
            'highest_education' => ['nullable', 'string', Rule::in([
                'Less than High School',
                'High School/Diploma',
                'Secondary School',
                'Technical/Vocational Certificate',
                'Bachelors Degree',
                'Masters Degree',
                'Doctorate',
            ])],
        ];
    }
}
