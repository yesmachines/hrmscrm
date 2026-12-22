<?php

use App\Models\Festival;
use App\Models\LeavePolicy;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Models\Organisation;
use Illuminate\Support\Facades\Schema;

test('leave schema includes workbook policy and balance fields', function () {
    expect(Schema::hasColumns('leave_policies', [
        'annual_limit',
        'allow_once',
        'allow_balance',
        'requires_attachment',
        'requires_handover',
        'carry_forward_weeks',
        'exclude_rules',
    ]))->toBeTrue()
        ->and(Schema::hasColumn('leave_policies', 'full_pay_days'))->toBeFalse()
        ->and(Schema::hasColumn('leave_policies', 'half_pay_days'))->toBeFalse()
        ->and(Schema::hasColumn('leave_policies', 'no_pay_days'))->toBeFalse()
        ->and(Schema::hasColumn('leave_policies', 'carry_forward'))->toBeFalse()
        ->and(Schema::hasColumn('leave_types', 'annual_limit'))->toBeFalse()
        ->and(Schema::hasColumn('leave_types', 'allow_once'))->toBeFalse()
        ->and(Schema::hasColumn('leave_types', 'allow_balance'))->toBeFalse()
        ->and(Schema::hasColumn('leave_types', 'max_days'))->toBeFalse()
        ->and(Schema::hasColumn('leave_types', 'requires_attachment'))->toBeFalse()
        ->and(Schema::hasColumn('leave_types', 'requires_handover'))->toBeFalse()
        ->and(Schema::hasColumn('leave_requests', 'request_type'))->toBeTrue()
        ->and(Schema::getColumnType('leave_requests', 'start_date'))->toBe('date')
        ->and(Schema::getColumnType('leave_requests', 'end_date'))->toBe('date')
        ->and(Schema::getColumnType('leave_requests', 'total_days'))->toBe('decimal')
        ->and(Schema::getColumnType('leave_balances', 'allocated'))->toBe('decimal')
        ->and(Schema::hasColumn('leave_balances', 'leave_validity'))->toBeTrue()
        ->and(Schema::hasTable('employee_wfh_schedules'))->toBeTrue()
        ->and(Schema::hasColumns('leave_policy_tiers', [
            'leave_policy_id',
            'from_day',
            'to_day',
            'pay_percentage',
        ]))->toBeTrue()
        ->and(Schema::hasTable('leave_balance_transactions'))->toBeTrue();
});

