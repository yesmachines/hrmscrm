<?php

namespace App\Services;

use App\Models\BenefitRequest;
use App\Models\BenefitType;
use App\Models\SalesCrm\Employee;
use DateTimeImmutable;
use DOMDocument;
use DOMElement;
use DOMXPath;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/**
 * @phpstan-type ParsedBenefitRequestRow array{
 *     row_number: int,
 *     employee_code: string,
 *     benefit_code: string,
 *     employee_id: int,
 *     benefit_type_id: int,
 *     request_no: string|null,
 *     request_date: string,
 *     relationship: string|null,
 *     remarks: string,
 *     status: string,
 *     amount: string|null,
 *     currency: string|null
 * }
 */
class BenefitRequestImportService
{
    /**
     * @var list<string>
     */
    public const HEADERS = [
        'employee_code',
        'benefit_code',
        'request_date',
        'relationship',
        'description',
        'status',
        'amount',
        'currency',
        'request_no',
    ];

    /**
     * @var list<string>
     */
    private const REQUIRED_HEADERS = [
        'employee_code',
        'benefit_code',
        'request_date',
        'relationship',
        'description',
        'status',
        'amount',
        'currency',
    ];

    /**
     * @var list<string>
     */
    private const ALLOWED_STATUSES = [
        'submitted',
        'approved',
        'rejected',
        'completed',
        'cancelled',
    ];

    private const SPREADSHEET_NAMESPACE = 'urn:schemas-microsoft-com:office:spreadsheet';

    private const MAX_ERROR_MESSAGES = 20;

    public function generateTemplateCsv(): string
    {
        $handle = fopen('php://temp', 'r+');

        if ($handle === false) {
            throw new RuntimeException('Failed to create a CSV template stream.');
        }

        try {
            $this->writeCsvRow($handle, self::HEADERS);
            $this->writeCsvRow($handle, [
                'EMP001',
                'BEN001',
                today()->toDateString(),
                '',
                'Replace with the historical benefit claim description.',
                'completed',
                '100.00',
                'AED',
                '',
            ]);

            rewind($handle);
            $csv = stream_get_contents($handle);

            if ($csv === false) {
                throw new RuntimeException('Failed to read the generated CSV template.');
            }

            return $csv;
        } finally {
            fclose($handle);
        }
    }

    public function generateTemplateExcel(): string
    {
        $rows = [
            self::HEADERS,
            [
                'EMP001',
                'BEN001',
                today()->toDateString(),
                '',
                'Replace with the historical benefit claim description.',
                'completed',
                '100.00',
                'AED',
                '',
            ],
        ];
        $xml = '<?xml version="1.0" encoding="UTF-8"?>'."\n";
        $xml .= '<?mso-application progid="Excel.Sheet"?>'."\n";
        $xml .= '<Workbook xmlns="'.self::SPREADSHEET_NAMESPACE.'"';
        $xml .= ' xmlns:o="urn:schemas-microsoft-com:office:office"';
        $xml .= ' xmlns:x="urn:schemas-microsoft-com:office:excel"';
        $xml .= ' xmlns:ss="'.self::SPREADSHEET_NAMESPACE.'">'."\n";
        $xml .= ' <Worksheet ss:Name="Benefit_Import_Template">'."\n";
        $xml .= "  <Table>\n";

        foreach ($rows as $row) {
            $xml .= "   <Row>\n";

            foreach ($row as $value) {
                $escapedValue = htmlspecialchars($value, ENT_QUOTES | ENT_XML1, 'UTF-8');
                $xml .= '    <Cell><Data ss:Type="String">'.$escapedValue.'</Data></Cell>'."\n";
            }

            $xml .= "   </Row>\n";
        }

        $xml .= "  </Table>\n";
        $xml .= " </Worksheet>\n";
        $xml .= '</Workbook>';

        return $xml;
    }

