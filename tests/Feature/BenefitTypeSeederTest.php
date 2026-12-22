<?php

use App\Models\BenefitRequest;
use App\Models\BenefitType;
use App\Models\EmployeeProfile;
use App\Models\Organisation;
use App\Models\SalesCrm\Employee;
use App\Models\SalesCrm\User as SalesCrmUser;
use App\Services\BenefitEligibilityService;
use Database\Seeders\BenefitTypeSeeder;
use Database\Seeders\DependentBenefitRelationshipsSeeder;
use Database\Seeders\ServiceAnniversaryGiftBenefitTypeSeeder;
use Database\Seeders\WillingToWorkAllowanceBenefitTypeSeeder;
use Illuminate\Support\Str;

test('the targeted relationship seeder preserves existing settings and ignores unrelated benefits', function () {
    $organisation = Organisation::query()->create([
        'org_name' => 'Dependent Benefit Organisation',
        'short_name' => 'DEP',
        'status' => 1,
    ]);
    $affected = BenefitType::factory()->create([
        'organisation_id' => $organisation->id,
        'code' => 'ALL-AIR-TICKET-DEPENDENTS-'.$organisation->id,
        'applies_to' => 'dependent',
        'allowed_relationships' => ['child', 'SON', 'guardian'],
        'claim_count' => 2,
    ]);
    $unrelated = BenefitType::factory()->create([
        'organisation_id' => $organisation->id,
        'applies_to' => 'dependent',
        'allowed_relationships' => ['child'],
    ]);

    $this->seed(DependentBenefitRelationshipsSeeder::class);
    $this->seed(DependentBenefitRelationshipsSeeder::class);

    $affected->refresh();
    expect($affected->allowed_relationships)->toBe(['child', 'SON', 'guardian', 'daughter', 'children', 'family'])
        ->and($affected->claim_count)->toBe(2)
        ->and($unrelated->fresh()->allowed_relationships)->toBe(['child']);
});

test('seeds universally eligible benefits for every organisation without overwriting HR changes', function () {
    $organisations = collect(['First Benefit Organisation', 'Second Benefit Organisation'])
        ->map(fn (string $name): Organisation => Organisation::query()->create([
            'org_name' => $name,
            'short_name' => 'BEN-'.Str::upper(Str::random(5)),
            'status' => 1,
        ]));

    $this->seed(BenefitTypeSeeder::class);

    foreach ($organisations as $index => $organisation) {
        $benefitTypes = BenefitType::query()
            ->where('organisation_id', $organisation->id)
            ->get();

        expect($benefitTypes)->toHaveCount(12)
            ->and($benefitTypes->where('applies_to', 'employee'))->toHaveCount(6)
            ->and($benefitTypes->where('applies_to', 'dependent'))->toHaveCount(6);

        foreach ($benefitTypes as $benefitType) {
            expect($benefitType->status)->toBe(1)
                ->and($benefitType->claim_count)->toBe(1)
                ->and($benefitType->marital_status)->toBe('any')
                ->and($benefitType->allowed_documents)->toBe(['Supporting document']);

            if ($benefitType->applies_to === 'dependent') {
                expect($benefitType->minimum_service_year)->toBe(1)
                    ->and($benefitType->allowed_relationships)->toBe(['child', 'wife', 'father', 'mother', 'son', 'daughter', 'children', 'family']);
            } else {
                expect($benefitType->minimum_service_year)->toBe(0)
                    ->and($benefitType->allowed_relationships)->toBe([]);
            }
        }

        $user = SalesCrmUser::factory()->create();
        $employee = Employee::query()->create([
            'user_id' => $user->id,
            'organisation_id' => $organisation->id,
            'emp_num' => 'BEN-'.Str::upper(Str::random(6)),
            'designation' => 'Employee',
            'division' => 'Operations',
            'joining_date' => today()->toDateString(),
            'status' => 1,
        ]);
        EmployeeProfile::query()->create([
            'employee_id' => $employee->id,
            'marital_status' => $index === 0 ? 'single' : 'married',
        ]);

        expect(app(BenefitEligibilityService::class)->eligibleTypesFor($employee))->toHaveCount(6);
    }

    expect(BenefitType::query()->distinct()->count('code'))->toBe(24);

    $benefitType = BenefitType::query()->firstOrFail();
    $benefitType->update(['name' => 'HR configured benefit']);

    $this->seed(BenefitTypeSeeder::class);

    expect(BenefitType::query()->count())->toBe(24)
        ->and($benefitType->fresh()->name)->toBe('HR configured benefit');
});