test('authenticated users can manage leave types and leave policies', function () {
    $admin = createHrmsLoginUser('admin');

    $this->actingAs($admin)
        ->withoutVite()
        ->get(route('leave-types.index'))
        ->assertOk();

    $this->actingAs($admin)
        ->post(route('leave-types.store'), [
            'leave_name' => 'Annual Leave',
            'code' => 'AL',
            'is_paid' => 1,
            'requires_approval' => 1,
            'gender' => 'all',
            'religion' => 'Muslim',
            'status' => 1,
        ])
        ->assertRedirect();

    $leaveType = LeaveType::query()->where('code', 'AL')->first();
    expect($leaveType)->not->toBeNull()
        ->and($leaveType->is_paid)->toBeTrue()
        ->and($leaveType->requires_approval)->toBeTrue()
        ->and($leaveType->gender)->toBeNull()
        ->and($leaveType->religion)->toBe('Islam');

    $organisation = Organisation::query()->create([
        'org_name' => 'Acme Corp',
        'short_name' => 'ACME',
        'status' => 1,
    ]);

    $this->actingAs($admin)
        ->withoutVite()
        ->get(route('leave-policies.index'))
        ->assertOk();

    $this->actingAs($admin)
        ->post(route('leave-policies.store'), [
            'leave_type_id' => $leaveType->id,
            'organisation_id' => $organisation->id,
            'annual_limit' => 24,
            'allow_once' => 1,
            'allow_balance' => 0,
            'requires_document_after_days' => 3,
            'requires_weekend_document' => 0,
            'requires_handover' => 1,
            'carry_forward_weeks' => 8,
            'encashment' => 0,
            'remarks' => 'Standard annual leave policy',
            'requires_attachment' => 1,
            'probation_applicable' => 0,
            'minimum_service_months' => 3,
            'exclude_rules' => '{"weekends":true}',
        ])
        ->assertRedirect();

    $policy = LeavePolicy::query()
        ->where('leave_type_id', $leaveType->id)
        ->where('organisation_id', $organisation->id)
        ->first();
    expect($policy)->not->toBeNull()
        ->and($policy->annual_limit)->toBe(24)
        ->and($policy->allow_once)->toBeTrue()
        ->and($policy->allow_balance)->toBeFalse()
        ->and($policy->requires_attachment)->toBeTrue()
        ->and($policy->requires_handover)->toBeTrue()
        ->and($policy->carry_forward_weeks)->toBe(8)
        ->and($policy->exclude_rules)->toBe(['weekends' => true])
        ->and($policy->tiers()->count())->toBe(0);

    $this->actingAs($admin)
        ->withoutVite()
        ->get(route('leave-policies.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('leave-policies/index')
            ->where('leavePolicies.data.0.carry_forward_weeks', 8)
            ->where('leavePolicies.data.0.requires_attachment', 1)
            ->where('leavePolicies.data.0.requires_handover', 1)
        );

    $this->actingAs($admin)
        ->withoutVite()
        ->get(route('leave-policies.show', $policy))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('leave-policies/show')
            ->where('leavePolicy.annual_limit', 24)
            ->where('leavePolicy.allow_once', 1)
            ->where('leavePolicy.allow_balance', 0)
            ->where('leavePolicy.requires_document_after_days', 3)
            ->where('leavePolicy.carry_forward_weeks', 8)
            ->where('leavePolicy.requires_attachment', 1)
            ->where('leavePolicy.requires_handover', 1)
            ->where('leavePolicy.exclude_rules', ['weekends' => true])
        );

    $this->actingAs($admin)
        ->withoutVite()
        ->get(route('leave-policies.edit', $policy))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('leave-policies/edit')
            ->where('leavePolicy.annual_limit', 24)
            ->where('leavePolicy.allow_once', 1)
            ->where('leavePolicy.allow_balance', 0)
            ->where('leavePolicy.requires_attachment', 1)
            ->where('leavePolicy.requires_handover', 1)
            ->where('leavePolicy.carry_forward_weeks', 8)
            ->where('leavePolicy.exclude_rules', ['weekends' => true])
        );

    $this->actingAs($admin)
        ->put(route('leave-policies.update', $policy), [
            'leave_type_id' => $leaveType->id,
            'organisation_id' => $organisation->id,
            'annual_limit' => 30,
            'allow_once' => 0,
            'allow_balance' => 1,
            'requires_attachment' => 0,
            'requires_handover' => 0,
            'carry_forward_weeks' => 4,
            'exclude_rules' => '{"public_holidays":true}',
        ])
        ->assertRedirect(route('leave-policies.show', $policy));

    expect($policy->fresh()->annual_limit)->toBe(30)
        ->and($policy->fresh()->allow_once)->toBeFalse()
        ->and($policy->fresh()->allow_balance)->toBeTrue()
        ->and($policy->fresh()->requires_attachment)->toBeFalse()
        ->and($policy->fresh()->requires_handover)->toBeFalse()
        ->and($policy->fresh()->carry_forward_weeks)->toBe(4)
        ->and($policy->fresh()->exclude_rules)->toBe(['public_holidays' => true]);

    $this->actingAs($admin)
        ->delete(route('leave-policies.destroy', $policy))
        ->assertRedirect(route('leave-policies.index'));

    $this->actingAs($admin)
        ->delete(route('leave-types.destroy', $leaveType))
        ->assertRedirect(route('leave-types.index'));

    expect(LeaveType::query()->find($leaveType->id))->toBeNull();
});