    /**
     * Import a complete CSV or Excel 2003 XML workbook without partial writes.
     *
     * @throws ValidationException
     */
    public function importFile(UploadedFile $file, int $importerId): int
    {
        $rows = match (strtolower($file->getClientOriginalExtension())) {
            'csv', 'txt' => $this->readCsv($file),
            'xls' => $this->readSpreadsheetMl($file),
            default => $this->throwImportErrors([
                'Upload a CSV file or the provided XLS template.',
            ]),
        };
        $employeesByCode = $this->employeesByCode($rows);
        $benefitCodes = $this->benefitCodesFromRows($rows);

        return DB::transaction(function () use (
            $rows,
            $employeesByCode,
            $benefitCodes,
            $importerId,
        ): int {
            $benefitTypesByCode = $this->benefitTypesByCode($benefitCodes);
            $parsedRows = [];
            $errors = [];

            foreach ($rows as $row) {
                $parsedRow = $this->parseRow(
                    $row['data'],
                    $row['row_number'],
                    $employeesByCode,
                    $benefitTypesByCode,
                    $errors,
                );

                if ($parsedRow !== null) {
                    $parsedRows[] = $parsedRow;
                }
            }

            if ($errors !== []) {
                $this->throwImportErrors($errors);
            }

            $duplicateErrors = array_merge(
                $this->findFileDuplicates($parsedRows),
                $this->findExistingDuplicates($parsedRows),
            );

            if ($duplicateErrors !== []) {
                $this->throwImportErrors($duplicateErrors);
            }

            $reservedRequestNumbers = [];

            foreach ($parsedRows as $row) {
                if ($row['request_no'] !== null) {
                    $reservedRequestNumbers[$this->normalizeRequestNumber($row['request_no'])] = true;
                }
            }

            foreach ($parsedRows as $row) {
                $requestNo = $row['request_no'] ?? $this->generateRequestNumber($reservedRequestNumbers);

                BenefitRequest::query()->create([
                    'benefit_type_id' => $row['benefit_type_id'],
                    'employee_id' => $row['employee_id'],
                    'request_no' => $requestNo,
                    'request_date' => $row['request_date'],
                    'remarks' => $row['remarks'],
                    'status' => $row['status'],
                    'amount' => $row['amount'],
                    'currency' => $row['currency'],
                    'relationship' => $row['relationship'],
                    'is_imported' => true,
                    'imported_by' => $importerId,
                ]);
            }

            return count($parsedRows);
        });
    }

    /**
     * @param  resource  $handle
     * @param  list<string>  $row
     */
    private function writeCsvRow($handle, array $row): void
    {
        if (fputcsv($handle, $row, ',', '"', '') === false) {
            throw new RuntimeException('Failed to write a row to the CSV template.');
        }
    }

    /**
     * @return list<array{row_number: int, data: array<string, string>}>
     */
    private function readCsv(UploadedFile $file): array
    {
        $path = $file->getRealPath();

        if (! is_string($path) || $path === '' || ! is_readable($path)) {
            $this->throwImportErrors(['The uploaded CSV file cannot be read.']);
        }

        $handle = fopen($path, 'r');

        if ($handle === false) {
            $this->throwImportErrors(['Failed to open the uploaded CSV file.']);
        }

        try {
            $bom = fread($handle, 3);

            if ($bom === false) {
                $this->throwImportErrors(['Failed to read the uploaded CSV file.']);
            }

            if ($bom !== "\xEF\xBB\xBF" && fseek($handle, 0) !== 0) {
                $this->throwImportErrors(['Failed to read the uploaded CSV file.']);
            }

            $header = fgetcsv($handle, null, ',', '"', '');

            if (! is_array($header)) {
                $this->throwImportErrors(['The CSV file is empty or has no header row.']);
            }

            $records = [
                [
                    'row_number' => 1,
                    'cells' => $header,
                ],
            ];
            $rowNumber = 1;

            while (($csvRow = fgetcsv($handle, null, ',', '"', '')) !== false) {
                $rowNumber++;
                $records[] = [
                    'row_number' => $rowNumber,
                    'cells' => $csvRow,
                ];
            }

        } finally {
            fclose($handle);
        }

        return $this->rowsFromRecords($records, 'CSV');
    }

