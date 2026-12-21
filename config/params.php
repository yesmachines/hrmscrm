<?php

return [
    'field_requires' => [
        'ref_number',  // document_number
        'expiry_date',
        'attachments',
        'uid',
        'issue_date',
        'total_experience',
    ],
    'leave_type' => [
        'names' => [
            'ANNUAL' => 'Annual Leave',
            'SICK' => 'Sick Leave',
            'COMPASSIONATE' => 'Compassionate Leave',
            'FESTIVAL' => 'Festival Leave',
            'MATERNITY' => 'Maternity Leave',
            'COMPENSATORY' => 'Compensatory Leave',
            'PARENTAL' => 'Parental Leave',
            'UNPAID' => 'Unpaid Leave',
            'PILGRIMAGE' => 'Pilgrimage Leave',
            'WFH' => 'Work From Home',
        ],
        // Organisation-specific limits remain in leave_policies; these are shared special rules.
        'parental_birth_window_months' => 6,
        'festival_name_match' => 'Festival',
        'special_rules' => [
            'ANNUAL' => [
                'validator' => 'annual',
                'fields' => [
                    'local_contact_no',
                    'traveling_outside_country',
                    'destination',
                    'travel_contact_no',
                    'ticket_status',
                ],
            ],
            'SICK' => [
                // Includes holidays within the range and on the immediately adjacent calendar days.
                'requires_holiday_document' => true,
            ],
            'MATERNITY' => [
                'validator' => 'maternity',
                'fields' => ['due_date'],
                'marital_status' => 'married',
            ],
            'PARENTAL' => [
                'validator' => 'parental',
                'fields' => ['child_birth_date'],
                'marital_status' => 'married',
            ],
            'COMPASSIONATE' => [
                'validator' => 'compassionate',
                'fields' => ['family_relationship'],
            ],
            'FESTIVAL' => [
                'validator' => 'festival',
                'fields' => ['festival_id'],
                'annual_request_limit' => 1,
            ],
            'UNPAID' => [
                'validator' => 'unpaid',
                'allow_balance' => false,
                // Internal safeguard only; never expose this value in response metadata or errors.
                'internal_annual_limit' => 90,
                'remarks_required' => true,
                'handover_after_days' => 3,
            ],
            'WFH' => [
                'validator' => 'work_from_home',
                'allow_balance' => true,
                'remarks_required' => true,
            ],
        ],
        'detail_fields' => [
            'local_contact_no' => [
                'label' => 'Local Contact Number',
                'type' => 'tel',
                'required' => true,
                'rules' => ['nullable', 'string', 'min:7', 'max:20', 'regex:/^\+?[0-9]+$/'],
                'required_message' => 'A local contact number is required for Annual Leave.',
            ],
            'traveling_outside_country' => [
                'label' => 'Travelling Outside Country',
                'type' => 'radio',
                'required' => true,
                'rules' => ['nullable', 'boolean'],
                'options_config' => 'params.leave_type.traveling_outside_country_options',
                'required_message' => 'Please select whether you are travelling outside the country.',
            ],
            'destination' => [
                'label' => 'Destination of Vacation',
                'storage_label' => 'Destination of Vacation',
                'type' => 'text',
                'required' => false,
                'required_if' => ['key' => 'traveling_outside_country', 'value' => '1'],
                'visible_if' => ['key' => 'traveling_outside_country', 'value' => '1'],
                'rules' => ['nullable', 'string', 'max:255'],
                'help' => 'Required when travelling outside the country.',
            ],
            'travel_contact_no' => [
                'label' => 'Contact Number at Destination',
                'storage_label' => 'Destination Contact Number',
                'type' => 'tel',
                'required' => false,
                'required_if' => ['key' => 'traveling_outside_country', 'value' => '1'],
                'visible_if' => ['key' => 'traveling_outside_country', 'value' => '1'],
                'rules' => ['nullable', 'string', 'regex:/^\+?[0-9]+$/', 'max:25'],
                'help' => 'Required when travelling outside the country.',
            ],
            'ticket_status' => [
                'label' => 'Ticket',
                'type' => 'radio',
                'required' => true,
                'rules' => ['nullable', 'in:ticket,no_ticket'],
                'options_config' => 'params.leave_type.ticket_status_options',
                'required_message' => 'Please select Ticket or No Ticket.',
            ],
            'due_date' => [
                'label' => 'Expected Due Date',
                'type' => 'date',
                'required' => true,
                'rules' => ['nullable', 'date'],
                'required_message' => 'An expected due date is required for Maternity Leave.',
            ],
            'child_birth_date' => [
                'label' => "Child's Date of Birth",
                'storage_label' => 'Child Birth Date',
                'type' => 'date',
                'required' => true,
                'rules' => ['nullable', 'date'],
                'required_message' => "The child's date of birth is required for Parental Leave.",
                'help' => "The leave start date must be within :months months of the child's birth.",
            ],
            'family_relationship' => [
                'label' => 'Family Relationship',
                'type' => 'select',
                'required' => true,
                'rules' => ['nullable', 'string'],
                'required_message' => 'Please select a valid family relationship for Compassionate Leave.',
                'options_config' => 'params.leave_type.compassionate_relationships',
                'help' => 'Limits apply per request using the leave days calculated from your dates.',
            ],
            'festival_id' => [
                'label' => 'Festival',
                'storage_label' => 'Festival ID',
                'type' => 'festival',
                'required' => true,
                'rules' => ['nullable', 'integer', 'exists:festivals,id'],
                'required_message' => 'Festival selection is required for Festival Leave.',
            ],
        ],
        'compassionate_relationships' => [
            'spouse' => ['label' => 'Spouse', 'group' => 'A', 'max_days' => 5],
            'child' => ['label' => 'Child', 'group' => 'A', 'max_days' => 5],
            'mother' => ['label' => 'Mother', 'group' => 'A', 'max_days' => 5],
            'father' => ['label' => 'Father', 'group' => 'A', 'max_days' => 5],
            'sibling' => ['label' => 'Sibling', 'group' => 'A', 'max_days' => 5],
            'grandparent' => ['label' => 'Grandparent', 'group' => 'B', 'max_days' => 3],
            'grandchild' => ['label' => 'Grandchild', 'group' => 'B', 'max_days' => 3],
            'in_laws' => ['label' => 'In-laws', 'group' => 'B', 'max_days' => 3],
        ],
        'traveling_outside_country_options' => [
            'yes' => ['value' => '1', 'label' => 'Yes'],
            'no' => ['value' => '0', 'label' => 'No'],
        ],
        'ticket_status_options' => [
            'ticket' => ['label' => 'Ticket'],
            'no_ticket' => ['label' => 'No Ticket'],
        ],
        'gender_options' => [
            'male' => 'Male',
            'female' => 'Female',
        ],
        'religion_options' => [
            'Other',
            'Hindu',
            'Christian',
            'Muslim',
            'Sikh',
            'Buddhist',
            'Jain',
            'Jewish',
        ],
    ],
    'leave_request' => [
        'request_types' => ['fullday', 'firsthalf', 'secondhalf'],
        'active_statuses' => ['applied', 'approved'],
        'statuses' => ['applied', 'approved', 'rejected', 'cancelled'],
        'certificate_mimes' => ['pdf', 'jpg', 'jpeg', 'png', 'doc', 'docx'],
        'certificate_max_kb' => 10240,
        'signature_mimes' => ['jpg', 'jpeg', 'png', 'webp'],
        'signature_max_kb' => 5120,
    ],
    'leave_policy' => [
        'exclusion_rules' => [
            'department_overlap' => [
                'label' => 'Department Overlap',
                'description' => 'Prevents overlapping applied or approved requests of the same leave type in the same organisation and department.',
                'implemented' => true,
            ],
            'holiday' => [
                'label' => 'Holiday',
                'description' => 'Blocks requests that include or are immediately adjacent to an employee-applicable active holiday. Holiday dates are excluded from duration for all policies.',
                'implemented' => true,
            ],
            'weekend' => [
                'label' => 'Weekend',
                'description' => 'Blocks requests that include a weekend or are immediately adjacent to one. Weekend dates are excluded from duration for all policies.',
                'implemented' => true,
            ],
        ],
    ],
    'salary' => [
        'currencies' => ['AED', 'SAR', 'INR', 'USD', 'EUR'],
        'default_currency' => 'AED',
    ],
    'wallet' => [
        // Hardcoded inclusive cutoff month (YYYY-MM) for Net Average Earning calculations.
        // Change this value (or set WALLET_CUTOFF_MONTH in .env) when future months are fully uploaded.
        'cutoff_month' => env('WALLET_CUTOFF_MONTH', '2026-10'),
    ],
    'letter_request' => [
        'status' => [
            'draft' => 'Draft',
            'submitted' => 'Pending Approval',
            'under_review' => 'Pending Approval',
            'approved' => 'Approved',
            'rejected' => 'Rejected',
            'cancelled' => 'Cancelled',
            'archived' => 'Archived',
            'expired' => 'Expired',
        ],
    ],
];