test('leave types can create, update, and soft delete per-organisation policies together', function () {
    $admin = createHrmsLoginUser('admin');
    $orgOne = Organisation::query()->create([
        'org_name' => 'Org One',
        'short_name' => 'ORG1',
        'status' => 1,
    ]);
    $orgTwo = Organisation::query()->create([
        'org_name' => 'Org Two',
        'short_name' => 'ORG2',
        'status' => 1,
    ]);
    // Offset leave_policies primary keys so policy->id !== organisation_id
    $offsetType = LeaveType::query()->create([
        'leave_name' => 'Offset Leave',
        'code' => 'OFFSET',
        'status' => 1,
    ]);
    foreach (range(1, 4) as $offset) {
        LeavePolicy::query()->create([
            'leave_type_id' => $offsetType->id,
            'organisation_id' => $offset % 2 === 0 ? $orgTwo->id : $orgOne->id,
        ])->delete();
    }

    $this->actingAs($admin)
        ->withoutVite()
        ->get(route('leave-types.create'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('leave-types/create')
            ->where('exclusionRuleOptions', config('params.leave_policy.exclusion_rules'))
            ->where('organisations', fn ($orgs) => collect($orgs)->pluck('id')->contains($orgOne->id)));

    // Reject duplicate policies for the same organisation on a single leave type
    $this->actingAs($admin)
        ->from(route('leave-types.create'))
        ->post(route('leave-types.store'), [
            'leave_name' => 'Merged Leave',
            'code' => 'MERGED',
            'policies' => [
                ['organisation_id' => $orgOne->id, 'annual_limit' => 10],
                ['organisation_id' => $orgOne->id, 'annual_limit' => 20],
            ],
        ])
        ->assertRedirect(route('leave-types.create'))
        ->assertSessionHasErrors(['policies.0.organisation_id', 'policies.1.organisation_id']);

    $this->actingAs($admin)
        ->post(route('leave-types.store'), [
            'leave_name' => 'Merged Leave',
            'code' => 'MERGED',
            'is_paid' => 1,
            'requires_approval' => 1,
            'status' => 1,
            'policies_present' => true,
            'policies' => [
                [
                    'organisation_id' => $orgOne->id,
                    'annual_limit' => 20,
                    'allow_once' => 0,
                    'allow_balance' => 1,
                    'requires_attachment' => 1,
                    'exclude_rules_present' => true,
                    'exclude_rules' => ['holiday' => true],
                    'tiers' => [
                        ['from_day' => 1, 'to_day' => 10, 'pay_percentage' => 100],
                    ],
                ],
                [
                    'organisation_id' => $orgTwo->id,
                    'annual_limit' => 15,
                    'allow_once' => 1,
                    'allow_balance' => 0,
                ],
            ],
        ])
        ->assertRedirect(route('leave-types.index'));

    $leaveType = LeaveType::query()->where('code', 'MERGED')->firstOrFail();
    $policyOne = $leaveType->policyForOrganisation($orgOne->id);
    $policyTwo = $leaveType->policyForOrganisation($orgTwo->id);

    expect($policyOne)->not->toBeNull()
        ->and($policyOne->annual_limit)->toBe(20)
        ->and($policyOne->exclude_rules)->toBe(['holiday' => true])
        ->and($policyOne->tiers()->count())->toBe(1)
        ->and($policyTwo)->not->toBeNull()
        ->and($policyTwo->annual_limit)->toBe(15)
        ->and($policyTwo->allow_once)->toBeTrue();

    $this->actingAs($admin)
        ->withoutVite()
        ->get(route('leave-types.show', $leaveType))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('leave-types/show')
            ->has('leaveType.policies', 2));

    // Update while keeping both organisations: neither policy should be deleted when policy->id !== organisation_id
    $this->actingAs($admin)
        ->put(route('leave-types.update', $leaveType), [
            'leave_name' => 'Merged Leave',
            'code' => 'MERGED',
            'is_paid' => 1,
            'requires_approval' => 1,
            'status' => 1,
            'policies_present' => true,
            'policies' => [
                [
                    'organisation_id' => $orgOne->id,
                    'annual_limit' => 22,
                    'allow_once' => 0,
                    'allow_balance' => 1,
                ],
                [
                    'organisation_id' => $orgTwo->id,
                    'annual_limit' => 18,
                    'allow_once' => 1,
                    'allow_balance' => 0,
                ],
            ],
        ])
        ->assertRedirect(route('leave-types.show', $leaveType));

    expect($policyOne->fresh()->annual_limit)->toBe(22)
        ->and($policyOne->fresh()->trashed())->toBeFalse()
        ->and($policyTwo->fresh()->annual_limit)->toBe(18)
        ->and($policyTwo->fresh()->trashed())->toBeFalse();

    // Update: modify orgOne policy and remove orgTwo policy (soft-deletes orgTwo)
    $this->actingAs($admin)
        ->put(route('leave-types.update', $leaveType), [
            'leave_name' => 'Merged Leave Updated',
            'code' => 'MERGED',
            'is_paid' => 1,
            'requires_approval' => 1,
            'status' => 1,
            'policies_present' => true,
            'policies' => [
                [
                    'organisation_id' => $orgOne->id,
                    'annual_limit' => 25,
                    'allow_once' => 0,
                    'allow_balance' => 1,
                    'exclude_rules_present' => true,
                    'exclude_rules' => ['weekend' => true],
                    'tiers' => [],
                ],
            ],
        ])
        ->assertRedirect(route('leave-types.show', $leaveType));

    expect($policyOne->fresh()->annual_limit)->toBe(25)
        ->and($policyOne->fresh()->exclude_rules)->toBe(['weekend' => true])
        ->and($policyOne->fresh()->tiers()->count())->toBe(0)
        ->and(LeavePolicy::query()->find($policyTwo->id))->toBeNull()
        ->and(LeavePolicy::withTrashed()->find($policyTwo->id)?->trashed())->toBeTrue();

    // Deleting the leave type (with no requests or balances) soft-deletes remaining policies too
    $this->actingAs($admin)
        ->delete(route('leave-types.destroy', $leaveType))
        ->assertRedirect(route('leave-types.index'));

    expect(LeaveType::query()->find($leaveType->id))->toBeNull()
        ->and(LeaveType::withTrashed()->find($leaveType->id)?->trashed())->toBeTrue()
        ->and(LeavePolicy::query()->find($policyOne->id))->toBeNull()
        ->and(LeavePolicy::withTrashed()->find($policyOne->id)?->trashed())->toBeTrue();

    // Leave type with leave requests cannot be deleted and keeps its policies intact
    $guardedType = LeaveType::query()->create([
        'leave_name' => 'Guarded Leave',
        'code' => 'GUARDED',
        'status' => 1,
    ]);
    $guardedPolicy = LeavePolicy::query()->create([
        'leave_type_id' => $guardedType->id,
        'organisation_id' => $orgOne->id,
        'annual_limit' => 10,
    ]);
    LeaveRequest::query()->create([
        'employee_id' => 1,
        'leave_type_id' => $guardedType->id,
        'start_date' => '2026-12-20',
        'end_date' => '2026-12-20',
        'total_days' => 1,
        'status' => 'applied',
    ]);

    $this->actingAs($admin)
        ->delete(route('leave-types.destroy', $guardedType))
        ->assertRedirect();

    expect(LeaveType::query()->find($guardedType->id))->not->toBeNull()
        ->and(LeavePolicy::query()->find($guardedPolicy->id))->not->toBeNull();
});

