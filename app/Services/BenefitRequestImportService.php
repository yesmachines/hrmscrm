<?php

namespace App\Services;

use App\Models\BenefitRequest;
use App\Models\BenefitType;
use App\Models\Organisation;
use App\Models\SalesCrm\Employee;
use App\Support\BenefitRequestStatus;
use App\Support\Xlsx;
use DateTimeImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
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
 *     status_label: string|null,
 *     paid_on: string|null,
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
    public const EXCEL_HEADERS = [
        'employee_code',
        'benefit_code',
        'request_date',
        'relationship',
        'Category',
        'description',
        'status',
        'amount',
        'currency',
        'request_no',
        'paid on',
    ];

    /**
     * @var list<string>
     */
    private const OPTIONAL_HEADERS = [
        'employee_name',
        'category',
        'paid_on',
    ];

    /**
     * Legacy import labels that are stored as paid requests.
     *
     * @var array<string, string>
     */
    private const STATUS_ALIASES = [
        'completed' => BenefitRequestStatus::Paid->value,
        'adjusted' => BenefitRequestStatus::Paid->value,
        'adjusted against pending dues' => BenefitRequestStatus::Paid->value,
    ];

    /**
     * @var list<string>
     */
    private const REQUIRED_HEADERS = [
        'employee_code',
        'request_date',
        'relationship',
        'description',
        'status',
        'amount',
        'currency',
    ];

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
                BenefitRequestStatus::Paid->value,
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
            self::EXCEL_HEADERS,
            [
                'EMP001',
                '',
                today()->format('d-m-Y'),
                '',
                'Replace with the benefit type name',
                'Replace with the historical benefit claim description.',
                'PAID',
                '100.00',
                'AED',
                '',
                today()->format('d-m-Y'),
            ],
        ];

        return Xlsx::write('Benefit_Import_Template', $rows, [16, 16, 14, 16, 30, 50, 12, 12, 10, 14, 14]);
    }

    /**
     * Import a complete CSV or .xlsx workbook without partial writes.
     *
     * @throws ValidationException
     */
    public function importFile(UploadedFile $file, int $importerId, ?int $organisationId = null, bool $benefitTypeInDescription = false, bool $birthdayVoucher = false): int
    {
        $rows = match (strtolower($file->getClientOriginalExtension())) {
            'csv', 'txt' => $this->readCsv($file),
            'xlsx' => $this->readXlsx($file, $benefitTypeInDescription, $birthdayVoucher),
            default => $this->throwImportErrors([
                'Upload a CSV file or the provided XLSX template.',
            ]),
        };
        $employeesByCode = $this->employeesByCode($rows, $organisationId);
        $benefitCodes = $this->benefitCodesFromRows($rows);
        $benefitNameColumn = $benefitTypeInDescription && ! $birthdayVoucher ? 'description' : 'category';
        $benefitNames = $this->benefitNamesFromRows($rows, $benefitNameColumn);

        return DB::transaction(function () use (
            $rows,
            $employeesByCode,
            $benefitCodes,
            $benefitNames,
            $benefitNameColumn,
            $importerId,
            $organisationId,
            $birthdayVoucher,
        ): int {
            $benefitTypesByCode = $this->benefitTypesByCode($benefitCodes, $organisationId);
            $benefitTypesByName = $this->benefitTypesByName($benefitNames, $organisationId);
            $parsedRows = [];
            $errors = [];

            foreach ($rows as $row) {
                $parsedRow = $this->parseRow(
                    $row['data'],
                    $row['row_number'],
                    $employeesByCode,
                    $benefitTypesByCode,
                    $benefitTypesByName,
                    $benefitNameColumn,
                    $birthdayVoucher,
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
            $prefixesByOrganisation = [];

            foreach ($parsedRows as $row) {
                if ($row['request_no'] !== null) {
                    $reservedRequestNumbers[$this->normalizeRequestNumber($row['request_no'])] = true;
                }
            }

            foreach ($parsedRows as $row) {
                $rowOrganisationId = $organisationId ?? $row['employee_organisation_id'];
                $prefixKey = $rowOrganisationId ?? 0;
                $requestNumberPrefix = $prefixesByOrganisation[$prefixKey] ??= $this->requestNumberPrefix($rowOrganisationId);
                $requestNo = $row['request_no'] ?? $this->generateRequestNumber($reservedRequestNumbers, $requestNumberPrefix);

                $benefitRequest = BenefitRequest::query()->create([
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

                if ($row['status_label'] !== null || $row['paid_on'] !== null) {
                    $benefitRequest->approvalStatuses()->create([
                        'done_by' => $importerId,
                        'done_on' => ($row['paid_on'] ?? $row['request_date']).' 00:00:00',
                        'comments' => 'Imported status: '.($row['status_label'] ?? strtoupper($row['status'])).'.',
                        'status' => $row['status'] === BenefitRequestStatus::Paid->value && $row['paid_on'] !== null
                            ? BenefitRequestStatus::Paid->value
                            : BenefitRequestStatus::Approved->value,
                    ]);
                }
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
    private function readXlsx(UploadedFile $file, bool $benefitTypeInDescription, bool $birthdayVoucher): array
    {
        try {
            $records = Xlsx::read((string) $file->getRealPath());
        } catch (InvalidArgumentException $exception) {
            $this->throwImportErrors([$exception->getMessage()]);
        }

        if ($birthdayVoucher) {
            $records = $this->birthdayVoucherRecords($records);
        }

        return $this->rowsFromRecords($records, 'XLSX', $benefitTypeInDescription);
    }

    /**
     * @param  list<array{row_number: int, cells: list<string>}>  $records
     * @return list<array{row_number: int, cells: list<string>}>
     */
    private function birthdayVoucherRecords(array $records): array
    {
        $headers = array_map(
            fn (string $header): string => preg_replace('/\s+/', ' ', $this->normalizeIdentifier($header)) ?? '',
            $records[0]['cells'] ?? [],
        );
        $columns = [];

        foreach (['ID CARD NO', 'MONTH BIRTHDAY VOUCHER RECEIVED', 'BIRTHDAY BENEFIT'] as $requiredHeader) {
            $matches = array_keys($headers, $requiredHeader, true);
            if (count($matches) !== 1) {
                $this->throwImportErrors(["The birthday voucher workbook must contain exactly one '{$requiredHeader}' column."]);
            }
            $columns[] = $matches[0];
        }

        [$employeeColumn, $dateColumn, $amountColumn] = $columns;
        $mappedRecords = [[
            'row_number' => 1,
            'cells' => ['employee_code', 'request_date', 'relationship', 'category', 'description', 'status', 'amount', 'currency', 'paid_on'],
        ]];

        foreach (array_slice($records, 1) as $record) {
            $employee = trim($record['cells'][$employeeColumn] ?? '');
            $voucherDate = trim($record['cells'][$dateColumn] ?? '');
            $amount = trim($record['cells'][$amountColumn] ?? '');
            if ($employee === '' && $voucherDate === '' && $amount === '') {
                continue;
            }

            if (preg_match('/\A(\d{1,2})-([A-Za-z]{3})\z/', $voucherDate, $dateParts) === 1) {
                $dateWithYear = str_pad($dateParts[1], 2, '0', STR_PAD_LEFT).'-'.$dateParts[2].'-'.today()->format('Y');
                $date = DateTimeImmutable::createFromFormat('!d-M-Y', $dateWithYear);
                if ($date !== false && strcasecmp($date->format('d-M-Y'), $dateWithYear) === 0) {
                    $voucherDate = $date->format('Y-m-d');
                }
            }

            $currency = 'AED';
            if (preg_match('/\A(\d+(?:\.\d{1,2})?)\s*([A-Za-z]{3})\z/', $amount, $amountParts) === 1) {
                [, $amount, $currency] = $amountParts;
            }

            $mappedRecords[] = [
                'row_number' => $record['row_number'],
                'cells' => [$employee, $voucherDate, '', 'Birthday Voucher', 'Birthday Voucher', 'paid', $amount, $currency, $voucherDate],
            ];
        }

        return $mappedRecords;
    }

    /**
     * @param  list<array{row_number: int, cells: list<string|null>}>  $records
     * @return list<array{row_number: int, data: array<string, string>}>
     */
    private function rowsFromRecords(array $records, string $format, bool $allowMissingRelationship = false): array
    {
        if ($records === [] || $records[0]['cells'] === []) {
            $this->throwImportErrors(["The {$format} file is empty or has no header row."]);
        }

        $headers = array_map(
            fn (mixed $header): string => preg_replace('/\s+/', '_', strtolower(trim((string) $header))) ?? '',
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

        if ($allowMissingRelationship) {
            $missingHeaders = array_values(array_diff($missingHeaders, ['relationship']));
        }

        if ($missingHeaders !== []) {
            $headerErrors[] = "Missing required {$format} headers: ".implode(', ', $missingHeaders).'.';
        }

        if (! in_array('benefit_code', $headers, true) && ! in_array('category', $headers, true)) {
            $headerErrors[] = "The {$format} file needs a benefit_code or Category column.";
        }

        $unknownHeaders = array_values(array_diff($headers, self::HEADERS, self::OPTIONAL_HEADERS));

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
    private function employeesByCode(array $rows, ?int $organisationId): array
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
            ->when($organisationId !== null, fn ($query) => $query->where('organisation_id', $organisationId))
            ->where(function ($query) use ($placeholders, $codes): void {
                $query->whereRaw('UPPER(TRIM(employee_code)) IN ('.$placeholders.')', $codes)
                    ->orWhereRaw('UPPER(TRIM(emp_num)) IN ('.$placeholders.')', $codes);
            })
            ->get(['id', 'employee_code', 'emp_num', 'organisation_id']);
        $employeesByCode = [];

        foreach ($employees as $employee) {
            $employeeIdentifiers = array_unique([
                $this->normalizeIdentifier((string) $employee->employee_code),
                $this->normalizeIdentifier((string) $employee->emp_num),
            ]);

            foreach ($employeeIdentifiers as $employeeIdentifier) {
                if ($employeeIdentifier !== '' && isset($employeeCodes[$employeeIdentifier])) {
                    $employeesByCode[$employeeIdentifier][] = [
                        'id' => $employee->id,
                        'organisation_id' => $employee->organisation_id,
                    ];
                }
            }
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
     * @param  list<array{row_number: int, data: array<string, string>}>  $rows
     * @return list<string>
     */
    private function benefitNamesFromRows(array $rows, string $benefitNameColumn): array
    {
        $benefitNames = [];

        foreach ($rows as $row) {
            $benefitName = $this->normalizeIdentifier($row['data'][$benefitNameColumn] ?? '');

            if ($benefitName !== '' && trim($row['data']['benefit_code'] ?? '') === '') {
                $benefitNames[$benefitName] = $benefitName;
            }
        }

        return array_values($benefitNames);
    }

    /**
     * @param  list<string>  $benefitNames
     * @return array<string, BenefitType>
     */
    private function benefitTypesByName(array $benefitNames, ?int $organisationId): array
    {
        if ($benefitNames === []) {
            return [];
        }

        $placeholders = implode(',', array_fill(0, count($benefitNames), '?'));
        $benefitTypes = BenefitType::query()
            ->whereRaw('UPPER(TRIM(name)) IN ('.$placeholders.')', $benefitNames)
            ->when($organisationId !== null, fn ($query) => $query->where('organisation_id', $organisationId))
            ->orderBy('id')
            ->lockForUpdate()
            ->get(['id', 'name', 'code', 'organisation_id', 'applies_to', 'allowed_relationships']);
        $benefitTypesByName = [];

        foreach ($benefitTypes as $benefitType) {
            $key = $benefitType->organisation_id.'|'.$this->normalizeIdentifier($benefitType->name);
            $benefitTypesByName[$key] ??= $benefitType;
        }

        return $benefitTypesByName;
    }

    /**
     * @param  list<string>  $benefitCodes
     * @return array<string, BenefitType>
     */
    private function benefitTypesByCode(array $benefitCodes, ?int $organisationId): array
    {
        if ($benefitCodes === []) {
            return [];
        }

        $placeholders = implode(',', array_fill(0, count($benefitCodes), '?'));
        $benefitTypes = BenefitType::query()
            ->whereRaw('UPPER(TRIM(code)) IN ('.$placeholders.')', $benefitCodes)
            ->when($organisationId !== null, fn ($query) => $query->where('organisation_id', $organisationId))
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
     * @param  array<string, BenefitType>  $benefitTypesByName
     * @param  list<string>  $errors
     * @return ParsedBenefitRequestRow|null
     */
    private function parseRow(
        array $row,
        int $rowNumber,
        array $employeesByCode,
        array $benefitTypesByCode,
        array $benefitTypesByName,
        string $benefitNameColumn,
        bool $birthdayVoucher,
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
        $benefitName = trim($row[$benefitNameColumn] ?? '');
        $benefitNameLabel = ucfirst($benefitNameColumn);
        $benefitType = null;

        if ($benefitCode !== '') {
            $benefitType = $benefitTypesByCode[$this->normalizeIdentifier($benefitCode)] ?? null;

            if ($benefitType === null) {
                $rowErrors[] = "Row {$rowNumber}: benefit_code '{$benefitCode}' was not found.";
            }
        } elseif ($benefitName !== '') {
            if ($employee !== null) {
                $benefitType = $benefitTypesByName[$employee['organisation_id'].'|'.$this->normalizeIdentifier($benefitName)] ?? null;

                if ($benefitType === null) {
                    $rowErrors[] = "Row {$rowNumber}: {$benefitNameLabel} '{$benefitName}' was not found for the employee's organisation.";
                }
            }
        } else {
            $rowErrors[] = "Row {$rowNumber}: benefit_code or {$benefitNameLabel} is required.";
        }

        if (
            $employee !== null
            && $benefitType !== null
            && $employee['organisation_id'] !== $benefitType->organisation_id
        ) {
            $rowErrors[] = "Row {$rowNumber}: benefit_code '{$benefitCode}' does not belong to the employee's organisation.";
        }

        $remarks = trim($row['description'] ?? '');

        if ($remarks === '') {
            $rowErrors[] = "Row {$rowNumber}: description is required.";
        } elseif (strlen($remarks) > 65535) {
            $rowErrors[] = "Row {$rowNumber}: description cannot exceed 65535 bytes.";
        }

        $statusInput = strtolower(trim($row['status'] ?? ''));
        $statusLabel = ($statusInput !== 'completed' && isset(self::STATUS_ALIASES[$statusInput])) || $statusInput === BenefitRequestStatus::Paid->value
            ? strtoupper($statusInput)
            : null;
        $status = self::STATUS_ALIASES[$statusInput] ?? $statusInput;

        if (! in_array($status, BenefitRequestStatus::REQUEST_STATUSES, true)) {
            $rowErrors[] = "Row {$rowNumber}: status '{$statusInput}' is invalid. Allowed: ".implode(', ', BenefitRequestStatus::REQUEST_STATUSES).'.';
        }

        $paidOn = $this->validatedPaidOn(trim($row['paid_on'] ?? ''), $rowNumber, $rowErrors);

        $isLegacySelfPayment = $benefitNameColumn === 'description'
            && $benefitType?->applies_to === 'employee'
            && $status === BenefitRequestStatus::Paid->value
            && $this->normalizeIdentifier($row['category'] ?? '') === 'SELF';

        $requestDateInput = trim($row['request_date'] ?? '');
        if ($isLegacySelfPayment && in_array($this->normalizeIdentifier($requestDateInput), ['', 'NA'], true)) {
            $requestDateInput = $paidOn ?? '';
        }

        $requestDate = $this->validatedRequestDate($requestDateInput, $rowNumber, $rowErrors);

        $amountInput = trim($row['amount'] ?? '');
        $currencyInput = trim($row['currency'] ?? '');
        $isUnknownVoucherAmount = $birthdayVoucher && strcasecmp($amountInput, 'NA') === 0;
        if ($isUnknownVoucherAmount) {
            $amountInput = '';
            $currencyInput = '';
        }

        if ($isLegacySelfPayment && $amountInput !== '' && $currencyInput === '') {
            $currencyInput = 'AED';
        }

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
            in_array($status, [BenefitRequestStatus::Approved->value, BenefitRequestStatus::Paid->value], true)
            && ! $isUnknownVoucherAmount
            && $amountInput === ''
            && $currencyInput === ''
        ) {
            $rowErrors[] = "Row {$rowNumber}: approved and paid requests require an amount and currency.";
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
            'benefit_code' => $benefitType->code,
            'employee_id' => $employee['id'],
            'employee_organisation_id' => $employee['organisation_id'],
            'benefit_type_id' => $benefitType->id,
            'request_no' => $requestNo === '' ? null : $requestNo,
            'request_date' => $requestDate,
            'relationship' => $relationship,
            'remarks' => $remarks,
            'status' => $status,
            'status_label' => $statusLabel,
            'paid_on' => $paidOn,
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
            $errors[] = "Row {$rowNumber}: request_date is required in DD-MM-YYYY or YYYY-MM-DD format.";

            return null;
        }

        $date = $this->parseDate($value);

        if ($date === null) {
            $errors[] = "Row {$rowNumber}: request_date '{$value}' is invalid. Use DD-MM-YYYY or YYYY-MM-DD.";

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
    private function validatedPaidOn(string $value, int $rowNumber, array &$errors): ?string
    {
        if ($value === '') {
            return null;
        }

        $date = $this->parseDate($value);

        if ($date === null) {
            $errors[] = "Row {$rowNumber}: paid on '{$value}' is invalid. Use DD-MM-YYYY or YYYY-MM-DD.";

            return null;
        }

        if ($date->format('Y-m-d') > today()->toDateString()) {
            $errors[] = "Row {$rowNumber}: paid on cannot be in the future.";

            return null;
        }

        return $date->format('Y-m-d');
    }

    private function parseDate(string $value): ?DateTimeImmutable
    {
        if (preg_match('/\A(\d{4}-\d{2}-\d{2})[T ]\d{2}:\d{2}:\d{2}/', $value, $matches) === 1) {
            $value = $matches[1];
        }

        foreach (['!Y-m-d', '!d-m-Y', '!d/m/Y'] as $format) {
            $date = DateTimeImmutable::createFromFormat($format, $value);
            $dateErrors = DateTimeImmutable::getLastErrors();

            if (
                $date !== false
                && (
                    $dateErrors === false
                    || ($dateErrors['warning_count'] === 0 && $dateErrors['error_count'] === 0)
                )
            ) {
                return $date;
            }
        }

        return null;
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
     * @param  list<ParsedBenefitRequestRow>  $rows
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
     * @param  list<ParsedBenefitRequestRow>  $rows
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

    private function requestNumberPrefix(?int $organisationId): string
    {
        if ($organisationId === null) {
            return 'BEN-'.today()->format('Y').'-';
        }

        $shortName = (string) Organisation::query()->whereKey($organisationId)->value('short_name');
        $shortCode = trim((string) preg_replace('/[^A-Z0-9]+/', '-', Str::upper($shortName)), '-');

        return ($shortCode === '' ? 'ORG'.$organisationId : $shortCode).'-BEN-';
    }

    /**
     * @param  array<string, bool>  $reservedRequestNumbers
     */
    private function generateRequestNumber(array &$reservedRequestNumbers, string $prefix): string
    {
        for ($attempt = 0; $attempt < 5; $attempt++) {
            $requestNumber = $prefix.Str::upper(Str::random(12));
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
