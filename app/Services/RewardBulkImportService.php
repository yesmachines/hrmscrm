<?php

namespace App\Services;

use App\Models\Reward;
use App\Models\RewardCategory;
use App\Models\SalesCrm\Employee;
use App\Support\SalesCrmRoles;
use App\Support\SpreadsheetXml;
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
     * Generate sample Excel spreadsheet (.xls / SpreadsheetML) template.
     */
    public function generateTemplateExcel(): string
    {
        return $this->rewardWorkbook(null);
    }

    /**
     * Generate the rewards export sheet (SpreadsheetML .xls).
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
        $widths = [70, 160, 90, 180, 80, 150, 170, 130, 90];

        $xml = '<?xml version="1.0" encoding="UTF-8"?>'."\n";
        $xml .= '<?mso-application progid="Excel.Sheet"?>'."\n";
        $xml .= '<Workbook xmlns="urn:schemas-microsoft-com:office:spreadsheet"'
            .' xmlns:o="urn:schemas-microsoft-com:office:office"'
            .' xmlns:x="urn:schemas-microsoft-com:office:excel"'
            .' xmlns:ss="urn:schemas-microsoft-com:office:spreadsheet">';
        $xml .= '<Styles><Style ss:ID="EmployeeId"><NumberFormat ss:Format="0"/></Style><Style ss:ID="HeaderStyle"><Font ss:Bold="1" ss:Color="#FFFFFF"/>'
            .'<Interior ss:Color="#1F4E79" ss:Pattern="Solid"/>'
            .'<Alignment ss:Horizontal="Center" ss:Vertical="Center"/></Style></Styles>';
        $xml .= '<Worksheet ss:Name="'.($rewards === null ? 'Reward_Import_Template' : 'Rewards').'"><Table>';

        foreach ($widths as $index => $width) {
            $xml .= '<Column ss:Width="'.$width.'"'.($index === 0 ? ' ss:StyleID="EmployeeId"' : '').'/>';
        }

        $xml .= '<Row ss:Height="22">';
        foreach ($headers as $header) {
            $xml .= '<Cell ss:StyleID="HeaderStyle"><Data ss:Type="String">'.htmlspecialchars($header, ENT_XML1, 'UTF-8').'</Data></Cell>';
        }
        $xml .= '</Row>';

        if ($rewards === null) {
            foreach ($deductions as $deduction) {
                $xml .= '<Row>'.str_repeat('<Cell/>', 6).'<Cell><Data ss:Type="String">'.$deduction.'</Data></Cell></Row>';
            }
        }

        foreach ($rewards ?? [] as $reward) {
            $cells = [
                ['Number', (string) $reward->submitted_by],
                ['String', (string) ($reward->employee?->user?->name ?? '')],
                ['String', $reward->submitted_date?->format('F Y') ?? ''],
                ['String', (string) ($reward->category?->reward_name ?? '')],
                ['Number', (string) $reward->amount],
                ['String', ''],
                ['String', ''],
                ['String', ''],
                ['String', ucfirst((string) $reward->status)],
            ];

            $xml .= '<Row>';
            foreach ($cells as [$type, $value]) {
                $xml .= '<Cell><Data ss:Type="'.$type.'">'.htmlspecialchars($value, ENT_XML1, 'UTF-8').'</Data></Cell>';
            }
            $xml .= '</Row>';
        }

        $xml .= '</Table>';
        $xml .= '<DataValidation xmlns="urn:schemas-microsoft-com:office:excel"><Range>R2C1:R65536C1</Range>'
            .'<Type>Whole</Type><Qualifier>Greater</Qualifier><Value>0</Value><ErrorStyle>Stop</ErrorStyle></DataValidation>';
        $xml .= '<DataValidation xmlns="urn:schemas-microsoft-com:office:excel"><Range>R2C7:R1000C7</Range>'
            .'<Type>List</Type><Value>"'.implode(',', $deductions).'"</Value></DataValidation>';

        return $xml.'</Worksheet></Workbook>';
    }

    public function importExcel(UploadedFile $file, Authenticatable $uploader): array
    {
        $contents = file_get_contents($file->getRealPath());
        if ($contents === false || str_contains(strtoupper($contents), '<!DOCTYPE') || str_contains(strtoupper($contents), '<!ENTITY')) {
            throw new \InvalidArgumentException('Invalid Excel XML spreadsheet.');
        }

        $previous = libxml_use_internal_errors(true);
        try {
            $workbook = simplexml_load_string($contents, \SimpleXMLElement::class, LIBXML_NONET | LIBXML_NOCDATA);
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
        if ($workbook === false) {
            throw new \InvalidArgumentException('Use the downloaded template and save it as an XML Spreadsheet 2003 (.xls). Binary .xls and .xlsx files are not supported.');
        }

        $workbook->registerXPathNamespace('ss', SpreadsheetXml::NAMESPACE_URI);
        $rows = $workbook->xpath('/ss:Workbook/ss:Worksheet[1]/ss:Table/ss:Row') ?: [];
        $headers = ['EMP ID', 'NAME', 'MONTH', 'TYPE/CATEGORY', 'AMOUNT', 'PENDING DUES (IF ANY)', 'DEDUCTION TYPE', 'DEDUCTION AMOUNT', 'STATUS'];
        if (! isset($rows[0]) || array_values(SpreadsheetXml::rowValues($rows[0])) !== $headers) {
            throw new \InvalidArgumentException('The Excel file must contain the columns from the downloaded rewards template.');
        }

        $stream = tmpfile();
        if ($stream === false) {
            throw new \RuntimeException('Unable to prepare the Excel import.');
        }

        try {
            fputcsv($stream, self::HEADERS);
            $dataRows = 0;
            foreach (array_slice($rows, 1) as $index => $row) {
                $values = SpreadsheetXml::rowValues($row);
                $values = array_replace(array_fill(0, 9, ''), array_map('trim', $values));
                if (count(array_filter($values, fn ($value) => $value !== '')) === 0) {
                    continue;
                }
                if ($values[0] === '' && count(array_filter($values, fn ($value) => $value !== '')) === 1 && in_array($values[6], ['LRF', 'GIRAF RENT', 'EXTRA TELEPHONE CHARGE', 'LOAN AMOUNT'], true)) {
                    continue;
                }
                $rowNumber = $index + 2;
                if ($values[5] !== '' || $values[6] !== '' || $values[7] !== '') {
                    throw new \InvalidArgumentException("Row {$rowNumber}: Pending dues and deductions are not supported for rewards; leave these columns empty.");
                }
                if (! ctype_digit($values[0]) || (int) $values[0] < 1) {
                    throw new \InvalidArgumentException("Row {$rowNumber}: EMP ID must be a positive numeric employee ID.");
                }
                $employee = Employee::query()->find((int) $values[0]);
                if (! $employee || ! $employee->emp_num) {
                    throw new \InvalidArgumentException("Row {$rowNumber}: Employee ID '{$values[0]}' not found.");
                }
                if ($values[2] !== '') {
                    try {
                        $date = Carbon::parse($values[2])->toDateString();
                    } catch (\Throwable) {
                        throw new \InvalidArgumentException("Row {$rowNumber}: Invalid month '{$values[2]}'. Use YYYY-MM.");
                    }
                } else {
                    $date = now()->toDateString();
                }
                fputcsv($stream, [$employee->emp_num, $values[3], $values[4], 'AED', $date, $values[8] ?: 'pending', 'Imported reward: '.$values[3], '']);
                $dataRows++;
            }
            if ($dataRows === 0) {
                throw new \InvalidArgumentException('The Excel file has no reward rows to import.');
            }
            fflush($stream);

            return $this->importCsv(stream_get_meta_data($stream)['uri'], $uploader);
        } finally {
            fclose($stream);
        }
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
    public function importCsv(UploadedFile|string $file, Authenticatable $uploader): array
    {
        $filePath = $file instanceof UploadedFile ? $file->getRealPath() : $file;

        if (! file_exists($filePath) || ! is_readable($filePath)) {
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

                $validationResult = $this->validateAndResolveRow($rowData, $categories, $isFinanceOrAdmin, $rowNumber);

                if (! $validationResult['valid']) {
                    $failedCount++;
                    $errors[] = [
                        'row' => $rowNumber,
                        'error' => $validationResult['error'],
                        'data' => $rowData,
                    ];

                    continue;
                }

                /** @var array $parsed */
                $parsed = $validationResult['data'];

                // Generate unique claim_no
                $claimNo = 'REW-'.str_pad((string) (Reward::max('id') + 1 + $importedCount), 5, '0', STR_PAD_LEFT);

                /** @var Reward $reward */
                $reward = Reward::create([
                    'claim_no' => $claimNo,
                    'submitted_by' => $parsed['employee_id'],
                    'category_id' => $parsed['category_id'],
                    'amount' => $parsed['amount'],
                    'currency' => $parsed['currency'],
                    'status' => $parsed['status'],
                    'submitted_date' => $parsed['submitted_date'],
                    'description' => $parsed['description'],
                ]);

                // Create initial audit status entry
                $auditComment = ! empty($parsed['comments'])
                    ? $parsed['comments']
                    : "Bulk imported with status '{$parsed['status']}' by {$uploader->name}";

                $reward->approvalStatuses()->create([
                    'done_by' => $uploader->id,
                    'done_on' => now(),
                    'comments' => $auditComment,
                    'status' => $parsed['status'],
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
        int $rowNumber
    ): array {
        $identifier = $row['employee_identifier'] ?? '';
        if (empty($identifier)) {
            return ['valid' => false, 'error' => "Row {$rowNumber}: Employee identifier is missing."];
        }

        // Find employee by emp_num or user email
        $employee = Employee::query()
            ->with('user:id,name,email')
            ->where(function ($q) use ($identifier) {
                $q->where('emp_num', $identifier)
                    ->orWhereHas('user', function ($uq) use ($identifier) {
                        $uq->where('email', $identifier);
                    });
            })
            ->first();

        if (! $employee) {
            return ['valid' => false, 'error' => "Row {$rowNumber}: Employee '{$identifier}' not found in the system."];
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
}