test('leave policy validates new policy settings and exclusion JSON', function () {
    $admin = createHrmsLoginUser('admin');
    $organisation = Organisation::query()->create([
        'org_name' => 'Validation Org',
        'short_name' => 'VAL',
        'status' => 1,
    ]);
    $leaveType = LeaveType::query()->create([
        'leave_name' => 'Validation Leave',
        'code' => 'VALIDATION',
        'status' => 1,
    ]);

    $this->actingAs($admin)
        ->from(route('leave-policies.create'))
        ->post(route('leave-policies.store'), [
            'leave_type_id' => $leaveType->id,
            'organisation_id' => $organisation->id,
            'annual_limit' => -1,
            'allow_once' => 'invalid',
            'allow_balance' => 2,
            'requires_attachment' => 'invalid',
            'requires_handover' => 'invalid',
            'carry_forward_weeks' => 0,
            'exclude_rules' => '{invalid json',
            'tiers' => json_encode([
                ['from_day' => 5, 'to_day' => 4, 'pay_percentage' => 101],
            ]),
        ])
        ->assertRedirect(route('leave-policies.create'))
        ->assertSessionHasErrors([
            'annual_limit',
            'allow_once',
            'allow_balance',
            'requires_attachment',
            'requires_handover',
            'carry_forward_weeks',
            'exclude_rules',
            'tiers.0.to_day',
            'tiers.0.pay_percentage',
        ]);
});

