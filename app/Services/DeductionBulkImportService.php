<?php

namespace App\Services;

use App\Models\Deduction;
use App\Models\DeductionHistory;
use App\Models\DeductionType;
use App\Models\SalesCrm\Employee;
use App\Models\SalesCrm\User;
use App\Support\Xlsx;
use Carbon\Carbon;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class DeductionBulkImportService
{
    /**
     * @var list<string>
     */
    public const REQUIRED_HEADERS = [
        'emp_id',
        'deduction_type',
        'total_amount',
    ];

    public function generateTemplateCsv(): string
    {
        $headers = [
            'EMP ID',
            'NAME',
            'DEDUCTION TYPE',
            'TOTAL AMOUNT',
            'CURRENCY',
            'PAID BACK',
            'DEDUCTION START',
            'THROUGH MONTHS',
            'INSTALLMENT AMOUNT',
            'STATUS',
            'REMARK',
        ];

        $sampleType = DeductionType::query()->active()->orderBy('id')->value('short_code') ?: 'LOAN';

        $rows = [
            ['Y1214-01', 'John Doe', $sampleType, '1500.00', 'AED', 'installment', now()->startOfMonth()->toDateString(), '3', '500.00', 'active', 'Salary advance recovery'],
            ['Y1214-02', 'Jane Smith', 'LRF', '250.00', 'AED', 'one_time', '', '', '', 'pending', 'LRF recovery'],
        ];

        $stream = fopen('php://temp', 'r+');
        fputcsv($stream, $headers);
        foreach ($rows as $row) {
            fputcsv($stream, $row);
        }
        rewind($stream);
        $csv = stream_get_contents($stream);
        fclose($stream);

        return $csv ?: '';
    }

    public function generateTemplateExcel(): string
    {
        $types = DeductionType::query()
            ->active()
            ->orderBy('deduction_name')
            ->pluck('short_code')
            ->filter()
            ->values()
            ->all();

        $sampleType = $types[0] ?? 'LOAN';

        $rows = [
            ['EMP ID', 'NAME', 'DEDUCTION TYPE', 'TOTAL AMOUNT', 'CURRENCY', 'PAID BACK', 'DEDUCTION START', 'THROUGH MONTHS', 'INSTALLMENT AMOUNT', 'STATUS', 'REMARK'],
            ['Y1214-01', 'John Doe', $sampleType, 1500.00, 'AED', 'installment', now()->startOfMonth()->toDateString(), 3, 500.00, 'active', 'Salary advance recovery'],
            ['Y1214-02', 'Jane Smith', 'LRF', 250.00, 'AED', 'one_time', '', '', '', 'pending', 'LRF recovery'],
        ];

        $validations = [];
        if ($types !== []) {
            $validations[] = ['type' => 'list', 'range' => 'C2:C1000', 'formula' => '"'.implode(',', $types).'"'];
        }
        $validations[] = ['type' => 'list', 'range' => 'F2:F1000', 'formula' => '"one_time,installment"'];
        $validations[] = ['type' => 'list', 'range' => 'J2:J1000', 'formula' => '"pending,active,completed,cancelled"'];

        return Xlsx::write('Deduction_Import_Template', $rows, [14, 22, 22, 16, 12, 14, 18, 16, 20, 14, 30], $validations);
    }

    /**
     * @return array{imported_count: int, failed_count: int, errors: list<array{row: int, error: string}>}
     */
    public function importExcel(UploadedFile $file, User $uploader): array
    {
        $rows = Xlsx::read($file->getRealPath());
        if (count($rows) < 2) {
            throw new InvalidArgumentException('Excel sheet is empty or missing data rows.');
        }

        $stream = fopen('php://temp', 'r+');
        foreach ($rows as $row) {
            $cells = $row['cells'] ?? [];
            fputcsv($stream, array_map(fn ($value): string => trim((string) $value), $cells));
        }
        rewind($stream);

        try {
            return $this->importCsvStream($stream, $uploader);
        } finally {
            fclose($stream);
        }
    }

    /**
     * @return array{imported_count: int, failed_count: int, errors: list<array{row: int, error: string}>}
     */
    public function importCsv(UploadedFile $file, User $uploader): array
    {
        $path = $file->getRealPath();
        $handle = fopen($path, 'r');
        if ($handle === false) {
            throw new InvalidArgumentException('Unable to open uploaded file.');
        }

        try {
            return $this->importCsvStream($handle, $uploader);
        } finally {
            fclose($handle);
        }
    }

    /**
     * @param  resource  $handle
     * @return array{imported_count: int, failed_count: int, errors: list<array{row: int, error: string}>}
     */
    private function importCsvStream($handle, User $uploader): array
    {
        $rawHeaders = fgetcsv($handle);
        if (! $rawHeaders) {
            throw new InvalidArgumentException('The uploaded file is empty or missing headers.');
        }

        $headers = array_map(function ($header): string {
            $cleaned = preg_replace('/^\xEF\xBB\xBF/', '', trim((string) $header));

            return strtolower((string) preg_replace('/[\s\/]+/', '_', $cleaned));
        }, $rawHeaders);

        // Normalize common alias headers
        $headers = array_map(fn (string $h): string => match ($h) {
            'employee_identifier', 'emp_num', 'employee_code' => 'emp_id',
            'type', 'type_category', 'deduction_type_id' => 'deduction_type',
            'amount' => 'total_amount',
            default => $h,
        }, $headers);

        foreach (self::REQUIRED_HEADERS as $required) {
            if (! in_array($required, $headers, true)) {
                throw new InvalidArgumentException("Missing required column header: '{$required}'. Found: ".implode(', ', $headers));
            }
        }

        $employees = Employee::query()->with('user:id,email,name')->get();
        $employeesByEmpNum = [];
        $employeesByCode = [];
        $employeesByEmail = [];
        $employeesById = [];
        foreach ($employees as $emp) {
            $employeesById[$emp->id] = $emp;
            if (! empty($emp->emp_num)) {
                $employeesByEmpNum[strtolower(trim((string) $emp->emp_num))] = $emp;
            }
            if (! empty($emp->employee_code)) {
                $employeesByCode[strtolower(trim((string) $emp->employee_code))] = $emp;
            }
            if ($emp->user && ! empty($emp->user->email)) {
                $employeesByEmail[strtolower(trim((string) $emp->user->email))] = $emp;
            }
        }

        $types = DeductionType::query()->active()->get();
        $typesByCode = [];
        $typesByName = [];
        foreach ($types as $type) {
            if (! empty($type->short_code)) {
                $typesByCode[strtolower(trim((string) $type->short_code))] = $type;
            }
            $typesByName[strtolower(trim((string) $type->deduction_name))] = $type;
        }

        $validRows = [];
        $errors = [];
        $rowNumber = 1;

        while (($rowData = fgetcsv($handle)) !== false) {
            $rowNumber++;
            if (count(array_filter($rowData, fn ($v): bool => trim((string) $v) !== '')) === 0) {
                continue;
            }

            $assoc = [];
            foreach ($headers as $index => $header) {
                $assoc[$header] = isset($rowData[$index]) ? trim((string) $rowData[$index]) : '';
            }

            $empIdentifier = strtolower($assoc['emp_id'] ?? '');
            $employee = $employeesByEmpNum[$empIdentifier]
                ?? $employeesByCode[$empIdentifier]
                ?? $employeesByEmail[$empIdentifier]
                ?? (is_numeric($empIdentifier) ? ($employeesById[(int) $empIdentifier] ?? null) : null);

            if (! $employee) {
                $errors[] = ['row' => $rowNumber, 'error' => "Row {$rowNumber}: Employee '{$assoc['emp_id']}' not found."];

                continue;
            }

            $typeIdentifier = strtolower($assoc['deduction_type'] ?? '');
            $deductionType = $typesByCode[$typeIdentifier] ?? $typesByName[$typeIdentifier] ?? null;
            if (! $deductionType) {
                $errors[] = ['row' => $rowNumber, 'error' => "Row {$rowNumber}: Deduction type '{$assoc['deduction_type']}' not found or inactive."];

                continue;
            }

            $totalAmountRaw = str_replace(',', '', $assoc['total_amount'] ?? '');
            if (! is_numeric($totalAmountRaw) || (float) $totalAmountRaw <= 0) {
                $errors[] = ['row' => $rowNumber, 'error' => "Row {$rowNumber}: Total amount '{$assoc['total_amount']}' must be greater than 0."];

                continue;
            }
            $totalAmount = round((float) $totalAmountRaw, 2);

            $currency = strtoupper(substr(trim($assoc['currency'] ?? '') ?: 'AED', 0, 3));
            $paidBackRaw = strtolower(str_replace([' ', '-'], '_', trim($assoc['paid_back'] ?? '')));
            $paidBack = $paidBackRaw !== '' ? $paidBackRaw : 'one_time';
            if (! in_array($paidBack, ['one_time', 'installment'], true)) {
                $errors[] = ['row' => $rowNumber, 'error' => "Row {$rowNumber}: Paid back '{$assoc['paid_back']}' is invalid. Allowed: one_time, installment."];

                continue;
            }

            $status = strtolower(trim($assoc['status'] ?? '')) ?: 'active';
            if (! in_array($status, Deduction::STATUSES, true)) {
                $errors[] = ['row' => $rowNumber, 'error' => "Row {$rowNumber}: Status '{$status}' is invalid. Allowed: pending, active, completed, cancelled."];

                continue;
            }

            $deductionStart = null;
            $throughMonths = null;
            $installmentAmount = 0.0;
            if ($paidBack === 'installment') {
                if (! empty($assoc['deduction_start'])) {
                    try {
                        $deductionStart = Carbon::parse($assoc['deduction_start'])->toDateString();
                    } catch (\Throwable) {
                        $errors[] = ['row' => $rowNumber, 'error' => "Row {$rowNumber}: Invalid deduction start date '{$assoc['deduction_start']}'."];

                        continue;
                    }
                }
                if (! empty($assoc['through_months']) && is_numeric($assoc['through_months']) && (int) $assoc['through_months'] >= 1) {
                    $throughMonths = (int) $assoc['through_months'];
                }
                $instRaw = str_replace(',', '', $assoc['installment_amount'] ?? '');
                if ($instRaw !== '' && is_numeric($instRaw) && (float) $instRaw >= 0) {
                    $installmentAmount = round((float) $instRaw, 2);
                }
            }

            $validRows[] = [
                'deduction_type_id' => $deductionType->id,
                'employee_id' => $employee->id,
                'total_amount' => $totalAmount,
                'currency' => $currency,
                'paid_back' => $paidBack,
                'deduction_start' => $deductionStart,
                'through_months' => $throughMonths,
                'installment_amount' => $installmentAmount,
                'status' => $status,
                'remark' => $assoc['remark'] ?? null,
            ];
        }

        $importedCount = 0;

        if ($validRows !== []) {
            DB::transaction(function () use ($validRows, $uploader, &$importedCount): void {
                $year = date('Y');
                $prefix = "DED-{$year}-";
                $lastNo = Deduction::query()->where('deduction_no', 'like', "{$prefix}%")->orderByDesc('id')->value('deduction_no');
                $nextSeq = 1;
                if ($lastNo && preg_match('/DED-\d{4}-(\d+)/', $lastNo, $matches)) {
                    $nextSeq = (int) $matches[1] + 1;
                }

                foreach ($validRows as $payload) {
                    $deductionNo = $prefix.str_pad((string) $nextSeq, 4, '0', STR_PAD_LEFT);
                    $nextSeq++;

                    $deduction = Deduction::create([
                        ...$payload,
                        'deduction_no' => $deductionNo,
                        'created_by' => $uploader->id,
                    ]);

                    DeductionHistory::create([
                        'deduction_id' => $deduction->id,
                        'status' => $deduction->status,
                        'deducted_on' => $deduction->deduction_start?->toDateString() ?? now()->toDateString(),
                        'done_by' => $uploader->id,
                        'comment' => "Bulk imported by {$uploader->name}.",
                    ]);

                    $importedCount++;
                }
            });
        }

        return [
            'imported_count' => $importedCount,
            'failed_count' => count($errors),
            'errors' => $errors,
        ];
    }
}