test('removes unused placeholder benefits and deactivates placeholders with existing claims', function () {
    $organisation = Organisation::query()->create([
        'org_name' => 'Legacy Benefit Organisation',
        'short_name' => 'LEG-'.Str::upper(Str::random(5)),
        'status' => 1,
    ]);

    $unusedPlaceholder = BenefitType::factory()->create([
        'organisation_id' => $organisation->id,
        'code' => 'ALL-MEDICAL-'.$organisation->id,
    ]);
    $usedPlaceholder = BenefitType::factory()->create([
        'organisation_id' => $organisation->id,
        'code' => 'ALL-WELLNESS-'.$organisation->id,
    ]);
    BenefitRequest::factory()->create(['benefit_type_id' => $usedPlaceholder->id]);

    $this->seed(BenefitTypeSeeder::class);

    expect(BenefitType::query()->find($unusedPlaceholder->id))->toBeNull()
        ->and($usedPlaceholder->fresh()->status)->toBe(0)
        ->and(BenefitType::query()->where('organisation_id', $organisation->id)->count())->toBe(13);
});

test('the targeted seeder adds only the service anniversary type to active organisations', function () {
    $organisations = collect([1, 0, 1])->map(fn (int $status): Organisation => Organisation::query()->create([
        'org_name' => 'Anniversary Organisation '.Str::random(6),
        'short_name' => 'ANN-'.Str::upper(Str::random(5)),
        'status' => $status,
    ]));
    [$active, $inactive, $alreadyConfigured] = $organisations->all();
    $existing = BenefitType::factory()->create([
        'organisation_id' => $alreadyConfigured->id,
        'name' => 'SERVICE ANNIVERSARY GIFT',
        'claim_count' => 2,
    ]);

    $this->seed(ServiceAnniversaryGiftBenefitTypeSeeder::class);
    $this->seed(ServiceAnniversaryGiftBenefitTypeSeeder::class);

    $added = BenefitType::query()->where('organisation_id', $active->id)->sole();
    expect($added->name)->toBe('Service Anniversary Gift')
        ->and($added->applies_to)->toBe('employee')
        ->and($added->status)->toBe(1)
        ->and(BenefitType::query()->where('organisation_id', $inactive->id)->count())->toBe(0)
        ->and(BenefitType::query()->where('organisation_id', $alreadyConfigured->id)->sole()->id)->toBe($existing->id)
        ->and($existing->fresh()->claim_count)->toBe(2);
});

test('the targeted seeder adds only the willing to work allowance type to active organisations', function () {
    $organisations = collect([1, 0, 1])->map(fn (int $status): Organisation => Organisation::query()->create([
        'org_name' => 'Willing Organisation '.Str::random(6),
        'short_name' => 'WIL-'.Str::upper(Str::random(5)),
        'status' => $status,
    ]));
    [$active, $inactive, $alreadyConfigured] = $organisations->all();
    $existing = BenefitType::factory()->create([
        'organisation_id' => $alreadyConfigured->id,
        'name' => 'WILLING TO WORK ALLOWANCE',
        'claim_count' => 2,
    ]);

    $this->seed(WillingToWorkAllowanceBenefitTypeSeeder::class);
    $this->seed(WillingToWorkAllowanceBenefitTypeSeeder::class);

    $added = BenefitType::query()->where('organisation_id', $active->id)->sole();
    expect($added->name)->toBe('Willing to Work Allowance')
        ->and($added->code)->toBe('ALL-WILLING-TO-WORK-ALLOWANCE-'.$active->id)
        ->and($added->applies_to)->toBe('employee')
        ->and($added->status)->toBe(1)
        ->and(BenefitType::query()->where('organisation_id', $inactive->id)->count())->toBe(0)
        ->and(BenefitType::query()->where('organisation_id', $alreadyConfigured->id)->sole()->id)->toBe($existing->id)
        ->and($existing->fresh()->claim_count)->toBe(2);
});