test('leave policy tiers are optional and support create, update and removal', function () {
    $admin = createHrmsLoginUser('admin');
    $organisation = Organisation::query()->create([
        'org_name' => 'Tier Policy Org',
        'short_name' => 'TIER-POLICY',
        'status' => 1,
    ]);
    $leaveType = LeaveType::query()->create([
        'leave_name' => 'Tiered Leave',
        'code' => 'TIERED',
        'status' => 1,
    ]);
    $tiers = [
        ['from_day' => 1, 'to_day' => 30, 'pay_percentage' => 100],
        ['from_day' => 31, 'to_day' => 45, 'pay_percentage' => 50],
    ];

    $this->actingAs($admin)
        ->post(route('leave-policies.store'), [
            'leave_type_id' => $leaveType->id,
            'organisation_id' => $organisation->id,
            'tiers' => json_encode($tiers),
        ])
        ->assertRedirect(route('leave-policies.index'));

    $policy = LeavePolicy::query()
        ->where('leave_type_id', $leaveType->id)
        ->where('organisation_id', $organisation->id)
        ->firstOrFail();
    $storedTiers = $policy->tiers()->orderBy('from_day')->get();

    expect($storedTiers)->toHaveCount(2)
        ->and($storedTiers[0]->from_day)->toBe(1)
        ->and($storedTiers[0]->to_day)->toBe(30)
        ->and((float) $storedTiers[0]->pay_percentage)->toBe(100.0)
        ->and($storedTiers[1]->from_day)->toBe(31)
        ->and($storedTiers[1]->to_day)->toBe(45)
        ->and((float) $storedTiers[1]->pay_percentage)->toBe(50.0);

    $this->actingAs($admin)
        ->withoutVite()
        ->get(route('leave-policies.edit', $policy))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('leave-policies/edit')
            ->where('leavePolicy.tiers.0.from_day', 1)
            ->where('leavePolicy.tiers.1.from_day', 31)
        );

    $this->actingAs($admin)
        ->withoutVite()
        ->get(route('leave-policies.show', $policy))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('leave-policies/show')
            ->where('leavePolicy.tiers.0.to_day', 30)
            ->where('leavePolicy.tiers.1.pay_percentage', '50.00')
        );

    $updatedTiers = [
        ['from_day' => 1, 'to_day' => 90, 'pay_percentage' => 75.5],
    ];
    $this->actingAs($admin)
        ->put(route('leave-policies.update', $policy), [
            'leave_type_id' => $leaveType->id,
            'organisation_id' => $organisation->id,
            'tiers' => json_encode($updatedTiers),
        ])
        ->assertRedirect(route('leave-policies.show', $policy));

    $updatedTier = $policy->tiers()->firstOrFail();
    expect($policy->tiers()->count())->toBe(1)
        ->and($updatedTier->from_day)->toBe(1)
        ->and($updatedTier->to_day)->toBe(90)
        ->and((float) $updatedTier->pay_percentage)->toBe(75.5);

    $this->actingAs($admin)
        ->put(route('leave-policies.update', $policy), [
            'leave_type_id' => $leaveType->id,
            'organisation_id' => $organisation->id,
        ])
        ->assertRedirect(route('leave-policies.show', $policy));

    expect($policy->tiers()->count())->toBe(1);

    $this->actingAs($admin)
        ->put(route('leave-policies.update', $policy), [
            'leave_type_id' => $leaveType->id,
            'organisation_id' => $organisation->id,
            'tiers' => '[]',
        ])
        ->assertRedirect(route('leave-policies.show', $policy));

    expect($policy->tiers()->count())->toBe(0);
});

