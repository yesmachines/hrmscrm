<?php

namespace App\Services;

use App\Models\MonthlySalary;
use App\Models\SalesCrm\Employee;
use App\Support\SpreadsheetXml;
use App\Support\Xlsx;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use SimpleXMLElement;

class MonthlySalaryBulkImportService
{
    public const HEADERS = [
        'emp_num',
        'employee_name',
        'salary_month',
        'gross_salary',
        'deduction_type',
        'total_deductions',
        'net_salary',
        'remark',
    ];

    private const REQUIRED_HEADERS = ['emp_num', 'salary_month', 'gross_salary', 'net_salary'];

    private const TEMPLATE_HEADERS = [
        'EMP ID',
        'NAME',
        'MONTH',
        'GROSS SALARY',
        'DEDUCTION TYPE',
        'DEDUCTIONS',
        'NET SALARY',
        'REMARK',
    ];

    public function generateTemplateCsv(string $month): string
    {
        $handle = fopen('php://temp', 'r+');
        if ($handle === false) {
            throw new \RuntimeException('Could not create the salary import template.');
        }

        fputcsv($handle, self::TEMPLATE_HEADERS);
        fputcsv($handle, ['YOUR_EMPLOYEE_NUMBER', 'Sample Employee', $month, '5000.00', 'LOAN', '500.00', '4500.00', 'Sample monthly salary']);
        rewind($handle);
        $csv = stream_get_contents($handle);
        fclose($handle);

        if ($csv === false) {
            throw new \RuntimeException('Could not read the generated salary import template.');
        }

        return $csv;
    }

    public function generateTemplateExcel(string $month): string
    {
        return Xlsx::write('Salary_Import_Template', [
            self::TEMPLATE_HEADERS,
            ['YOUR_EMPLOYEE_NUMBER', 'Sample Employee', $month, '5000.00', 'LOAN', '500.00', '4500.00', 'Sample monthly salary'],
        ], [24, 24, 14, 16, 18, 14, 14, 30], [
            ['type' => 'list', 'range' => 'E2:E1000', 'formula' => '"'.implode(',', MonthlySalary::DEDUCTION_TYPES).'"'],
        ]);
    }

    /**
     * @return array{
     *     valid_rows: list<array<string, mixed>>,
     *     invalid_rows: list<array{row: int, employee_name: string|null, error: string, data: array<string, string>}>,
     *     total_rows: int
     * }
     */
    public function preview(UploadedFile $file, string $selectedMonth, string $currency): array
    {
        $rows = $this->readRows($file);
        if ($rows === []) {
            throw new InvalidArgumentException('The salary import file has no data rows.');
        }

        $normalized = [];
        $numbers = [];
        foreach ($rows as $index => $row) {
            $normalizedRow = [];
            foreach (self::HEADERS as $header) {
                $normalizedRow[$header] = trim((string) ($row[$header] ?? ''));
            }
            $normalized[] = ['row' => $index + 2, 'data' => $normalizedRow];
            if ($normalizedRow['emp_num'] !== '') {
                $numbers[] = $this->normalizeNumber($normalizedRow['emp_num']);
            }
        }
        $numberCounts = array_count_values($numbers);

        $employees = Employee::query()
            ->with('user:id,name')
            ->whereIn(DB::raw('LOWER(emp_num)'), array_values(array_unique($numbers)))
            ->get(['emp_num', 'user_id', 'status'])
            ->groupBy(fn (Employee $employee): string => $this->normalizeNumber($employee->emp_num));

        $validRows = [];
        $invalidRows = [];
        $existingEmployeeNumbers = array_flip(MonthlySalary::query()
            ->where('salary_month', $selectedMonth.'-01')
            ->pluck('employee_id')
            ->map(fn (string $number): string => $this->normalizeNumber($number))
            ->all());

        foreach ($normalized as $entry) {
            $row = $entry['data'];
            $line = $entry['row'];
            $error = null;
            $employeeNumber = $row['emp_num'];
            $numberKey = $this->normalizeNumber($employeeNumber);
            $employeeMatches = $employees->get($numberKey, collect());
            $employee = $employeeMatches->count() === 1 ? $employeeMatches->first() : null;
            $gross = $this->parseAmount($row['gross_salary']);
            $net = $this->parseAmount($row['net_salary']);
            $hasDeductions = $row['total_deductions'] !== '';
            $deductions = $hasDeductions ? $this->parseAmount($row['total_deductions']) : 0.0;
            $deductionType = strtoupper(trim($row['deduction_type']));

            if ($employeeNumber === '') {
                $error = 'Employee number is required.';
            } elseif ($employeeMatches->count() > 1) {
                $error = "Employee number '{$employeeNumber}' is not unique.";
            } elseif (! $employee) {
                $error = "Employee number '{$employeeNumber}' was not found.";
            } elseif ((int) $employee->status !== 1) {
                $error = "Employee '{$employeeNumber}' is inactive.";
            } elseif (($numberCounts[$numberKey] ?? 0) > 1) {
                $error = "Employee '{$employeeNumber}' appears more than once for {$selectedMonth}.";
            } elseif (! $this->isValidMonthValue($row['salary_month'])) {
                $error = "Salary month '{$row['salary_month']}' is not a valid date. Use YYYY-MM or YYYY-MM-DD.";
            } elseif (substr($row['salary_month'], 0, 7) !== $selectedMonth) {
                $error = "Salary month must match the selected month {$selectedMonth}.";
            } elseif ($gross === null || $gross <= 0) {
                $error = 'Gross salary must be a positive amount.';
            } elseif ($deductions === null || $deductions < 0) {
                $error = 'Deductions must be a non-negative amount.';
            } elseif ($net === null || $net < 0) {
                $error = 'Net salary must be a non-negative amount.';
            } elseif ($deductionType !== '' && ! in_array($deductionType, MonthlySalary::DEDUCTION_TYPES, true)) {
                $error = 'Deduction type must be one of: '.implode(', ', MonthlySalary::DEDUCTION_TYPES).'.';
            } elseif ($gross > 9999999999.99 || $deductions > 9999999999.99 || $net > 9999999999.99) {
                $error = 'Salary amounts are outside the supported range.';
            } elseif ($deductions > $gross) {
                $error = 'Deductions cannot exceed gross salary.';
            } elseif ($net > $gross) {
                $error = 'Net salary cannot exceed gross salary.';
            } elseif ($hasDeductions && round($gross - $deductions, 2) !== round($net, 2)) {
                $error = 'Net salary must equal gross salary minus deductions.';
            } elseif (isset($existingEmployeeNumbers[$numberKey])) {
                $error = "A salary record already exists for employee '{$employeeNumber}' in {$selectedMonth}.";
            }

            if ($error !== null || $employee === null || $gross === null || $deductions === null || $net === null) {
                $invalidRows[] = [
                    'row' => $line,
                    'employee_name' => $row['employee_name'] !== '' ? $row['employee_name'] : null,
                    'error' => $error ?? 'Invalid row.',
                    'data' => $row,
                ];

                continue;
            }

            $gross = round($gross, 2);
            $deductions = round($deductions, 2);
            $net = round($net, 2);
            $validRows[] = [
                'employee_id' => $employee->emp_num,
                'employee_name' => $employee->user?->name,
                'salary_month' => $selectedMonth.'-01',
                'gross_salary' => $gross,
                'deduction_type' => $deductionType !== '' ? $deductionType : null,
                'total_deductions' => $deductions,
                'net_salary' => $net,
                'currency' => $currency,
                'remark' => $row['remark'] !== '' ? $row['remark'] : null,
                'remark_visible_to_employee' => false,
            ];
        }

        return [
            'valid_rows' => $validRows,
            'invalid_rows' => $invalidRows,
            'total_rows' => count($normalized),
        ];
    }

