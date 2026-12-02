<?php

namespace App\Services;

use App\Models\MonthlySalary;
use App\Models\SalesCrm\Employee;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use SimpleXMLElement;

class MonthlySalaryBulkImportService
{
    public const HEADERS = [
        'employee_code',
        'salary_month',
        'gross_salary',
        'net_salary',
        'remark',
    ];

    public function generateTemplateCsv(string $month): string
    {
        $handle = fopen('php://temp', 'r+');
        if ($handle === false) {
            throw new \RuntimeException('Could not create the salary import template.');
        }

        fputcsv($handle, self::HEADERS);
        fputcsv($handle, ['EMP001', $month, '5000.00', '4500.00', 'Sample monthly salary']);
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
        $rows = [
            self::HEADERS,
            ['EMP001', $month, '5000.00', '4500.00', 'Sample monthly salary'],
        ];
        $xml = '<?xml version="1.0" encoding="UTF-8"?>'."\n";
        $xml .= '<?mso-application progid="Excel.Sheet"?>'."\n";
        $xml .= '<Workbook xmlns="urn:schemas-microsoft-com:office:spreadsheet" xmlns:ss="urn:schemas-microsoft-com:office:spreadsheet"><Worksheet ss:Name="Salary Import"><Table>';

        foreach ($rows as $row) {
            $xml .= '<Row>';
            foreach ($row as $value) {
                $xml .= '<Cell><Data ss:Type="String">'.htmlspecialchars((string) $value, ENT_XML1, 'UTF-8').'</Data></Cell>';
            }
            $xml .= '</Row>';
        }

        return $xml.'</Table></Worksheet></Workbook>';
    }

    /**
     * @return array{
     *     valid_rows: list<array<string, mixed>>,
     *     invalid_rows: list<array{row: int, error: string, data: array<string, string>}>,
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
        $codes = [];
        foreach ($rows as $index => $row) {
            $normalizedRow = [];
            foreach (self::HEADERS as $header) {
                $normalizedRow[$header] = trim((string) ($row[$header] ?? ''));
            }
            $normalized[] = ['row' => $index + 2, 'data' => $normalizedRow];
            if ($normalizedRow['employee_code'] !== '') {
                $codes[] = $this->normalizedCode($normalizedRow['employee_code']);
            }
        }
        $codeCounts = array_count_values($codes);

        $employees = Employee::query()
            ->with('user:id,name')
            ->whereIn(DB::raw('LOWER(employee_code)'), array_values(array_unique($codes)))
            ->get(['employee_code', 'user_id', 'status'])
            ->groupBy(fn (Employee $employee): string => $this->normalizedCode((string) $employee->employee_code));

        $validRows = [];
        $invalidRows = [];
        $existingEmployeeCodes = array_flip(MonthlySalary::query()
            ->where('salary_month', $selectedMonth.'-01')
            ->pluck('employee_id')
            ->map(fn (string $code): string => $this->normalizedCode($code))
            ->all());

        foreach ($normalized as $entry) {
            $row = $entry['data'];
            $line = $entry['row'];
            $error = null;
            $employeeCode = $row['employee_code'];
            $codeKey = $this->normalizedCode($employeeCode);
            $employeeMatches = $employees->get($codeKey, collect());
            $employee = $employeeMatches->count() === 1 ? $employeeMatches->first() : null;
            $gross = $this->parseAmount($row['gross_salary']);
            $net = $this->parseAmount($row['net_salary']);

            if ($employeeCode === '') {
                $error = 'Employee code is required.';
            } elseif ($employeeMatches->count() > 1) {
                $error = "Employee code '{$employeeCode}' is not unique.";
            } elseif (! $employee) {
                $error = "Employee code '{$employeeCode}' was not found.";
            } elseif ((int) $employee->status !== 1) {
                $error = "Employee '{$employeeCode}' is inactive.";
            } elseif (($codeCounts[$codeKey] ?? 0) > 1) {
                $error = "Employee '{$employeeCode}' appears more than once for {$selectedMonth}.";
            } elseif (! $this->isValidMonthValue($row['salary_month'])) {
                $error = "Salary month '{$row['salary_month']}' is not a valid date. Use YYYY-MM or YYYY-MM-DD.";
            } elseif (substr($row['salary_month'], 0, 7) !== $selectedMonth) {
                $error = "Salary month must match the selected month {$selectedMonth}.";
            } elseif ($gross === null || $gross <= 0) {
                $error = 'Gross salary must be a positive amount.';
            } elseif ($net === null || $net < 0) {
                $error = 'Net salary must be a non-negative amount.';
            } elseif ($gross > 9999999999.99 || $net > 9999999999.99) {
                $error = 'Salary amounts are outside the supported range.';
            } elseif ($net > $gross) {
                $error = 'Net salary cannot exceed gross salary.';
            } elseif (isset($existingEmployeeCodes[$codeKey])) {
                $error = "A salary record already exists for employee '{$employeeCode}' in {$selectedMonth}.";
            }

            if ($error !== null || $employee === null || $gross === null || $net === null) {
                $invalidRows[] = ['row' => $line, 'error' => $error ?? 'Invalid row.', 'data' => $row];

                continue;
            }

            $gross = round($gross, 2);
            $net = round($net, 2);
            $validRows[] = [
                'employee_id' => (string) $employee->employee_code,
                'employee_code' => (string) $employee->employee_code,
                'employee_name' => $employee->user?->name,
                'salary_month' => $selectedMonth.'-01',
                'gross_salary' => $gross,
                'total_deductions' => round($gross - $net, 2),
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
            throw new InvalidArgumentException('.xlsx files are not supported. Save the sheet as CSV, or fill in the downloaded Excel template (.xls), and upload again.');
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
        $headers = array_map(fn ($header): string => strtolower(trim((string) $header)), $headers);
        $missing = array_diff(self::HEADERS, $headers);
        if ($missing !== []) {
            fclose($handle);
            throw new InvalidArgumentException('Missing required columns: '.implode(', ', $missing).'.');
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

        $headers = array_map(fn (string $header): string => strtolower(trim($header)), $this->spreadsheetRowValues($rows[0]));
        $missing = array_diff(self::HEADERS, $headers);
        if ($missing !== []) {
            throw new InvalidArgumentException('Missing required columns: '.implode(', ', $missing).'.');
        }

        $parsed = [];
        foreach (array_slice($rows, 1) as $row) {
            $values = array_map('trim', $this->spreadsheetRowValues($row));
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
     * Cell values by zero-based column position, honouring ss:Index (skipped empty cells)
     * and ss:MergeAcross (merged cells).
     *
     * @return array<int, string>
     */
    private function spreadsheetRowValues(SimpleXMLElement $row): array
    {
        $values = [];
        $position = 0;
        foreach ($row->xpath('ss:Cell') ?: [] as $cell) {
            $attributes = $cell->attributes('urn:schemas-microsoft-com:office:spreadsheet');
            if (isset($attributes['Index'])) {
                $position = max(0, (int) $attributes['Index'] - 1);
            }

            $values[$position] = $this->spreadsheetCellValue($cell);
            $position += 1 + (isset($attributes['MergeAcross']) ? (int) $attributes['MergeAcross'] : 0);
        }

        return $values;
    }

    private function spreadsheetCellValue(SimpleXMLElement $cell): string
    {
        $data = $cell->xpath('ss:Data') ?: [];

        return isset($data[0]) ? (string) $data[0] : '';
    }

    private function normalizedCode(string $code): string
    {
        return mb_strtolower(trim($code));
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