test('leave policy allows one policy per leave type and organisation', function () {
    $admin = createHrmsLoginUser('admin');
    $firstOrganisation = Organisation::query()->create([
        'org_name' => 'First Policy Org',
        'short_name' => 'FIRST-POLICY',
        'status' => 1,
    ]);
    $secondOrganisation = Organisation::query()->create([
        'org_name' => 'Second Policy Org',
        'short_name' => 'SECOND-POLICY',
        'status' => 1,
    ]);
    $leaveType = LeaveType::query()->create([
        'leave_name' => 'Organisation Leave',
        'code' => 'ORG-LEAVE',
        'status' => 1,
    ]);

    foreach ([$firstOrganisation, $secondOrganisation] as $organisation) {
        $this->actingAs($admin)
            ->post(route('leave-policies.store'), [
                'leave_type_id' => $leaveType->id,
                'organisation_id' => $organisation->id,
            ])
            ->assertRedirect(route('leave-policies.index'));
    }

    $this->actingAs($admin)
        ->from(route('leave-policies.create'))
        ->post(route('leave-policies.store'), [
            'leave_type_id' => $leaveType->id,
            'organisation_id' => $firstOrganisation->id,
        ])
        ->assertRedirect(route('leave-policies.create'))
        ->assertSessionHasErrors(['leave_type_id']);

    expect(LeavePolicy::query()->where('leave_type_id', $leaveType->id)->count())->toBe(2);
});

test('leave type create and edit use configured gender and religion options', function () {
    $admin = createHrmsLoginUser('admin');

    $this->actingAs($admin)
        ->withoutVite()
        ->get(route('leave-types.create'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('leave-types/create')
            ->where('genderOptions', [
                ['value' => 'male', 'label' => 'Male'],
                ['value' => 'female', 'label' => 'Female'],
            ])
            ->where('religionOptions', [
                ['value' => 'Other', 'label' => 'Other'],
                ['value' => 'Hindu', 'label' => 'Hindu'],
                ['value' => 'Christian', 'label' => 'Christian'],
                ['value' => 'Muslim', 'label' => 'Muslim'],
                ['value' => 'Sikh', 'label' => 'Sikh'],
                ['value' => 'Buddhist', 'label' => 'Buddhist'],
                ['value' => 'Jain', 'label' => 'Jain'],
                ['value' => 'Jewish', 'label' => 'Jewish'],
            ])
        );

    $leaveType = LeaveType::query()->create([
        'leave_name' => 'Legacy Leave',
        'code' => 'LEGACY',
        'gender' => 'Female',
        'religion' => 'Christianity',
        'status' => 1,
    ]);

    $this->actingAs($admin)
        ->withoutVite()
        ->get(route('leave-types.edit', $leaveType))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('leave-types/edit')
            ->where('leaveType.gender', 'female')
            ->where('leaveType.religion', 'Christian')
            ->has('genderOptions', 2)
            ->has('religionOptions', 8)
        );
});