    /**
     * @param  list<array{row: int, error: string, data: array<string, string>}>  $errors
     */
    public function errorsToCsv(array $errors): string
    {
        $handle = fopen('php://temp', 'r+');
        if ($handle === false) {
            throw new \RuntimeException('Could not create the salary import error report.');
        }

        fputcsv($handle, ['row', 'error', ...self::HEADERS]);
        foreach ($errors as $error) {
            fputcsv($handle, [
                $error['row'],
                $this->safeCsvValue($error['error']),
                ...array_map(fn (string $header): string => $this->safeCsvValue($error['data'][$header] ?? ''), self::HEADERS),
            ]);
        }
        rewind($handle);
        $csv = stream_get_contents($handle);
        fclose($handle);

        if ($csv === false) {
            throw new \RuntimeException('Could not read the salary import error report.');
        }

        return $csv;
    }

    /**
     * @return list<array<string, string>>
     */
    private function readRows(UploadedFile $file): array
    {
        $extension = strtolower($file->getClientOriginalExtension());
        if ($extension === 'xlsx') {
            return $this->readXlsx($file);
        }

        if ($extension === 'xls') {
            return $this->readSpreadsheetXml($file);
        }

        $handle = fopen($file->getRealPath(), 'r');
        if ($handle === false) {
            throw new InvalidArgumentException('The uploaded salary file could not be opened.');
        }

        $headers = fgetcsv($handle);
        if ($headers === false) {
            fclose($handle);
            throw new InvalidArgumentException('The salary import file is empty.');
        }
        $headers[0] = preg_replace('/^\xEF\xBB\xBF/', '', (string) $headers[0]) ?? (string) $headers[0];
        $headers = array_map($this->normalizeHeader(...), $headers);
        if (! $this->hasRequiredHeaders($headers)) {
            fclose($handle);
            throw new InvalidArgumentException('Use the template columns: '.implode(', ', self::TEMPLATE_HEADERS).'.');
        }

        $rows = [];
        while (($values = fgetcsv($handle)) !== false) {
            if (array_filter($values, fn ($value): bool => trim((string) $value) !== '') === []) {
                continue;
            }
            $record = [];
            foreach ($headers as $index => $header) {
                $record[$header] = trim((string) ($values[$index] ?? ''));
            }
            $rows[] = $record;
        }
        fclose($handle);

        return $rows;
    }

