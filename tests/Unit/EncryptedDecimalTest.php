<?php

use App\Casts\EncryptedDecimal;
use App\Models\MonthlySalary;
use App\Models\MonthlySalaryHistory;
use Illuminate\Support\Facades\Crypt;
use Tests\TestCase;

uses(TestCase::class);

test('monthly salary model encrypts raw amount attributes and decrypts formatted decimals', function () {
    $salary = new MonthlySalary([
        'employee_id' => 'EMP-001',
        'gross_salary' => 5000.5,
        'total_deductions' => '500.25',
        'net_salary' => 4500.25,
        'salary_month' => '2026-12-01',
    ]);

    $raw = $salary->getAttributes();

    expect($raw['gross_salary'])->not->toBe('5000.50')
        ->and($raw['total_deductions'])->not->toBe('500.25')
        ->and($raw['net_salary'])->not->toBe('4500.25')
        ->and(Crypt::decryptString((string) $raw['gross_salary']))->toBe('5000.50')
        ->and(Crypt::decryptString((string) $raw['total_deductions']))->toBe('500.25')
        ->and(Crypt::decryptString((string) $raw['net_salary']))->toBe('4500.25')
        ->and($salary->gross_salary)->toBe('5000.50')
        ->and($salary->total_deductions)->toBe('500.25')
        ->and($salary->net_salary)->toBe('4500.25');
});

test('encrypted decimal cast handles null and legacy numeric values', function () {
    $cast = new EncryptedDecimal;
    $model = new MonthlySalary;

    expect($cast->set($model, 'gross_salary', null, []))->toBeNull()
        ->and($cast->get($model, 'gross_salary', null, []))->toBeNull()
        ->and($cast->get($model, 'gross_salary', '1234.5', []))->toBe('1234.50');
});

test('monthly salary history encrypts old and new value snapshots', function () {
    $history = new MonthlySalaryHistory([
        'monthly_salary_id' => 1,
        'employee_id' => 'EMP-001',
        'action' => 'imported',
        'old_values' => null,
        'new_values' => [
            'gross_salary' => 5000.0,
            'total_deductions' => 0.0,
            'net_salary' => 5000.0,
        ],
    ]);

    $raw = $history->getAttributes();

    expect($raw['old_values'])->toBeNull()
        ->and(json_decode((string) $raw['new_values'], true))->toBeNull()
        ->and(json_decode(Crypt::decryptString((string) $raw['new_values']), true))->toBe([
            'gross_salary' => 5000,
            'total_deductions' => 0,
            'net_salary' => 5000,
        ])
        ->and($history->new_values)->toBe([
            'gross_salary' => 5000,
            'total_deductions' => 0,
            'net_salary' => 5000,
        ]);
});