test('leave type gender and religion are validated against configured options and normalized', function () {
    $admin = createHrmsLoginUser('admin');

    $this->actingAs($admin)
        ->from(route('leave-types.create'))
        ->post(route('leave-types.store'), [
            'leave_name' => 'Configured Leave',
            'code' => 'CONFIGURED',
            'gender' => 'unknown',
            'religion' => 'Zoroastrianism',
        ])
        ->assertRedirect(route('leave-types.create'))
        ->assertSessionHasErrors(['gender', 'religion']);

    $this->actingAs($admin)
        ->post(route('leave-types.store'), [
            'leave_name' => 'Muslim Leave',
            'code' => 'MUSLIM',
            'gender' => 'FEMALE',
            'religion' => 'Muslim',
        ])
        ->assertRedirect(route('leave-types.index'));

    $leaveType = LeaveType::query()->where('code', 'MUSLIM')->firstOrFail();
    expect($leaveType->gender)->toBe('female')
        ->and($leaveType->religion)->toBe('Muslim');

    $this->actingAs($admin)
        ->from(route('leave-types.edit', $leaveType))
        ->put(route('leave-types.update', $leaveType), [
            'leave_name' => 'Muslim Leave',
            'code' => 'MUSLIM',
            'gender' => 'all',
            'religion' => 'Hinduism',
        ])
        ->assertRedirect(route('leave-types.show', $leaveType));

    expect($leaveType->fresh()->gender)->toBeNull()
        ->and($leaveType->fresh()->religion)->toBe('Hindu');
});

test('leave type codes must be uppercase when created or updated', function () {
    $admin = createHrmsLoginUser('admin');

    $this->actingAs($admin)
        ->from(route('leave-types.create'))
        ->post(route('leave-types.store'), [
            'leave_name' => 'Lowercase Leave',
            'code' => 'lowercase',
        ])
        ->assertRedirect(route('leave-types.create'))
        ->assertSessionHasErrors('code');

    $leaveType = LeaveType::query()->create([
        'leave_name' => 'Existing Leave',
        'code' => 'EXISTING',
        'status' => 1,
        'requires_approval' => true,
    ]);

    $this->actingAs($admin)
        ->from(route('leave-types.edit', $leaveType))
        ->put(route('leave-types.update', $leaveType), [
            'leave_name' => 'Existing Leave',
            'code' => 'lowercase',
        ])
        ->assertRedirect(route('leave-types.edit', $leaveType))
        ->assertSessionHasErrors('code');

    expect($leaveType->fresh()->code)->toBe('EXISTING');
});

test('festival forms use configured religion options and retain legacy religions', function () {
    $admin = createHrmsLoginUser('admin');
    $religionOptions = collect(config('params.leave_type.religion_options'))
        ->map(fn (string $religion) => ['value' => $religion, 'label' => $religion])
        ->all();

    $this->actingAs($admin)
        ->withoutVite()
        ->get(route('festivals.create'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('festivals/create')
            ->where('religionOptions', $religionOptions));

    $legacyFestival = Festival::query()->create([
        'name' => 'Legacy Festival',
        'type' => 'festival',
        'religion' => 'Islam',
        'shortcode' => 'LEGACY26',
        'start_date' => '2026-11-13',
        'end_date' => '2026-11-13',
        'is_active' => true,
    ]);

    $this->actingAs($admin)
        ->withoutVite()
        ->get(route('festivals.edit', $legacyFestival))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('festivals/edit')
            ->where('religionOptions', [
                ...$religionOptions,
                ['value' => 'Islam', 'label' => 'Islam'],
            ]));

    $this->actingAs($admin)
        ->from(route('festivals.create'))
        ->post(route('festivals.store'), [
            'name' => 'Unsupported Religion Festival',
            'type' => 'festival',
            'religion' => 'Zoroastrianism',
            'start_date' => '2026-11-13',
            'is_active' => '1',
        ])
        ->assertRedirect(route('festivals.create'))
        ->assertSessionHasErrors(['religion']);

    $this->actingAs($admin)
        ->put(route('festivals.update', $legacyFestival), [
            'name' => 'Legacy Festival',
            'type' => 'festival',
            'religion' => 'Muslim',
            'start_date' => '2026-11-13',
            'is_active' => '1',
        ])
        ->assertRedirect(route('festivals.index'));

    expect($legacyFestival->fresh()->religion)->toBe('Muslim');
});

