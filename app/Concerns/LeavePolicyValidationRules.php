<?php

namespace App\Concerns;

use App\Models\LeavePolicy;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\Rule;

trait LeavePolicyValidationRules
{
    /**
     * Normalize policy fields before validation (empty strings, JSON exclude_rules/tiers, legacy exclusion preservation).
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function preparePolicyFieldsForValidation(array $data, ?LeavePolicy $existingPolicy = null): array
    {
        foreach ([
            'annual_limit',
            'carry_forward_weeks',
            'requires_document_after_days',
            'remarks',
            'minimum_service_months',
        ] as $field) {
            if (($data[$field] ?? null) === '') {
                $data[$field] = null;
            }
        }

        $excludeRules = $data['exclude_rules'] ?? null;
        if (is_string($excludeRules)) {
            $trimmed = trim($excludeRules);

            if ($trimmed === '') {
                $excludeRules = null;
            } else {
                $decodedRules = json_decode($trimmed, true);

                if (json_last_error() === JSON_ERROR_NONE && is_array($decodedRules)) {
                    $excludeRules = $decodedRules;
                }
            }
        }

        $excludeRulesPresent = filter_var($data['exclude_rules_present'] ?? false, FILTER_VALIDATE_BOOLEAN);
        $hasExcludeRulesKey = array_key_exists('exclude_rules', $data);

        if ($excludeRulesPresent && ! $hasExcludeRulesKey) {
            $excludeRules = [];
        }

        if (is_array($excludeRules) || $excludeRules === null) {
            if ($existingPolicy !== null && ($hasExcludeRulesKey || $excludeRulesPresent)) {
                $knownRules = array_fill_keys(array_keys(config('params.leave_policy.exclusion_rules', [])), true);
                $existingLegacyRules = array_diff_key($existingPolicy->exclude_rules ?? [], $knownRules);
                $excludeRules = array_replace($existingLegacyRules, $excludeRules ?? []);
            }

            if ($hasExcludeRulesKey || $excludeRulesPresent) {
                $data['exclude_rules'] = $excludeRules ?: null;
            }
        }

        $tiers = $data['tiers'] ?? null;
        if (is_string($tiers)) {
            $decodedTiers = json_decode($tiers, true);

            if (json_last_error() === JSON_ERROR_NONE && is_array($decodedTiers)) {
                $data['tiers'] = $decodedTiers;
            }
        }

        return $data;
    }

    /**
     * Validation rules for policy fields, optionally prefixed for nested arrays (e.g. `policies.*.`).
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    protected function policyFieldRules(string $prefix = ''): array
    {
        return [
            "{$prefix}annual_limit" => ['nullable', 'integer', 'min:0'],
            "{$prefix}allow_once" => ['nullable', 'boolean'],
            "{$prefix}allow_balance" => ['nullable', 'boolean'],
            "{$prefix}requires_document_after_days" => ['nullable', 'integer', 'min:0'],
            "{$prefix}requires_weekend_document" => ['nullable', 'boolean'],
            "{$prefix}requires_handover" => ['nullable', 'boolean'],
            "{$prefix}carry_forward_weeks" => ['nullable', 'integer', 'min:1'],
            "{$prefix}encashment" => ['nullable', 'boolean'],
            "{$prefix}remarks" => ['nullable', 'string'],
            "{$prefix}requires_attachment" => ['nullable', 'boolean'],
            "{$prefix}probation_applicable" => ['nullable', 'boolean'],
            "{$prefix}minimum_service_months" => ['nullable', 'integer', 'min:0'],
            "{$prefix}exclude_rules" => ['nullable', 'array'],
            "{$prefix}exclude_rules.*" => Rule::forEach(function (mixed $value, string $attribute): array {
                $ruleKey = str_contains($attribute, 'exclude_rules.')
                    ? substr($attribute, strrpos($attribute, 'exclude_rules.') + strlen('exclude_rules.'))
                    : '';

                return array_key_exists($ruleKey, config('params.leave_policy.exclusion_rules', []))
                    ? ['boolean']
                    : ['nullable'];
            }),
            "{$prefix}tiers" => ['sometimes', 'array'],
            "{$prefix}tiers.*" => ['required', 'array:from_day,to_day,pay_percentage'],
            "{$prefix}tiers.*.from_day" => ['required', 'integer', 'min:1'],
            "{$prefix}tiers.*.to_day" => ['required', 'integer', 'min:1', "gte:{$prefix}tiers.*.from_day"],
            "{$prefix}tiers.*.pay_percentage" => ['required', 'numeric', 'between:0,100'],
        ];
    }

    /**
     * Custom error messages for policy validation rules.
     *
     * @return array<string, string>
     */
    protected function policyValidationMessages(string $prefix = ''): array
    {
        return [
            "{$prefix}exclude_rules.array" => 'Exclusion rules must be a valid JSON object or array.',
            "{$prefix}carry_forward_weeks.min" => 'Carry-forward weeks must be at least 1.',
        ];
    }

    /**
     * Extract normalized policy attributes (and optional tiers) from validated input.
     *
     * @param  array<string, mixed>  $validated
     * @return array<string, mixed>
     */
    protected function policyAttributesFromValidated(array $validated): array
    {
        foreach (array_keys(config('params.leave_policy.exclusion_rules', [])) as $rule) {
            if (array_key_exists($rule, $validated['exclude_rules'] ?? [])) {
                $validated['exclude_rules'][$rule] = (bool) $validated['exclude_rules'][$rule];
            }
        }

        $payload = [
            'annual_limit' => $validated['annual_limit'] ?? null,
            'allow_once' => (bool) ($validated['allow_once'] ?? false),
            'allow_balance' => (bool) ($validated['allow_balance'] ?? true),
            'requires_document_after_days' => $validated['requires_document_after_days'] ?? null,
            'requires_weekend_document' => (bool) ($validated['requires_weekend_document'] ?? false),
            'requires_handover' => (bool) ($validated['requires_handover'] ?? false),
            'carry_forward_weeks' => $validated['carry_forward_weeks'] ?? null,
            'encashment' => (bool) ($validated['encashment'] ?? false),
            'remarks' => $validated['remarks'] ?? null,
            'requires_attachment' => (bool) ($validated['requires_attachment'] ?? false),
            'probation_applicable' => (bool) ($validated['probation_applicable'] ?? false),
            'minimum_service_months' => $validated['minimum_service_months'] ?? null,
            'exclude_rules' => $validated['exclude_rules'] ?? null,
        ];

        if (array_key_exists('tiers', $validated)) {
            $payload['tiers'] = array_values($validated['tiers']);
        }

        return $payload;
    }
}
