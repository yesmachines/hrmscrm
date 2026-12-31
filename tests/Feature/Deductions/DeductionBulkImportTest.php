<?php

use App\Models\Deduction;
use App\Models\DeductionType;
use App\Models\SalesCrm\Employee;
use App\Models\SalesCrm\User as SalesCrmUser;
use App\Support\SalesCrmRoles;
use App\Support\Xlsx;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;

test('hr user can download deduction bulk import excel and csv templates', function () {
    $hr = SalesCrmUser::query()->create([
        'name' => 'HR Deductions',
        'email' => 'hr.ded.tpl.'.uniqid().'@example.com',
        'password' => Hash::make('Password123!'),
    ]);
    SalesCrmRoles::assignRoles($hr->id, ['hr']);
    $this->actingAs($hr);

    DeductionType::query()->create([
        'deduction_name' => 'LRF',
        'short_code' => 'LRF',
        'status' => 1,
    ]);

    $this->get(route('deductions.template', ['format' => 'excel']))
        ->assertOk()
        ->assertHeader('Content-Type', Xlsx::MIME_TYPE);

    $this->get(route('deductions.template', ['format' => 'csv']))
        ->assertOk()
        ->assertHeader('Content-Type', 'text/csv; charset=UTF-8');
});

test('hr user can bulk import deductions via excel and csv', function () {
    $hr = SalesCrmUser::query()->create([
        'name' => 'HR Deductions Import',
        'email' => 'hr.ded.imp.'.uniqid().'@example.com',
        'password' => Hash::make('Password123!'),
    ]);
    SalesCrmRoles::assignRoles($hr->id, ['hr']);
    $this->actingAs($hr);

    $empUser = SalesCrmUser::query()->create([
        'name' => 'John Ded',
        'email' => 'john.ded.'.uniqid().'@example.com',
        'password' => Hash::make('Password123!'),
    ]);
    $empNum = 'Y1214-'.random_int(10, 99);
    $employee = Employee::query()->create([
        'user_id' => $empUser->id,
        'emp_num' => $empNum,
        'designation' => 'Engineer',
        'division' => 'Sales',
        'status' => 1,
    ]);

    $lrf = DeductionType::query()->create([
        'deduction_name' => 'LRF',
        'short_code' => 'LRF',
        'status' => 1,
    ]);
    $loan = DeductionType::query()->create([
        'deduction_name' => 'LOAN',
        'short_code' => 'LOAN',
        'status' => 1,
    ]);

    $xlsx = Xlsx::write('Deduction_Import_Template', [
        ['EMP ID', 'NAME', 'DEDUCTION TYPE', 'TOTAL AMOUNT', 'CURRENCY', 'PAID BACK', 'DEDUCTION START', 'THROUGH MONTHS', 'INSTALLMENT AMOUNT', 'STATUS', 'REMARK'],
        [$empNum, 'John Ded', 'LOAN', '1500.00', 'AED', 'installment', '2026-12-01', '3', '500.00', 'active', 'Advance'],
        [$empNum, 'John Ded', 'LRF', '250.00', 'AED', 'one_time', '', '', '', 'pending', 'LRF fee'],
    ]);

    $this->post(route('deductions.bulk-import'), [
        'file' => UploadedFile::fake()->createWithContent('deductions.xlsx', $xlsx),
    ])->assertRedirect(route('deductions.index'))
        ->assertSessionHas('success', 'Successfully imported all 2 deductions.');

    $this->assertDatabaseHas('deductions', [
        'employee_id' => $employee->id,
        'deduction_type_id' => $loan->id,
        'total_amount' => 1500.00,
        'paid_back' => 'installment',
        'through_months' => 3,
        'installment_amount' => 500.00,
        'status' => 'active',
    ]);

    $this->assertDatabaseHas('deductions', [
        'employee_id' => $employee->id,
        'deduction_type_id' => $lrf->id,
        'total_amount' => 250.00,
        'paid_back' => 'one_time',
        'status' => 'pending',
    ]);

    expect(Deduction::query()->count())->toBe(2);
});