test('leave policy create page keeps leave types available across organisations', function () {
    $admin = createHrmsLoginUser('admin');

    $org = Organisation::query()->create([
        'org_name' => 'Acme Test Org',
        'short_name' => 'ATO',
        'status' => 1,
    ]);

    $typeWithPolicy = LeaveType::query()->create([
        'leave_name' => 'Type With Policy',
        'code' => 'TWP',
        'status' => 1,
    ]);

    LeavePolicy::query()->create([
        'leave_type_id' => $typeWithPolicy->id,
        'organisation_id' => $org->id,
    ]);

    $typeWithoutPolicy = LeaveType::query()->create([
        'leave_name' => 'Type Without Policy',
        'code' => 'TWOP',
        'status' => 1,
    ]);

    $this->actingAs($admin)
        ->withoutVite()
        ->get(route('leave-policies.create'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('leave-policies/create')
            ->where('leaveTypes', fn ($types) => collect($types)->firstWhere('id', $typeWithPolicy->id)['disabled'] === false
                && collect($types)->firstWhere('id', $typeWithoutPolicy->id)['disabled'] === false
            )
        );
});

test('leave type CRUD excludes fields assigned to leave policies', function () {
    $admin = createHrmsLoginUser('admin');

    expect(Schema::hasColumn('leave_types', 'annual_limit'))->toBeFalse()
        ->and(Schema::hasColumn('leave_types', 'allow_once'))->toBeFalse()
        ->and(Schema::hasColumn('leave_types', 'allow_balance'))->toBeFalse()
        ->and(Schema::hasColumn('leave_types', 'max_days'))->toBeFalse()
        ->and(Schema::hasColumn('leave_types', 'requires_attachment'))->toBeFalse()
        ->and(Schema::hasColumn('leave_types', 'requires_handover'))->toBeFalse();

    $this->actingAs($admin)
        ->withoutVite()
        ->get(route('leave-types.create'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('leave-types/create')
            ->missing('leaveType.annual_limit')
            ->missing('leaveType.allow_once')
            ->missing('leaveType.allow_balance')
        );

    $this->actingAs($admin)
        ->post(route('leave-types.store'), [
            'leave_name' => 'Casual Leave',
            'code' => 'CL',
            'is_paid' => 1,
            'status' => 1,
        ])
        ->assertRedirect(route('leave-types.index'));

    $created = LeaveType::query()->where('code', 'CL')->firstOrFail();
    expect($created)->not->toBeNull();

    $this->actingAs($admin)
        ->put(route('leave-types.update', $created), [
            'leave_name' => 'Casual Leave Updated',
            'code' => 'CL',
        ])
        ->assertRedirect(route('leave-types.show', $created));

    expect(array_key_exists('annual_limit', $created->fresh()->getAttributes()))->toBeFalse()
        ->and(array_key_exists('allow_once', $created->fresh()->getAttributes()))->toBeFalse()
        ->and(array_key_exists('allow_balance', $created->fresh()->getAttributes()))->toBeFalse()
        ->and(array_key_exists('max_days', $created->fresh()->getAttributes()))->toBeFalse()
        ->and(array_key_exists('requires_attachment', $created->fresh()->getAttributes()))->toBeFalse()
        ->and(array_key_exists('requires_handover', $created->fresh()->getAttributes()))->toBeFalse();
});