    /**
     * @return list<array{row_number: int, data: array<string, string>}>
     */
    private function readSpreadsheetMl(UploadedFile $file): array
    {
        $path = $file->getRealPath();

        if (! is_string($path) || $path === '' || ! is_readable($path)) {
            $this->throwImportErrors(['The uploaded XLS file cannot be read.']);
        }

        $contents = file_get_contents($path);

        if ($contents === false) {
            $this->throwImportErrors(['Failed to read the uploaded XLS file.']);
        }

        if (stripos($contents, '<!DOCTYPE') !== false || stripos($contents, '<!ENTITY') !== false) {
            $this->throwImportErrors(['The uploaded XLS file contains unsupported XML declarations.']);
        }

        $document = new DOMDocument;
        $document->resolveExternals = false;
        $document->substituteEntities = false;
        $previousLibxmlErrorSetting = libxml_use_internal_errors(true);

        try {
            $loaded = $document->loadXML(
                $contents,
                LIBXML_NONET | LIBXML_NOBLANKS | LIBXML_NOCDATA,
            );
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previousLibxmlErrorSetting);
        }

        if (! $loaded) {
            $this->throwImportErrors([
                'The XLS file must use the provided Excel 2003 XML template format. You can also upload a CSV file.',
            ]);
        }

        $xpath = new DOMXPath($document);
        $xpath->registerNamespace('ss', self::SPREADSHEET_NAMESPACE);
        $rowNodes = $xpath->query('/ss:Workbook/ss:Worksheet[1]/ss:Table[1]/ss:Row');

        if ($rowNodes === false || $rowNodes->length === 0) {
            $this->throwImportErrors(['The XLS workbook has no rows in its first worksheet.']);
        }

        $records = [];
        $nextRowNumber = 1;

        foreach ($rowNodes as $rowNode) {
            if (! $rowNode instanceof DOMElement) {
                continue;
            }

            $rowIndexAttribute = $rowNode->getAttributeNS(self::SPREADSHEET_NAMESPACE, 'Index');
            $rowNumber = $rowIndexAttribute === ''
                ? $nextRowNumber
                : filter_var($rowIndexAttribute, FILTER_VALIDATE_INT);

            if (
                ! is_int($rowNumber)
                || $rowNumber < $nextRowNumber
                || $rowNumber > 100000
            ) {
                $this->throwImportErrors(['The XLS workbook contains an invalid row index.']);
            }

            $nextRowNumber = $rowNumber + 1;
            $cellNodes = $xpath->query('./ss:Cell', $rowNode);

            if ($cellNodes === false) {
                $this->throwImportErrors(['The XLS workbook contains an invalid row.']);
            }

            $cells = [];
            $nextColumnNumber = 1;

            foreach ($cellNodes as $cellNode) {
                if (! $cellNode instanceof DOMElement) {
                    continue;
                }

                $columnIndexAttribute = $cellNode->getAttributeNS(self::SPREADSHEET_NAMESPACE, 'Index');
                $columnNumber = $columnIndexAttribute === ''
                    ? $nextColumnNumber
                    : filter_var($columnIndexAttribute, FILTER_VALIDATE_INT);

                if (
                    ! is_int($columnNumber)
                    || $columnNumber < $nextColumnNumber
                    || $columnNumber > 100
                ) {
                    $this->throwImportErrors(['The XLS workbook contains an invalid column index.']);
                }

                while ($nextColumnNumber < $columnNumber) {
                    $cells[] = '';
                    $nextColumnNumber++;
                }

                $dataNodes = $xpath->query('./ss:Data', $cellNode);

                if ($dataNodes === false) {
                    $this->throwImportErrors(['The XLS workbook contains an invalid cell.']);
                }

                $dataNode = $dataNodes->item(0);
                $cells[] = $dataNode instanceof DOMElement
                    ? trim($dataNode->textContent)
                    : '';
                $nextColumnNumber = $columnNumber + 1;
            }

            $records[] = [
                'row_number' => $rowNumber,
                'cells' => $cells,
            ];
        }

