<?php

namespace App\Services;

use App\Models\Reward;
use App\Models\RewardCategory;
use App\Models\SalesCrm\Employee;
use App\Support\SalesCrmRoles;
use App\Support\Xlsx;
use Carbon\Carbon;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class RewardBulkImportService
{
    /**
     * Column headers expected in the bulk import CSV.
     */
    public const HEADERS = [
        'employee_identifier',
        'category',
        'amount',
        'currency',
        'award_date',
        'status',
        'description',
        'comments',
    ];

    /**
     * Generate the sample CSV template string.
     */
    public function generateTemplateCsv(): string
    {
        $handle = fopen('php://temp', 'r+');

        // Header row
        fputcsv($handle, self::HEADERS);

        // Sample rows
        fputcsv($handle, [
            'EMP001',
            'Excellence in Customer Service',
            '1000.00',
            'AED',
            now()->format('Y-m-d'),
            'approved',
            'Consistently highest customer satisfaction ratings for Q3.',
            'Batch import for Q3 Annual Awards.',
        ]);

        fputcsv($handle, [
            'sarah@company.com',
            'Employee of the Month',
            '1500.00',
            'AED',
            now()->subDays(5)->format('Y-m-d'),
            'paid',
            'Successfully led the migration project on schedule.',
            'Processed with November payroll.',
        ]);

        fputcsv($handle, [
            'EMP002',
            'Innovation Award',
            '750.00',
            'AED',
            now()->format('Y-m-d'),
            'pending',
            'Designed automated internal reporting tool.',
            'Requires departmental review.',
        ]);

        rewind($handle);
        $csv = stream_get_contents($handle);
        fclose($handle);

        return $csv ?: '';
    }

    /**
     * Generate sample Excel spreadsheet (.xlsx) template.
     */
    public function generateTemplateExcel(): string
    {
        return $this->rewardWorkbook(null);
    }

    /**
     * Generate the rewards export sheet (.xlsx).
     *
     * @param  Collection<int, Reward>  $rewards
     */
    public function generateExportExcel(Collection $rewards): string
    {
        return $this->rewardWorkbook($rewards);
    }

    /** @param Collection<int, Reward>|null $rewards */
    private function rewardWorkbook(?Collection $rewards): string
    {
        $deductions = ['LRF', 'GIRAF RENT', 'EXTRA TELEPHONE CHARGE', 'LOAN AMOUNT'];
        $headers = ['EMP ID', 'NAME', 'MONTH', 'TYPE/CATEGORY', 'AMOUNT', 'PENDING DUES (IF ANY)', 'DEDUCTION TYPE', 'DEDUCTION AMOUNT', 'STATUS'];
        $rows = [$headers];

        if ($rewards === null) {
            foreach ($deductions as $deduction) {
                $rows[] = [null, null, null, null, null, null, $deduction];
            }
        }

        foreach ($rewards ?? [] as $reward) {
            $rows[] = [
                (int) $reward->submitted_by,
                (string) ($reward->employee?->user?->name ?? ''),
                $reward->submitted_date?->format('F Y') ?? '',
                (string) ($reward->category?->reward_name ?? ''),
                (float) $reward->amount,
                '',
                '',
                '',
                ucfirst((string) $reward->status),
            ];
        }

        return Xlsx::write($rewards === null ? 'Reward_Import_Template' : 'Rewards', $rows, [14, 24, 16, 30, 12, 24, 28, 20, 16], [
            ['type' => 'list', 'range' => 'G2:G1000', 'formula' => '"'.implode(',', $deductions).'"'],
        ]);
    }

    public function importExcel(UploadedFile $file, Authenticatable $uploader, ?int $organisationId = null, ?int $awardYear = null): array
    {
        $rows = Xlsx::read((string) $file->getRealPath());
        $headers = ['EMP ID', 'NAME', 'MONTH', 'TYPE/CATEGORY', 'AMOUNT', 'PENDING DUES (IF ANY)', 'DEDUCTION TYPE', 'DEDUCTION AMOUNT', 'STATUS'];
        $actualHeaders = $rows[0]['cells'] ?? [];
        $usesEmployeeId = $actualHeaders === $headers;
        $monthlyHeaders = ['employee_identifier', 'name', 'category', 'amount', 'currency', 'award_date', 'status', 'description', 'comments'];
        if (! $usesEmployeeId && array_map(fn (string $header): string => strtolower(trim($header)), $actualHeaders) !== $monthlyHeaders) {
            throw new \InvalidArgumentException('Use the downloaded rewards template or the monthly employee_identifier workbook.');
        }

        $stream = tmpfile();
        if ($stream === false) {
            throw new \RuntimeException('Unable to prepare the Excel import.');
        }

        try {
            fputcsv($stream, self::HEADERS);
            $excelRowNumbers = [];
            foreach (array_slice($rows, 1) as $row) {
                $values = array_replace(array_fill(0, 9, ''), $row['cells']);
                if (! $usesEmployeeId) {
                    if (array_filter($values, fn (string $value): bool => trim($value) !== '') === []) {
                        continue;
                    }

                    [$employee, , $category, $amount, $currency, $date, $status, $description, $comments] = $values;
                    $description = trim($description) === '' ? 'Imported reward: '.trim($category) : $description;
                    $date = $this->monthlyAwardDate($date, $awardYear);
                    fputcsv($stream, [$employee, $category, $amount, $currency, $date, $status, $description, $comments]);
                    $excelRowNumbers[count($excelRowNumbers) + 2] = $row['row_number'];

                    continue;
                }
                if ($values[0] === '' && count(array_filter($values, fn ($value) => $value !== '')) === 1 && in_array($values[6], ['LRF', 'GIRAF RENT', 'EXTRA TELEPHONE CHARGE', 'LOAN AMOUNT'], true)) {
                    continue;
                }
                $rowNumber = $row['row_number'];
                if ($values[5] !== '' || $values[6] !== '' || $values[7] !== '') {
                    throw new \InvalidArgumentException("Row {$rowNumber}: Pending dues and deductions are not supported for rewards; leave these columns empty.");
                }
                if (trim($values[0]) === '') {
                    throw new \InvalidArgumentException("Row {$rowNumber}: EMP ID is required.");
                }
                if ($values[2] !== '') {
                    try {
                        $date = $this->employeeTemplateAwardDate($values[2], $awardYear);
                    } catch (\Throwable) {
                        throw new \InvalidArgumentException("Row {$rowNumber}: Invalid month '{$values[2]}'. Use YYYY-MM or a month name.");
                    }
                } else {
                    $date = now()->toDateString();
                }
                $status = $this->normalizeImportStatus($values[8]);
                fputcsv($stream, [$values[0], $values[3], $values[4], 'AED', $date, $status ?: 'pending', 'Imported reward: '.$values[3], '']);
                $excelRowNumbers[count($excelRowNumbers) + 2] = $rowNumber;
            }
            if ($excelRowNumbers === []) {
                throw new \InvalidArgumentException('The Excel file has no reward rows to import.');
            }
            fflush($stream);

            return $this->importRows(stream_get_meta_data($stream)['uri'], $uploader, $organisationId, $excelRowNumbers, $usesEmployeeId);
        } finally {
            fclose($stream);
        }
    }

    private function monthlyAwardDate(string $value, ?int $awardYear): string
    {
        $months = ['january', 'february', 'march', 'april', 'may', 'june', 'july', 'august', 'september', 'october', 'november', 'december'];
        $normalized = strtolower(trim($value));
        $normalized = $normalized === 'sept' ? 'sep' : $normalized;

        foreach ($months as $index => $month) {
            if ($normalized === $month || $normalized === substr($month, 0, 3)) {
                if ($awardYear === null) {
                    throw new \InvalidArgumentException('Enter the award year for the monthly Rewards workbook.');
                }

                return sprintf('%04d-%02d-01', $awardYear, $index + 1);
            }
        }

        return $value;
    }

    private function employeeTemplateAwardDate(string $value, ?int $awardYear): string
    {
        $months = ['january', 'february', 'march', 'april', 'may', 'june', 'july', 'august', 'september', 'october', 'november', 'december'];
        $normalized = strtolower(trim($value));
        $normalized = $normalized === 'sept' ? 'sep' : $normalized;

        foreach ($months as $index => $month) {
            if ($normalized === $month || $normalized === substr($month, 0, 3)) {
                $year = $awardYear ?? (int) now()->year;

                return sprintf('%04d-%02d-01', $year, $index + 1);
            }
        }

        return Carbon::parse($value)->toDateString();
    }

    private function normalizeImportStatus(string $value): string
    {
        $trimmed = trim($value);
        if ($trimmed === '') {
            return '';
        }

        $lower = strtolower($trimmed);

        if ($lower === 'approved' || str_starts_with($lower, 'approved (')) {
            return 'approved';
        }

        if ($lower === 'paid' || str_starts_with($lower, 'paid (')) {
            return 'paid';
        }

        if ($lower === 'pending' || str_starts_with($lower, 'pending (')) {
            return 'pending';
        }

        return $trimmed;
    }

    /**
     * Parse and import rewards from a CSV file.
     *
     * @return array{
     *     total_rows: int,
     *     imported_count: int,
     *     failed_count: int,
     *     success_records: array,
     *     errors: array<int, array{row: int, error: string, data: array}>
     * }
     */
    public function importCsv(UploadedFile|string $file, Authenticatable $uploader, ?int $organisationId = null): array
    {
        $filePath = $file instanceof UploadedFile ? $file->getRealPath() : $file;

        return $this->importRows($filePath, $uploader, $organisationId);
    }

    /** @param array<int, int> $excelRowNumbers */
    private function importRows(string|false $filePath, Authenticatable $uploader, ?int $organisationId, array $excelRowNumbers = [], bool $usesEmployeeId = false): array
    {

        if ($filePath === false || ! file_exists($filePath) || ! is_readable($filePath)) {
            throw new \InvalidArgumentException('Uploaded CSV file cannot be read.');
        }

        $handle = fopen($filePath, 'r');
        if (! $handle) {
            throw new \InvalidArgumentException('Failed to open CSV file stream.');
        }

        // Detect BOM and strip it
        $bom = fread($handle, 3);
        if ($bom !== "\xEF\xBB\xBF") {
            rewind($handle);
        }

        // Read header row
        $rawHeaders = fgetcsv($handle);
        if (! $rawHeaders) {
            fclose($handle);
            throw new \InvalidArgumentException('CSV file is empty or corrupted.');
        }

        $headers = array_map(function ($h) {
            return strtolower(trim((string) $h));
        }, $rawHeaders);

        // Validate essential headers
        $requiredHeaders = ['employee_identifier', 'category', 'amount', 'description'];
        $missing = array_diff($requiredHeaders, $headers);
        if (! empty($missing)) {
            fclose($handle);
            throw new \InvalidArgumentException('Missing required CSV column headers: '.implode(', ', $missing));
        }

        $headerMap = array_flip($headers);

        $isFinanceOrAdmin = SalesCrmRoles::userHasAnyRole((int) $uploader->id, ['finance', 'admin']);

        // Cache categories for performance
        $categories = RewardCategory::query()->get();

        $rowNumber = 1; // 1 is header
        $importedCount = 0;
        $failedCount = 0;
        $successRecords = [];
        $errors = [];
        $nextSequence = $this->nextClaimSequence();

        DB::beginTransaction();

        try {
            while (($row = fgetcsv($handle)) !== false) {
                $rowNumber++;

                // Skip completely empty lines
                if (empty(array_filter($row, fn ($val) => trim((string) $val) !== ''))) {
                    continue;
                }

                $rowData = [];
                foreach ($headerMap as $column => $idx) {
                    $rowData[$column] = isset($row[$idx]) ? trim((string) $row[$idx]) : '';
                }

                $sourceRow = $excelRowNumbers[$rowNumber] ?? $rowNumber;
                $validationResult = $this->validateAndResolveRow($rowData, $categories, $isFinanceOrAdmin, $sourceRow, $organisationId, $usesEmployeeId, $excelRowNumbers !== [] && ! $usesEmployeeId);

                if (! $validationResult['valid']) {
                    $failedCount++;
                    $errors[] = [
                        'row' => $sourceRow,
                        'error' => $validationResult['error'],
                        'data' => $rowData,
                    ];

                    continue;
                }

                /** @var array $parsed */
                $parsed = $validationResult['data'];

                // Generate unique claim_no
                do {
                    $claimNo = 'REW-'.str_pad((string) $nextSequence, 5, '0', STR_PAD_LEFT);
                    $nextSequence++;
                } while (Reward::withTrashed()->where('claim_no', $claimNo)->exists());

                $requestedStatus = $parsed['status'];
                $amount = round((float) $parsed['amount'], 2);
                $dbStatus = $requestedStatus === 'paid' ? 'approved' : $requestedStatus;
                $paymentStatus = match ($requestedStatus) {
                    'paid' => 'paid',
                    'approved' => 'OTP',
                    default => 'not_applicable',
                };
                $approvalAmount = in_array($requestedStatus, ['approved', 'paid'], true) ? $amount : 0.0;
                $totalPaid = $requestedStatus === 'paid' ? $amount : 0.0;
                $remainingPayable = $requestedStatus === 'approved' ? $amount : 0.0;

                /** @var Reward $reward */
                $reward = Reward::create([
                    'claim_no' => $claimNo,
                    'submitted_by' => $parsed['employee_id'],
                    'category_id' => $parsed['category_id'],
                    'amount' => $amount,
                    'currency' => $parsed['currency'],
                    'approval_amount' => $approvalAmount,
                    'total_deduction' => 0.0,
                    'total_paid' => $totalPaid,
                    'remaining_payable' => $remainingPayable,
                    'status' => $dbStatus,
                    'payment_status' => $paymentStatus,
                    'submitted_date' => $parsed['submitted_date'],
                    'description' => $parsed['description'],
                ]);

                // Create initial audit status entry
                $auditComment = ! empty($parsed['comments'])
                    ? $parsed['comments']
                    : "Bulk imported with status '{$requestedStatus}' by {$uploader->name}";

                $reward->approvalStatuses()->create([
                    'done_by' => $uploader->id,
                    'done_on' => now(),
                    'comments' => $auditComment,
                    'status' => $dbStatus,
                    'payment_status' => $paymentStatus,
                    'amount' => $amount,
                    'currency' => $parsed['currency'],
                ]);

                $importedCount++;
                $successRecords[] = [
                    'id' => $reward->id,
                    'claim_no' => $reward->claim_no,
                    'employee_id' => $parsed['employee_id'],
                    'employee_name' => $parsed['employee_name'],
                    'amount' => $parsed['amount'],
                    'currency' => $parsed['currency'],
                    'status' => $parsed['status'],
                ];
            }

            DB::commit();
        } catch (\Throwable $e) {
            DB::rollBack();
            fclose($handle);
            throw $e;
        }

        fclose($handle);

        return [
            'total_rows' => $importedCount + $failedCount,
            'imported_count' => $importedCount,
            'failed_count' => $failedCount,
            'success_records' => $successRecords,
            'errors' => $errors,
        ];
    }

    /**
     * Validate a single row and resolve relations.
     *
     * @param  array<string, string>  $row
     * @param  Collection<int, RewardCategory>  $categories
     * @return array{valid: bool, error?: string, data?: array}
     */
    protected function validateAndResolveRow(
        array $row,
        $categories,
        bool $isFinanceOrAdmin,
        int $rowNumber,
        ?int $organisationId,
        bool $usesEmployeeId,
        bool $usesMonthlyWorkbook,
    ): array {
        $identifier = $row['employee_identifier'] ?? '';
        if (empty($identifier)) {
            return ['valid' => false, 'error' => "Row {$rowNumber}: Employee identifier is missing."];
        }

        $employeeQuery = Employee::query()
            ->with('user:id,name,email')
            ->when($organisationId !== null, fn ($query) => $query->where('organisation_id', $organisationId));

        if ($usesEmployeeId) {
            if (ctype_digit($identifier)) {
                $employeeQuery->where(function ($q) use ($identifier) {
                    $q->whereKey((int) $identifier)
                        ->orWhere('emp_num', $identifier);
                });
            } else {
                $employeeQuery->where(function ($q) use ($identifier) {
                    $q->where('emp_num', $identifier)
                        ->orWhereHas('user', function ($uq) use ($identifier) {
                            $uq->where('email', $identifier);
                        });
                });
            }
        } else {
            $employeeQuery->where(function ($q) use ($identifier) {
                $q->where('emp_num', $identifier)
                    ->orWhereHas('user', function ($uq) use ($identifier) {
                        $uq->where('email', $identifier);
                    });
            });
        }

        $matches = $employeeQuery->limit($organisationId === null ? 1 : 2)->get();
        $employee = $matches->first();

        if (! $employee) {
            $scope = $organisationId === null ? 'the system' : 'the selected organisation';

            return ['valid' => false, 'error' => "Row {$rowNumber}: Employee '{$identifier}' not found in {$scope}."];
        }

        if ($matches->count() > 1) {
            return ['valid' => false, 'error' => "Row {$rowNumber}: Employee '{$identifier}' matches multiple employees in the selected organisation."];
        }

        // Category resolution (by ID or reward_name or short_code)
        $categoryInput = $row['category'] ?? '';
        if (empty($categoryInput)) {
            return ['valid' => false, 'error' => "Row {$rowNumber}: Reward category is missing."];
        }

        $matchedCategory = $categories->first(function ($cat) use ($categoryInput) {
            return (string) $cat->id === $categoryInput
                || strcasecmp(trim($cat->reward_name), $categoryInput) === 0
                || strcasecmp(trim($cat->short_code ?? ''), $categoryInput) === 0;
        });

        if ($matchedCategory === null && ($usesMonthlyWorkbook || $usesEmployeeId)) {
            $aliasCode = match (strtoupper(trim($categoryInput))) {
                'GB+' => 'GB-PLUS',
                'GOAT REWARD' => 'GOAT',
                'YA- SPECIAL JOB REWARD' => 'YA-SPECIAL-JOB',
                'OVERSEAS ALLOWANCE' => 'OVERSEAS',
                'MANAGER ACHIEVMENT REWARD' => 'MANAGER-ACHIEVEMENT',
                'SALES ASSOCIATE PROJECTION ACHIEVMENT REWARD' => 'SALES-ASSOC-PROJECTION',
                'CUSTOMS CLERANCE' => 'CUSTOMS-CLEARANCE',
                default => null,
            };

            if ($aliasCode !== null) {
                $matchedCategory = $categories->firstWhere('short_code', $aliasCode);
            }
        }

        if (! $matchedCategory) {
            return ['valid' => false, 'error' => "Row {$rowNumber}: Reward category '{$categoryInput}' does not match any existing category."];
        }

        // Amount validation
        $amountStr = $row['amount'] ?? '';
        if (! is_numeric($amountStr) || (float) $amountStr <= 0) {
            return ['valid' => false, 'error' => "Row {$rowNumber}: Reward amount must be a positive number."];
        }
        $amount = round((float) $amountStr, 2);

        // Currency (defaults to AED)
        $currency = ! empty($row['currency']) ? strtoupper(substr(trim($row['currency']), 0, 3)) : 'AED';

        // Award date
        $awardDateInput = $row['award_date'] ?? '';
        if (! empty($awardDateInput)) {
            try {
                $submittedDate = Carbon::parse($awardDateInput)->toDateString();
            } catch (\Exception $e) {
                return ['valid' => false, 'error' => "Row {$rowNumber}: Invalid date format '{$awardDateInput}'. Use YYYY-MM-DD."];
            }
        } else {
            $submittedDate = now()->toDateString();
        }

        // Status (pending, approved, paid - default approved for HR bulk entry)
        $status = ! empty($row['status']) ? strtolower(trim($row['status'])) : 'approved';
        if (! in_array($status, ['pending', 'approved', 'paid'], true)) {
            return ['valid' => false, 'error' => "Row {$rowNumber}: Status '{$status}' is invalid. Allowed: pending, approved, paid."];
        }

        if ($status === 'paid' && ! $isFinanceOrAdmin) {
            return ['valid' => false, 'error' => "Row {$rowNumber}: Only Finance or Admin role users can import rewards directly with status 'paid'."];
        }

        // Description
        $description = $row['description'] ?? '';
        if (empty($description)) {
            return ['valid' => false, 'error' => "Row {$rowNumber}: Description / reason for the reward is required."];
        }

        return [
            'valid' => true,
            'data' => [
                'employee_id' => $employee->id,
                'employee_name' => $employee->user ? $employee->user->name : "Employee #{$employee->emp_num}",
                'category_id' => $matchedCategory->id,
                'amount' => $amount,
                'currency' => $currency,
                'status' => $status,
                'submitted_date' => $submittedDate,
                'description' => $description,
                'comments' => $row['comments'] ?? null,
            ],
        ];
    }

    private function nextClaimSequence(): int
    {
        $maxNumber = (int) Reward::withTrashed()->max('id');

        foreach (Reward::withTrashed()->where('claim_no', 'like', 'REW-%')->pluck('claim_no') as $existing) {
            if (preg_match('/^REW-(\d+)$/', (string) $existing, $matches)) {
                $maxNumber = max($maxNumber, (int) $matches[1]);
            }
        }

        return $maxNumber + 1;
    }
}
