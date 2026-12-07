<?php

use App\Models\BenefitRequest;
use App\Models\BenefitType;
use App\Models\EmployeeProfile;
use App\Models\Organisation;
use App\Models\SalesCrm\Employee;
use App\Models\SalesCrm\User as SalesCrmUser;
use App\Services\BenefitEligibilityService;
use Database\Seeders\BenefitTypeSeeder;
use Illuminate\Support\Str;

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

        expect($benefitTypes)->toHaveCount(9)
            ->and($benefitTypes->where('applies_to', 'employee'))->toHaveCount(3)
            ->and($benefitTypes->where('applies_to', 'dependent'))->toHaveCount(6);

        foreach ($benefitTypes as $benefitType) {
            expect($benefitType->status)->toBe(1)
                ->and($benefitType->claim_count)->toBe(1)
                ->and($benefitType->marital_status)->toBe('any')
                ->and($benefitType->allowed_documents)->toBe(['Supporting document']);

            if ($benefitType->applies_to === 'dependent') {
                expect($benefitType->minimum_service_year)->toBe(1)
                    ->and($benefitType->allowed_relationships)->toBe(['child', 'wife', 'father', 'mother']);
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

        expect(app(BenefitEligibilityService::class)->eligibleTypesFor($employee))->toHaveCount(3);
    }

    expect(BenefitType::query()->distinct()->count('code'))->toBe(18);

    $benefitType = BenefitType::query()->firstOrFail();
    $benefitType->update(['name' => 'HR configured benefit']);

    $this->seed(BenefitTypeSeeder::class);

    expect(BenefitType::query()->count())->toBe(18)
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
        ->and(BenefitType::query()->where('organisation_id', $organisation->id)->count())->toBe(10);
});