        return $this->rowsFromRecords($records, 'XLS');
    }

    /**
     * @param  list<array{row_number: int, cells: list<string|null>}>  $records
     * @return list<array{row_number: int, data: array<string, string>}>
     */
    private function rowsFromRecords(array $records, string $format): array
    {
        if ($records === [] || $records[0]['cells'] === []) {
            $this->throwImportErrors(["The {$format} file is empty or has no header row."]);
        }

        $headers = array_map(
            fn (mixed $header): string => strtolower(trim((string) $header)),
            $records[0]['cells'],
        );
        $headerErrors = [];
        $duplicateHeaders = array_keys(array_filter(
            array_count_values($headers),
            fn (int $count): bool => $count > 1,
        ));

        if ($duplicateHeaders !== []) {
            $headerErrors[] = "Duplicate {$format} headers: ".implode(', ', $duplicateHeaders).'.';
        }

        $missingHeaders = array_values(array_diff(self::REQUIRED_HEADERS, $headers));

        if ($missingHeaders !== []) {
            $headerErrors[] = "Missing required {$format} headers: ".implode(', ', $missingHeaders).'.';
        }

        $unknownHeaders = array_values(array_diff($headers, self::HEADERS));

        if ($unknownHeaders !== []) {
            $headerErrors[] = "Unknown {$format} headers: ".implode(', ', $unknownHeaders).'.';
        }

        if ($headerErrors !== []) {
            $this->throwImportErrors($headerErrors);
        }

        $rows = [];
        $rowErrors = [];

        foreach (array_slice($records, 1) as $record) {
            $cells = $record['cells'];

            if (empty(array_filter(
                $cells,
                fn (mixed $value): bool => trim((string) $value) !== '',
            ))) {
                continue;
            }

            $extraValues = array_slice($cells, count($headers));

            if (! empty(array_filter(
                $extraValues,
                fn (mixed $value): bool => trim((string) $value) !== '',
            ))) {
                $rowErrors[] = "Row {$record['row_number']}: the row contains more values than the header.";

                continue;
            }

            $data = [];

            foreach ($headers as $index => $header) {
                $data[$header] = trim((string) ($cells[$index] ?? ''));
            }

            $rows[] = [
                'row_number' => $record['row_number'],
                'data' => $data,
            ];
        }

        if ($rows === []) {
            $rowErrors[] = "The {$format} file contains no data rows.";
        }

        if ($rowErrors !== []) {
            $this->throwImportErrors($rowErrors);
        }

        return $rows;
    }

    /**
     * @param  list<array{row_number: int, data: array<string, string>}>  $rows
     * @return array<string, list<array{id: int, organisation_id: int|null}>>
     */
    private function employeesByCode(array $rows): array
    {
        $employeeCodes = [];

        foreach ($rows as $row) {
            $employeeCode = $this->normalizeIdentifier($row['data']['employee_code'] ?? '');

            if ($employeeCode !== '') {
                $employeeCodes[$employeeCode] = $employeeCode;
            }
        }

        if ($employeeCodes === []) {
            return [];
        }

        $codes = array_values($employeeCodes);
        $placeholders = implode(',', array_fill(0, count($codes), '?'));
        $employees = Employee::query()
            ->whereRaw('UPPER(TRIM(employee_code)) IN ('.$placeholders.')', $codes)
            ->get(['id', 'employee_code', 'organisation_id']);
        $employeesByCode = [];

        foreach ($employees as $employee) {
            $employeeCode = $this->normalizeIdentifier((string) $employee->employee_code);

            $employeesByCode[$employeeCode][] = [
                'id' => $employee->id,
                'organisation_id' => $employee->organisation_id,
            ];
        }

        return $employeesByCode;
    }

    /**
     * @param  list<array{row_number: int, data: array<string, string>}>  $rows
     * @return list<string>
     */
    private function benefitCodesFromRows(array $rows): array
    {
        $benefitCodes = [];

        foreach ($rows as $row) {
            $benefitCode = $this->normalizeIdentifier($row['data']['benefit_code'] ?? '');

            if ($benefitCode !== '') {
                $benefitCodes[$benefitCode] = $benefitCode;
            }
        }

        return array_values($benefitCodes);
    }

    /**
     * @param  list<string>  $benefitCodes
     * @return array<string, BenefitType>
     */
    private function benefitTypesByCode(array $benefitCodes): array
    {
        if ($benefitCodes === []) {
            return [];
        }

        $placeholders = implode(',', array_fill(0, count($benefitCodes), '?'));
        $benefitTypes = BenefitType::query()
            ->whereRaw('UPPER(TRIM(code)) IN ('.$placeholders.')', $benefitCodes)
            ->orderBy('id')
            ->lockForUpdate()
            ->get(['id', 'code', 'organisation_id', 'applies_to', 'allowed_relationships']);
        $benefitTypesByCode = [];

        foreach ($benefitTypes as $benefitType) {
            $benefitTypesByCode[$this->normalizeIdentifier($benefitType->code)] = $benefitType;
        }

        return $benefitTypesByCode;
    }

    /**
     * @param  array<string, string>  $row
     * @param  array<string, list<array{id: int, organisation_id: int|null}>>  $employeesByCode
     * @param  array<string, BenefitType>  $benefitTypesByCode
     * @param  list<string>  $errors
     * @return array{
     *     row_number: int,
     *     employee_code: string,
     *     benefit_code: string,
     *     employee_id: int,
     *     benefit_type_id: int,
     *     request_no: string|null,
     *     request_date: string,
     *     relationship: string|null,
     *     remarks: string,
     *     status: string,
     *     amount: string|null,
     *     currency: string|null
     * }|null
     */
    private function parseRow(
        array $row,
        int $rowNumber,
        array $employeesByCode,
        array $benefitTypesByCode,
        array &$errors,
    ): ?array {
        $rowErrors = [];
        $employeeCode = trim($row['employee_code'] ?? '');
        $employee = null;

        if ($employeeCode === '') {
            $rowErrors[] = "Row {$rowNumber}: employee_code is required.";
        } else {
            $matches = $employeesByCode[$this->normalizeIdentifier($employeeCode)] ?? [];

            if (count($matches) === 0) {
                $rowErrors[] = "Row {$rowNumber}: employee_code '{$employeeCode}' was not found.";
            } elseif (count($matches) > 1) {
                $rowErrors[] = "Row {$rowNumber}: employee_code '{$employeeCode}' is ambiguous.";
            } else {
                $employee = $matches[0];
            }
        }

        $benefitCode = trim($row['benefit_code'] ?? '');
        $benefitType = null;

        if ($benefitCode === '') {
            $rowErrors[] = "Row {$rowNumber}: benefit_code is required.";
        } else {
            $benefitType = $benefitTypesByCode[$this->normalizeIdentifier($benefitCode)] ?? null;

            if ($benefitType === null) {
                $rowErrors[] = "Row {$rowNumber}: benefit_code '{$benefitCode}' was not found.";
            }
        }

        if (
            $employee !== null
            && $benefitType !== null
            && $employee['organisation_id'] !== $benefitType->organisation_id
        ) {
            $rowErrors[] = "Row {$rowNumber}: benefit_code '{$benefitCode}' does not belong to the employee's organisation.";
        }

        $requestDate = $this->validatedRequestDate(
            trim($row['request_date'] ?? ''),
            $rowNumber,
            $rowErrors,
        );

        $remarks = trim($row['description'] ?? '');

        if ($remarks === '') {
            $rowErrors[] = "Row {$rowNumber}: description is required.";
        } elseif (strlen($remarks) > 65535) {
            $rowErrors[] = "Row {$rowNumber}: description cannot exceed 65535 bytes.";
        }

        $status = strtolower(trim($row['status'] ?? ''));

        if (! in_array($status, self::ALLOWED_STATUSES, true)) {
            $rowErrors[] = "Row {$rowNumber}: status '{$status}' is invalid. Allowed: ".implode(', ', self::ALLOWED_STATUSES).'.';
        }

        $amountInput = trim($row['amount'] ?? '');
        $currencyInput = trim($row['currency'] ?? '');
        $amount = null;
        $currency = null;

        if (($amountInput === '') !== ($currencyInput === '')) {
            $rowErrors[] = "Row {$rowNumber}: amount and currency must either both be supplied or both be blank.";
        }

        if ($amountInput !== '') {
            if (! preg_match('/\A\d+(?:\.\d{1,2})?\z/', $amountInput)) {
                $rowErrors[] = "Row {$rowNumber}: amount must be a positive number with no more than two decimal places.";
            } else {
                $numericAmount = (float) $amountInput;

                if ($numericAmount <= 0 || $numericAmount > 9999999999.99) {
                    $rowErrors[] = "Row {$rowNumber}: amount must be greater than zero and no more than 9999999999.99.";
                } else {
                    $amount = number_format($numericAmount, 2, '.', '');
                }
            }

            if (! preg_match('/\A[A-Za-z]{3}\z/', $currencyInput)) {
                $rowErrors[] = "Row {$rowNumber}: currency must be a three-letter code.";
            } else {
                $currency = strtoupper($currencyInput);
            }
        }

        if (
            in_array($status, ['approved', 'completed'], true)
            && $amountInput === ''
            && $currencyInput === ''
        ) {
            $rowErrors[] = "Row {$rowNumber}: approved and completed requests require an amount and currency.";
        }

        $relationship = null;

        if ($benefitType !== null) {
            $relationship = $this->validatedRelationship(
                $benefitType,
                trim($row['relationship'] ?? ''),
                $rowNumber,
                $rowErrors,
            );
        }

        $requestNo = trim($row['request_no'] ?? '');

        if ($requestNo !== '' && mb_strlen($requestNo) > 255) {
            $rowErrors[] = "Row {$rowNumber}: request_no cannot exceed 255 characters.";
        }

        if ($rowErrors !== []) {
            array_push($errors, ...$rowErrors);

            return null;
        }

        if ($employee === null || $benefitType === null || $requestDate === null) {
            return null;
        }

        return [
            'row_number' => $rowNumber,
            'employee_code' => $employeeCode,
            'benefit_code' => $benefitCode,
            'employee_id' => $employee['id'],
            'benefit_type_id' => $benefitType->id,
            'request_no' => $requestNo === '' ? null : $requestNo,
            'request_date' => $requestDate,
            'relationship' => $relationship,
            'remarks' => $remarks,
            'status' => $status,
            'amount' => $amount,
            'currency' => $currency,
        ];
    }

    /**
     * @param  list<string>  $errors
     */
    private function validatedRequestDate(string $value, int $rowNumber, array &$errors): ?string
    {
        if ($value === '') {
            $errors[] = "Row {$rowNumber}: request_date is required in YYYY-MM-DD format.";

            return null;
        }

        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
        $dateErrors = DateTimeImmutable::getLastErrors();

        if (
            $date === false
            || $date->format('Y-m-d') !== $value
            || (
                is_array($dateErrors)
                && ($dateErrors['warning_count'] > 0 || $dateErrors['error_count'] > 0)
            )
        ) {
            $errors[] = "Row {$rowNumber}: request_date '{$value}' is invalid. Use YYYY-MM-DD.";

            return null;
        }

        $today = today()->toDateString();

        if ($date->format('Y') !== today()->format('Y') || $date->format('Y-m-d') > $today) {
            $errors[] = "Row {$rowNumber}: request_date must be within the current year and cannot be in the future.";

            return null;
        }

        return $date->format('Y-m-d');
    }

    /**
     * @param  list<string>  $errors
     */
    private function validatedRelationship(
        BenefitType $benefitType,
        string $value,
        int $rowNumber,
        array &$errors,
    ): ?string {
        if ($benefitType->applies_to === 'employee') {
            if ($value !== '') {
                $errors[] = "Row {$rowNumber}: relationship must be blank for employee benefits.";
            }

            return null;
        }

        if ($value === '') {
            $errors[] = "Row {$rowNumber}: relationship is required for dependent benefits.";

            return null;
        }

        foreach ($benefitType->allowed_relationships ?? [] as $allowedRelationship) {
            $allowedRelationship = trim($allowedRelationship);

            if (strcasecmp($allowedRelationship, $value) === 0) {
                return $allowedRelationship;
            }
        }

        $errors[] = "Row {$rowNumber}: relationship '{$value}' is not allowed for benefit '{$benefitType->code}'.";

        return null;
    }

    /**
     * @param  list<array{
     *     row_number: int,
     *     employee_code: string,
     *     benefit_code: string,
     *     employee_id: int,
     *     benefit_type_id: int,
     *     request_no: string|null,
     *     request_date: string,
     *     relationship: string|null,
     *     remarks: string,
     *     status: string,
     *     amount: string|null,
     *     currency: string|null
     * }>  $rows
     * @return list<string>
     */
    private function findFileDuplicates(array $rows): array
    {
        $claimRows = [];
        $requestNumberRows = [];

        foreach ($rows as $row) {
            $claimRows[$this->claimKey(
                $row['employee_id'],
                $row['benefit_type_id'],
                $row['relationship'],
                $row['request_date'],
            )][] = $row['row_number'];

            if ($row['request_no'] !== null) {
                $requestNumberRows[$this->normalizeRequestNumber($row['request_no'])][] = $row['row_number'];
            }
        }

        $errors = [];

        foreach ($claimRows as $duplicateRows) {
            if (count($duplicateRows) > 1) {
                $errors[] = 'Rows '.implode(', ', $duplicateRows).' contain duplicate claims for the same employee, benefit, relationship, and request date.';
            }
        }

        foreach ($requestNumberRows as $duplicateRows) {
            if (count($duplicateRows) > 1) {
                $errors[] = 'Rows '.implode(', ', $duplicateRows).' contain the same request_no.';
            }
        }

        return $errors;
    }

    /**
     * @param  list<array{
     *     row_number: int,
     *     employee_code: string,
     *     benefit_code: string,
     *     employee_id: int,
     *     benefit_type_id: int,
     *     request_no: string|null,
     *     request_date: string,
     *     relationship: string|null,
     *     remarks: string,
     *     status: string,
     *     amount: string|null,
     *     currency: string|null
     * }>  $rows
     * @return list<string>
     */
    private function findExistingDuplicates(array $rows): array
    {
        $employeeIds = array_values(array_unique(array_column($rows, 'employee_id')));
        $benefitTypeIds = array_values(array_unique(array_column($rows, 'benefit_type_id')));
        $existingRequests = BenefitRequest::query()
            ->whereIn('employee_id', $employeeIds)
            ->whereIn('benefit_type_id', $benefitTypeIds)
            ->whereBetween('request_date', [
                today()->startOfYear()->toDateString(),
                today()->endOfYear()->toDateString(),
            ])
            ->get(['employee_id', 'benefit_type_id', 'relationship', 'request_date']);
        $existingClaimKeys = [];

        foreach ($existingRequests as $existingRequest) {
            $existingClaimKeys[$this->claimKey(
                $existingRequest->employee_id,
                $existingRequest->benefit_type_id,
                $existingRequest->relationship,
                $existingRequest->request_date->toDateString(),
            )] = true;
        }

        $errors = [];

        foreach ($rows as $row) {
            if (isset($existingClaimKeys[$this->claimKey(
                $row['employee_id'],
                $row['benefit_type_id'],
                $row['relationship'],
                $row['request_date'],
            )])) {
                $errors[] = "Row {$row['row_number']} duplicates an existing benefit request.";
            }
        }

        $requestNumbers = [];

        foreach ($rows as $row) {
            if ($row['request_no'] !== null) {
                $normalizedRequestNumber = $this->normalizeRequestNumber($row['request_no']);
                $requestNumbers[$normalizedRequestNumber] = $normalizedRequestNumber;
            }
        }

        if ($requestNumbers !== []) {
            $normalizedRequestNumbers = array_values($requestNumbers);
            $placeholders = implode(',', array_fill(0, count($normalizedRequestNumbers), '?'));
            $existingRequestNumbers = BenefitRequest::query()
                ->whereRaw('LOWER(TRIM(request_no)) IN ('.$placeholders.')', $normalizedRequestNumbers)
                ->pluck('request_no')
                ->map(fn (string $requestNo): string => $this->normalizeRequestNumber($requestNo))
                ->all();
            $existingRequestNumberSet = array_fill_keys($existingRequestNumbers, true);

            foreach ($rows as $row) {
                if (
                    $row['request_no'] !== null
                    && isset($existingRequestNumberSet[$this->normalizeRequestNumber($row['request_no'])])
                ) {
                    $errors[] = "Row {$row['row_number']} uses a request_no that already exists.";
                }
            }
        }

        return $errors;
    }

    /**
     * @param  array<string, bool>  $reservedRequestNumbers
     */
    private function generateRequestNumber(array &$reservedRequestNumbers): string
    {
        for ($attempt = 0; $attempt < 5; $attempt++) {
            $requestNumber = 'BEN-'.today()->format('Y').'-'.Str::upper(Str::random(12));
            $normalizedRequestNumber = $this->normalizeRequestNumber($requestNumber);

            if (
                isset($reservedRequestNumbers[$normalizedRequestNumber])
                || BenefitRequest::query()
                    ->whereRaw('LOWER(TRIM(request_no)) = ?', [$normalizedRequestNumber])
                    ->exists()
            ) {
                continue;
            }

            $reservedRequestNumbers[$normalizedRequestNumber] = true;

            return $requestNumber;
        }

        throw new RuntimeException('Failed to generate a unique benefit request number.');
    }

    private function claimKey(
        int $employeeId,
        int $benefitTypeId,
        ?string $relationship,
        string $requestDate,
    ): string {
        return serialize([
            $employeeId,
            $benefitTypeId,
            strtolower(trim((string) $relationship)),
            $requestDate,
        ]);
    }

    private function normalizeIdentifier(string $value): string
    {
        return strtoupper(trim($value));
    }

    private function normalizeRequestNumber(string $value): string
    {
        return strtolower(trim($value));
    }

    /**
     * @param  list<string>  $errors
     */
    private function throwImportErrors(array $errors): never
    {
        $errors = array_values(array_filter($errors, fn (string $error): bool => $error !== ''));

        if ($errors === []) {
            $errors = ['The CSV file could not be imported.'];
        }

        $visibleErrors = array_slice($errors, 0, self::MAX_ERROR_MESSAGES);

        if (count($errors) > self::MAX_ERROR_MESSAGES) {
            $visibleErrors[] = (count($errors) - self::MAX_ERROR_MESSAGES).' additional errors were omitted.';
        }

        throw ValidationException::withMessages([
            'file' => implode(' ', $visibleErrors),
        ]);
    }
}
