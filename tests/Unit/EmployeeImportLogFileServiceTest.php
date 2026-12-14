<?php

use App\Services\EmployeeImportLogFileService;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

uses(TestCase::class);

beforeEach(function (): void {
    Storage::fake('local');
});

test('writes fetchable batch logs and filters by employee number or name', function () {
    $batchId = (string) Str::uuid();
    $service = app(EmployeeImportLogFileService::class);

    $service->write($batchId, [
        'batch_id' => $batchId,
        'status' => 'previewed',
        'file_name' => 'employees.csv',
        'started_at' => now()->toIso8601String(),
        'completed_at' => null,
        'actor' => ['id' => 12, 'name' => 'HR User'],
        'summary' => ['created' => 0, 'updated' => 1, 'warning_count' => 0],
        'records' => [[
            'employee_number' => 'EMP-123',
            'employee_name' => 'Sample Employee',
            'planned_action' => 'update',
            'changes' => ['Department' => ['old' => 'Old', 'new' => 'New']],
        ]],
        'errors' => [],
        'warnings' => [],
    ]);
    $service->recordCompletion($batchId, [
        'created' => 0,
        'updated' => 1,
        'total' => 1,
        'records' => [[
            'employee_number' => 'EMP-123',
            'employee_name' => 'Sample Employee',
            'action' => 'updated',
            'changes' => ['Department' => ['old' => 'Old', 'new' => 'New']],
        ]],
    ]);

    expect(Storage::disk('local')->exists($service->path($batchId)))->toBeTrue()
        ->and($service->read($batchId)['status'])->toBe('completed')
        ->and($service->read($batchId)['records'][0]['employee_number'])->toBe('EMP-123')
        ->and($service->read($batchId)['records'][0]['changes']['Department'])
        ->toMatchArray(['old' => 'Old', 'new' => 'New'])
        ->and($service->all('sample employee'))->toHaveCount(1)
        ->and($service->all('not found'))->toBe([]);
});

test('labels batches by date and keeps sequence numbers when searching', function () {
    $service = app(EmployeeImportLogFileService::class);
    $firstDay = now()->startOfDay();
    $secondDay = $firstDay->copy()->addDay();
    $entries = [
        [(string) Str::uuid(), $firstDay->copy()->addHour(), 'EMP-A'],
        [(string) Str::uuid(), $firstDay->copy()->addHours(2), 'EMP-B'],
        [(string) Str::uuid(), $secondDay->copy()->addHour(), 'EMP-C'],
    ];

    foreach ($entries as [$batchId, $startedAt, $employeeNumber]) {
        $service->write($batchId, [
            'batch_id' => $batchId,
            'status' => 'completed',
            'file_name' => 'employees.csv',
            'started_at' => $startedAt->toIso8601String(),
            'completed_at' => $startedAt->toIso8601String(),
            'actor' => ['id' => 12, 'name' => 'HR User'],
            'summary' => ['created' => 0, 'updated' => 1, 'warning_count' => 0],
            'records' => [[
                'employee_number' => $employeeNumber,
                'employee_name' => $employeeNumber,
                'action' => 'updated',
                'changes' => [],
            ]],
            'errors' => [],
            'warnings' => [],
        ]);
    }

    $batches = $service->all();
    $firstDayLabel = $firstDay->toDateString();
    $secondDayLabel = $secondDay->toDateString();

    expect($batches)->toHaveCount(3)
        ->and($batches[0]['batch_label'])->toBe($secondDayLabel.'_01')
        ->and($batches[1]['batch_label'])->toBe($firstDayLabel.'_02')
        ->and($batches[2]['batch_label'])->toBe($firstDayLabel.'_01')
        ->and($service->all('EMP-B')[0]['batch_label'])->toBe($firstDayLabel.'_02')
        ->and($service->all('not found'))->toBe([]);
});

test('stores validation errors in the batch log', function () {
    $batchId = (string) Str::uuid();
    $service = app(EmployeeImportLogFileService::class);
    $initialLog = [
        'batch_id' => $batchId,
        'status' => 'validating',
        'started_at' => now()->toIso8601String(),
        'completed_at' => null,
        'summary' => ['error_count' => 0],
        'records' => [],
        'errors' => [],
    ];

    $service->recordFailure(
        $batchId,
        $initialLog,
        ValidationException::withMessages(['file' => 'The spreadsheet is invalid.']),
    );

    $log = $service->read($batchId);
    expect($log['status'])->toBe('failed')
        ->and($log['errors'])->toHaveCount(1)
        ->and($log['errors'][0]['field'])->toBe('file')
        ->and($log['errors'][0]['message'])->toBe('The spreadsheet is invalid.');
});