    /**
     * @return list<array<string, string>>
     */
    private function readXlsx(UploadedFile $file): array
    {
        $rows = Xlsx::read((string) $file->getRealPath());
        if (count($rows) < 2) {
            throw new InvalidArgumentException('The Excel salary file has no data rows.');
        }

        $headers = array_map($this->normalizeHeader(...), $rows[0]['cells']);
        if (! $this->hasRequiredHeaders($headers)) {
            throw new InvalidArgumentException('Use the template columns: '.implode(', ', self::TEMPLATE_HEADERS).'.');
        }

        $parsed = [];
        foreach (array_slice($rows, 1) as $row) {
            $values = array_map('trim', $row['cells']);
            if (array_filter($values, fn (string $value): bool => $value !== '') === []) {
                continue;
            }
            $record = [];
            foreach ($headers as $index => $header) {
                $record[$header] = $values[$index] ?? '';
            }
            $parsed[] = $record;
        }

        return $parsed;
    }

    /**
     * @return list<array<string, string>>
     */
    private function readSpreadsheetXml(UploadedFile $file): array
    {
        $contents = file_get_contents($file->getRealPath());
        if ($contents !== false && str_starts_with($contents, "\xD0\xCF\x11\xE0")) {
            throw new InvalidArgumentException('Binary .xls files are not supported. Save the sheet as CSV, or fill in the downloaded Excel template, and upload again.');
        }

        if ($contents === false || str_contains(strtoupper($contents), '<!DOCTYPE') || str_contains(strtoupper($contents), '<!ENTITY')) {
            throw new InvalidArgumentException('The Excel file is invalid or contains unsupported XML declarations.');
        }

        $xml = simplexml_load_string($contents, SimpleXMLElement::class, LIBXML_NONET | LIBXML_NOCDATA);
        if (! $xml) {
            throw new InvalidArgumentException('The Excel file must be the downloaded template (Excel XML spreadsheet). Otherwise save the sheet as CSV and upload that.');
        }

        $xml->registerXPathNamespace('ss', 'urn:schemas-microsoft-com:office:spreadsheet');
        $rows = $xml->xpath('//ss:Worksheet/ss:Table/ss:Row') ?: [];
        if (count($rows) < 2) {
            throw new InvalidArgumentException('The Excel salary file has no data rows.');
        }

        $headers = array_map($this->normalizeHeader(...), SpreadsheetXml::rowValues($rows[0]));
        if (! $this->hasRequiredHeaders($headers)) {
            throw new InvalidArgumentException('Use the template columns: '.implode(', ', self::TEMPLATE_HEADERS).'.');
        }

        $parsed = [];
        foreach (array_slice($rows, 1) as $row) {
            $values = array_map('trim', SpreadsheetXml::rowValues($row));
            if (array_filter($values, fn (string $value): bool => $value !== '') === []) {
                continue;
            }
            $record = [];
            foreach ($headers as $index => $header) {
                $record[$header] = $values[$index] ?? '';
            }
            $parsed[] = $record;
        }

        return $parsed;
    }

    private function normalizeHeader(?string $header): string
    {
        $header = trim(preg_replace('/[^a-z0-9]+/', '_', strtolower(trim($header ?? ''))) ?? '', '_');

        return match ($header) {
            'emp_id', 'employee_id', 'employee_number', 'employee_no' => 'emp_num',
            'name' => 'employee_name',
            'month' => 'salary_month',
            'gross_salary_aed' => 'gross_salary',
            'deductions', 'deductions_aed', 'deduction_amount', 'deduction_amount_aed' => 'total_deductions',
            'net_salary_aed' => 'net_salary',
            default => $header,
        };
    }

    /**
     * @param  list<string>  $headers
     */
    private function hasRequiredHeaders(array $headers): bool
    {
        return array_diff(self::REQUIRED_HEADERS, $headers) === [];
    }

    private function normalizeNumber(string $number): string
    {
        return mb_strtolower(trim($number));
    }

    /**
     * Accepts plain numbers and thousands-grouped numbers such as "5,000.00" or "5 000".
     * Anything else (including comma decimals) returns null.
     */
    private function parseAmount(string $value): ?float
    {
        $value = preg_replace('/[\s\x{00A0}]+/u', '', $value) ?? '';
        if (preg_match('/^\d{1,3}(,\d{3})+(\.\d+)?$/', $value) === 1) {
            $value = str_replace(',', '', $value);
        }

        if ($value === '' || ! is_numeric($value) || ! is_finite((float) $value)) {
            return null;
        }

        return (float) $value;
    }

    private function isValidMonthValue(string $value): bool
    {
        if (preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $value) === 1) {
            return true;
        }

        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) !== 1) {
            return false;
        }

        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $value);

        return $date !== false && $date->format('Y-m-d') === $value;
    }

    private function safeCsvValue(string $value): string
    {
        return preg_match('/^[\t\r ]*[=+@-]/', $value) === 1 ? "'".$value : $value;
    }
}
