<?php

namespace App\Services;

use App\Actions\CreateEmployee;
use App\Models\Designation;
use App\Models\OfficeLocation;
use App\Models\SalesCrm\Department;
use App\Models\SalesCrm\Division;
use App\Models\SalesCrm\Employee;
use App\Models\SalesCrm\User;
use App\Support\EmployeeProfileRules;
use App\Support\SalesCrmRoles;
use App\Support\SpreadsheetXml;
use Generator;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use SimpleXMLElement;

class EmployeeProfileImportService
{
    private const MAX_ROWS = 2000;

    private const TEMPLATE_COLUMNS = [
        'ID Card No' => 'employee_code',
        'Employee Number' => 'emp_num',
        'Original Hire Date' => 'joining_date',
        'Name' => 'name',
        'Gender' => 'gender',
        'DOB (as per Passport)' => 'dob_passport',
        'Personal DOB' => 'dob_personal',
        'Department' => 'department',
        'Designation' => 'designation',
        'Employment Status' => 'employment_status',
        'Marital Status' => 'marital_status',
        'Highest Educational Qualification' => 'highest_education',
        'Nationality' => 'nationality',
        'Years of Experience' => 'total_experience',
        'Personal Mail ID' => 'personal_email',
        'Home Country Mobile Number' => 'home_mobile',
        'Office Mobile Number' => 'phone',
        'Personal Mobile Number (UAE)' => 'personal_mobile',
        'Address in UAE' => 'address_uae',
        'Address in Home Country' => 'address_home',
        'Blood Group' => 'blood_group',
        'Emergency Contact Person' => 'emergency_contact_name',
        'UAE Emergency Contact Relationship with Employee' => 'emergency_relation',
        'Emergency Contact Number UAE' => 'emergency_mobile',
        'Home Country Emergency Contact Person Name' => 'home_emergency_name',
        'Home Country Emergency Contact Relationship with Employee' => 'home_emergency_relation',
        'Home Country Emergency Contact Person Contact Number (Regional Code)' => 'home_emergency_mobile',
        'Visa Unit' => 'visa_from',
        'Under Visa/Work Permit' => 'visa_type',
        'Work Email' => 'email',
        'Division' => 'division',
        'Office Location' => 'office_location',
        'Religion' => 'religion',
        'Home Country' => 'home_country',
        'System Role' => 'role',
    ];

    private const EXCEL_COLUMN_WIDTHS = [
        'ID Card No' => 80,
        'Employee Number' => 105,
        'Original Hire Date' => 105,
        'Name' => 75,
        'Gender' => 65,
        'DOB (as per Passport)' => 110,
        'Personal DOB' => 90,
        'Department' => 90,
        'Designation' => 95,
        'Employment Status' => 105,
        'Marital Status' => 90,
        'Highest Educational Qualification' => 145,
        'Nationality' => 90,
        'Years of Experience' => 105,
        'Personal Mail ID' => 115,
        'Home Country Mobile Number' => 120,
        'Office Mobile Number' => 105,
        'Personal Mobile Number (UAE)' => 120,
        'Address in UAE' => 105,
        'Address in Home Country' => 120,
        'Blood Group' => 80,
        'Emergency Contact Person' => 120,
        'UAE Emergency Contact Relationship with Employee' => 155,
        'Emergency Contact Number UAE' => 125,
        'Home Country Emergency Contact Person Name' => 155,
        'Home Country Emergency Contact Relationship with Employee' => 155,
        'Home Country Emergency Contact Person Contact Number (Regional Code)' => 165,
        'Visa Unit' => 80,
        'Under Visa/Work Permit' => 115,
        'Work Email' => 115,
        'Division' => 90,
        'Office Location' => 130,
        'Religion' => 90,
        'Home Country' => 100,
        'System Role' => 130,
    ];

    private const CLIENT_HEADERS = [
        'employee_number' => 'emp_num',
        'employee_reference_number' => 'emp_num',
        'emp_id_generated_as_per_system_with_joining_date_entry' => 'emp_num',
        'orginal_hire_date' => 'joining_date',
        'dob_as_per_passport' => 'dob_passport',
        'personal_dob' => 'dob_personal',
        'highest_educational_qualification' => 'highest_education',
        'years_of_experience' => 'total_experience',
        'personal_mail_id' => 'personal_email',
        'personal_mobile_number_uae' => 'personal_mobile',
        'address_in_uae' => 'address_uae',
        'emergency_contact_person' => 'emergency_contact_name',
        'uae_emergency_contact_relationship_with_employee' => 'emergency_relation',
        'emergency_contact_number_uae' => 'emergency_mobile',
        'address_in_home_country' => 'address_home',
        'home_country_mobile_number' => 'home_mobile',
        'home_country_emergency_contact_person_name' => 'home_emergency_name',
        'home_country_emergency_contact_relationship_with_employee' => 'home_emergency_relation',
        'home_country_emergency_contact_person_contact_number_regional_code' => 'home_emergency_mobile',
        'acl_system_role' => 'role',
        'system_role' => 'role',
        'role' => 'role',
        'visa_unit' => 'visa_from',
        'under_visa_work_permit' => 'visa_type',
    ];

    public function template(bool $excel = false): string
    {
        $headers = array_keys(self::TEMPLATE_COLUMNS);

        return $excel
            ? SpreadsheetXml::template(
                'Employee Profiles',
                [$headers],
                textCells: true,
                styledHeader: true,
                columnWidths: array_map(
                    fn (string $header): int => self::EXCEL_COLUMN_WIDTHS[$header],
                    $headers,
                ),
                wrapHeader: true,
                headerRowHeight: 72,
            )
            : implode(',', $headers)."\r\n";
    }

    /**
     * @return array{
     *     rows: array<int, array<string, string>>,
     *     valid: list<array{row: int, number: string, name: string}>,
     *     errors: list<array{row: int, number: string, message: string}>,
     *     warnings: list<array{row: int, number: string, name: string, column: string, reason: string}>
     * }
     */
    public function preview(UploadedFile $file, int $organisationId): array
    {
        $rows = $this->readRows($file, array_values(self::TEMPLATE_COLUMNS));
        foreach ($rows as &$row) {
            $row['organisation_id'] = (string) $organisationId;
        }
        unset($row);
        [$valid, $errors, $warnings] = $this->validateRows($rows);

        return [
            'rows' => array_intersect_key($rows, $valid),
            'valid' => array_map(fn (int $line): array => [
                'row' => $line,
                'number' => $rows[$line]['emp_num'],
                'name' => $rows[$line]['name'],
            ], array_keys($valid)),
            'errors' => $errors,
            'warnings' => $warnings,
        ];
    }

    /** @param array<int, array<string, string>> $rows */
    public function confirm(array $rows, CreateEmployee $createEmployee): int
    {
        if ($rows === []) {
            $this->invalidFile('There are no new employees to import.');
        }

        return Cache::lock('employee-bulk-import', 600)->block(5, function () use ($rows, $createEmployee): int {
            [$valid, $errors] = $this->validateRows($rows);
            if ($errors !== []) {
                $this->invalidFile('Employee data changed after the preview. Upload the file again. '.$errors[0]['message']);
            }

            return DB::connection('salescrm')->transaction(fn (): int => DB::transaction(function () use ($valid, $createEmployee): int {
                foreach ($valid as $data) {
                    $email = $data['email'] ?? 'employee-'.Str::uuid().'@example.invalid';
                    $employee = $createEmployee->handle(
                        ['name' => $data['name'], 'email' => $email, 'password' => Str::random(48)],
                        $data,
                        $data,
                        [$data['role']],
                        verifyEmail: false,
                    );
                }

                return count($valid);
            }));
        });
    }

    /**
     * @param  array<int, array<string, string>>  $rows
     * @return array{
     *     array<int, array<string, mixed>>,
     *     list<array{row: int, number: string, message: string}>,
     *     list<array{row: int, number: string, name: string, column: string, reason: string}>
     * }
     */
    private function validateRows(array $rows): array
    {
        $identifiers = [
            'emp_num' => 'Employee number',
            'phone' => 'Office mobile number',
            'employee_code' => 'ID card number',
            'email' => 'Work email',
        ];
        $counts = [];
        foreach ($rows as $line => $row) {
            $rows[$line] = $this->normalizeProfile($row);
            $rows[$line]['employment_status'] = $rows[$line]['employment_status'] ?? 'fulltime';
            $rows[$line]['role'] = $rows[$line]['role'] ?? 'stores';
            foreach (array_keys($identifiers) as $field) {
                $value = $this->identifier($field, $row[$field] ?? '');
                if ($value !== '') {
                    $counts[$field][$value] = ($counts[$field][$value] ?? 0) + 1;
                }
            }
        }

        $existing = [];
        foreach (Employee::query()->select(['id', 'emp_num', 'phone', 'employee_code'])->lazyById() as $employee) {
            foreach (['emp_num', 'phone', 'employee_code'] as $field) {
                $value = $this->identifier($field, (string) $employee->getRawOriginal($field));
                if (isset($counts[$field][$value])) {
                    $existing[$field][$value] = true;
                }
            }
        }

        $profileRules = array_diff_key(EmployeeProfileRules::rules(), array_flip(['home_country', 'religion']));
        $roleNames = array_column(SalesCrmRoles::employeeRoleOptions(), 'name');
        $rules = [
            ...$profileRules,
            'emp_num' => ['required', 'string', 'max:255', Rule::unique(Employee::class, 'emp_num')],
            'phone' => ['required', 'regex:/^\+[1-9][0-9]{7,14}$/D'],
            'name' => ['required', 'string', 'max:255'],
            'department' => ['required', 'string', 'max:255'],
            'designation' => ['required', 'string', 'max:255'],
            'organisation_id' => [
                'required',
                'integer',
                Rule::exists('organisations', 'id')->where('status', 1)->whereNull('deleted_at'),
            ],
            'employee_code' => ['sometimes', 'string', 'max:255', Rule::unique(Employee::class, 'employee_code')],
            'email' => ['sometimes', 'email', 'max:255', Rule::unique(User::class, 'email')],
            'joining_date' => ['sometimes', 'date_format:Y-m-d'],
            'employment_status' => ['sometimes', Rule::in(['fulltime', 'parttime', 'contract', 'intern'])],
            'role' => ['required', 'string', Rule::in($roleNames)],
        ];
        foreach (['dob_passport', 'dob_personal'] as $field) {
            $rules[$field][] = 'date_format:Y-m-d';
        }

        $labels = array_flip(self::TEMPLATE_COLUMNS);
        $valid = [];
        $errors = [];
        $warnings = [];
        $departments = Department::query()->get(['id', 'name'])
            ->groupBy(fn (Department $department): string => Str::lower((string) $department->getAttribute('name')));
        $divisions = Division::query()
            ->where('status', 1)
            ->get(['id', 'name', 'code']);
        $officeLocations = OfficeLocation::query()
            ->where('status', 1)
            ->whereIn('organisation_id', collect($rows)->pluck('organisation_id')->unique())
            ->orderBy('office_name')
            ->get(['id', 'organisation_id', 'office_name', 'city'])
            ->groupBy('organisation_id');
        $countries = DB::connection('salescrm')
            ->table('countries')
            ->where('status', 1)
            ->get(['id', 'name'])
            ->groupBy(fn (object $country): string => Str::lower((string) $country->name));
        $religions = collect(config('params.leave_type.religion_options', []))
            ->mapWithKeys(fn (string $religion): array => [Str::lower($religion) => $religion]);
        foreach ($rows as $line => $row) {
            $number = $row['emp_num'] ?? '';
            $messages = [];
            $rowWarnings = [];

            foreach ($identifiers as $field => $label) {
                $value = $this->identifier($field, $row[$field] ?? '');
                if (isset($existing[$field][$value])) {
                    $messages[] = "{$label} is already in use.";
                } elseif (($counts[$field][$value] ?? 0) > 1) {
                    $messages[] = "{$label} appears more than once in this file.";
                }
            }

            $validator = Validator::make($row, $rules, [
                'phone.regex' => 'Enter the office mobile number with its country code (for example, +971501234567).',
            ], $labels);
            if ($validator->fails()) {
                $messages = [...$messages, ...$validator->errors()->all()];
            }

            $data = $row;
            if ($messages === []) {
                $department = $departments->get(Str::lower($row['department']));
                if ($department === null || $department->count() !== 1) {
                    $messages[] = 'Department must match one existing department.';
                } else {
                    $data['department_id'] = $department->sole()->getKey();
                    $designations = Designation::query()->where('department_id', $data['department_id'])
                        ->where(fn ($query) => $query->where('title', $row['designation'])->orWhere('shortcode', $row['designation']))
                        ->limit(2)->get(['id', 'title']);
                    if ($designations->count() > 1) {
                        $messages[] = 'Designation matches more than one record in this department.';
                    } elseif ($designations->count() === 1) {
                        $designation = $designations->sole();
                        $data['designation_id'] = $designation->getKey();
                        $data['designation'] = $designation->getAttribute('title');
                    } else {
                        $data['designation'] = '';
                        $data['designation_id'] = null;
                        $rowWarnings[] = [
                            'row' => $line,
                            'number' => $number,
                            'name' => $row['name'],
                            'column' => 'Designation',
                            'reason' => 'No matching designation was found for this department; the designation will be left blank.',
                        ];
                    }
                }

                $divisionValue = Str::lower(trim($row['division'] ?? ''));
                if ($divisionValue !== '') {
                    $matchingDivisions = $divisions->filter(fn (Division $division): bool => in_array(
                        $divisionValue,
                        [Str::lower($division->name), Str::lower($division->code)],
                        true,
                    ))->unique('id')->values();
                    if ($matchingDivisions->count() > 1) {
                        $messages[] = 'Division matches more than one active division.';
                    } elseif ($matchingDivisions->count() === 1) {
                        $data['division'] = Str::lower($matchingDivisions->sole()->code);
                    } else {
                        $data['division'] = '';
                        $rowWarnings[] = [
                            'row' => $line,
                            'number' => $number,
                            'name' => $row['name'],
                            'column' => 'Division',
                            'reason' => 'No matching active division was found; the division will be left blank.',
                        ];
                    }
                }

                $organisationLocations = $officeLocations->get((int) $row['organisation_id'], collect());
                $officeLocationValue = Str::lower(trim($row['office_location'] ?? ''));
                if ($officeLocationValue === '') {
                    $data['office_location_id'] = $organisationLocations->first()?->id;
                } else {
                    $matchingLocations = $organisationLocations->filter(function (OfficeLocation $location) use ($officeLocationValue): bool {
                        $locationName = (string) $location->getAttribute('office_name');
                        $city = (string) $location->getAttribute('city');
                        $displayName = $city === '' ? $locationName : "{$locationName} ({$city})";

                        return in_array($officeLocationValue, [
                            Str::lower($locationName),
                            Str::lower($displayName),
                        ], true);
                    })->unique('id')->values();
                    if ($matchingLocations->count() !== 1) {
                        $messages[] = $matchingLocations->isEmpty()
                            ? 'Office Location must match an active location for the selected organization.'
                            : 'Office Location matches more than one location for the selected organization.';
                    } else {
                        $data['office_location_id'] = $matchingLocations->sole()->id;
                    }
                }

                $religionValue = Str::lower(trim($row['religion'] ?? ''));
                if ($religionValue !== '') {
                    $religion = $religions->get($religionValue);
                    if ($religion === null) {
                        unset($data['religion']);
                        $rowWarnings[] = [
                            'row' => $line,
                            'number' => $number,
                            'name' => $row['name'],
                            'column' => 'Religion',
                            'reason' => 'Religion did not match a configured option; it will be left blank.',
                        ];
                    } else {
                        $data['religion'] = $religion;
                    }
                }

                $homeCountryValue = Str::lower(trim($row['home_country'] ?? ''));
                if ($homeCountryValue !== '') {
                    $matchingCountries = $countries->get($homeCountryValue, collect());
                    if ($matchingCountries->count() !== 1) {
                        unset($data['home_country']);
                        $rowWarnings[] = [
                            'row' => $line,
                            'number' => $number,
                            'name' => $row['name'],
                            'column' => 'Home Country',
                            'reason' => 'Home Country did not match one active country; it will be left blank.',
                        ];
                    } else {
                        $data['home_country'] = (int) $matchingCountries->sole()->id;
                    }
                }

                $data['organisation_id'] = (int) $row['organisation_id'];
            }

            if ($messages !== []) {
                $errors[] = ['row' => $line, 'number' => $number, 'message' => implode(' ', array_unique($messages))];

                continue;
            }

            $data['status'] = 1;
            $valid[$line] = $data;
            array_push($warnings, ...$rowWarnings);
        }

        return [$valid, $errors, $warnings];
    }

    private function identifier(string $field, string $value): string
    {
        if ($field !== 'phone') {
            return Str::lower(trim($value));
        }

        $digits = preg_replace('/[^0-9]/', '', $value) ?? '';
        $international = str_contains($value, '+') || str_starts_with($digits, '00');
        if (str_starts_with($digits, '00')) {
            $digits = substr($digits, 2);
        }
        if ((! $international || str_starts_with($digits, '971'))
            && preg_match('/^(?:971)?0?(5[0-9]{8})$/D', $digits, $local)) {
            return '971'.$local[1];
        }

        return $digits;
    }

    /**
     * @param  list<string>  $fields
     * @return array<int, array<string, string>>
     */
    private function readRows(UploadedFile $file, array $fields): array
    {
        $records = in_array(strtolower($file->getClientOriginalExtension()), ['xls', 'xml'], true)
            ? $this->excelRecords($file)
            : $this->csvRecords($file);
        if (! $records->valid()) {
            $this->invalidFile('The file is empty. Add your employee details before uploading it.');
        }

        $headers = $records->current();
        $columns = [];
        $aliases = self::CLIENT_HEADERS + array_combine(
            array_map(fn (string $label): string => Str::slug($label, '_'), array_keys(self::TEMPLATE_COLUMNS)),
            array_values(self::TEMPLATE_COLUMNS),
        );

        foreach ($headers as $index => $header) {
            $normalized = trim((string) preg_replace('/[^a-z0-9]+/', '_', Str::lower((string) $header)), '_');
            $field = $aliases[$normalized] ?? $normalized;

            if (! in_array($field, $fields, true)) {
                continue;
            }

            if (in_array($field, $columns, true)) {
                $label = $field === 'emp_num' ? 'Employee Number' : Str::headline($field);
                $this->invalidFile("The file contains more than one {$label} column.");
            }

            $columns[$index] = $field;
        }

        if (! in_array('emp_num', $columns, true)) {
            $this->invalidFile('Add an Employee Number column or use a downloadable template.');
        }

        $rows = [];
        for ($records->next(); $records->valid(); $records->next()) {
            $line = $records->key();
            $values = array_map(fn (?string $value): string => trim($value ?? ''), $records->current());
            $values = array_filter($values, fn (string $value): bool => $value !== '');
            if ($values === []) {
                continue;
            }

            if (array_key_last($values) > array_key_last($headers)) {
                $this->invalidFile("Row {$line} has more columns than the header. Check the file and try again.");
            }

            if (count($rows) >= self::MAX_ROWS) {
                $this->invalidFile('Split the file into batches of at most '.self::MAX_ROWS.' data rows.');
            }

            $rows[$line] = [];
            foreach ($columns as $index => $field) {
                if (! isset($values[$index])) {
                    continue;
                }

                $value = $values[$index];
                if (! mb_check_encoding($value, 'UTF-8') || str_contains($value, "\0")) {
                    $this->invalidFile("Row {$line} contains invalid text. Try saving the file as CSV UTF-8.");
                }

                $rows[$line][$field] = $value;
            }
        }

        if ($rows === []) {
            $this->invalidFile('Add at least one employee row before uploading the file.');
        }

        return $rows;
    }

    /** @return Generator<int, list<string|null>> */
    private function csvRecords(UploadedFile $file): Generator
    {
        $handle = fopen($file->getPathname(), 'r');
        if ($handle === false) {
            $this->invalidFile('The uploaded CSV could not be opened.');
        }

        try {
            if (fread($handle, 3) !== "\xEF\xBB\xBF") {
                rewind($handle);
            }

            $line = 1;
            while (($cells = fgetcsv($handle, escape: '')) !== false) {
                yield $line++ => $cells;
            }
        } finally {
            fclose($handle);
        }
    }

    /** @return Generator<int, array<int, string>> */
    private function excelRecords(UploadedFile $file): Generator
    {
        $contents = file_get_contents($file->getPathname());
        $invalid = 'Use the downloaded Excel template or save your spreadsheet as CSV UTF-8.';
        if ($contents === false || ! mb_check_encoding($contents, 'UTF-8') || str_contains($contents, "\0")
            || stripos($contents, '<!DOCTYPE') !== false || stripos($contents, '<!ENTITY') !== false) {
            $this->invalidFile($invalid);
        }

        $previous = libxml_use_internal_errors(true);
        try {
            $workbook = simplexml_load_string($contents, SimpleXMLElement::class, LIBXML_NONET | LIBXML_NOCDATA);
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }

        if ($workbook === false) {
            $this->invalidFile($invalid);
        }

        $workbook->registerXPathNamespace('ss', SpreadsheetXml::NAMESPACE_URI);
        $rows = $workbook->xpath('/ss:Workbook/ss:Worksheet[1]/ss:Table[1]/ss:Row');
        if (! $rows) {
            $this->invalidFile($invalid);
        }

        $line = 1;
        foreach ($rows as $row) {
            $attributes = $row->attributes(SpreadsheetXml::NAMESPACE_URI);
            if (isset($attributes['Index'])) {
                $index = filter_var((string) $attributes['Index'], FILTER_VALIDATE_INT);
                if (! is_int($index) || $index < $line || $index > 1048576) {
                    $this->invalidFile('The Excel file has an invalid row number. Use the downloaded template.');
                }
                $line = $index;
            }

            yield $line++ => SpreadsheetXml::rowValues($row);
        }
    }

    /**
     * @param  array<string, string>  $profile
     * @return array<string, string>
     */
    private function normalizeProfile(array $profile): array
    {
        foreach ($profile as $field => $value) {
            $lower = Str::lower($value);
            $profile[$field] = match ($field) {
                'gender' => match ($lower) {
                    'male', 'm' => 'M',
                    'female', 'f' => 'F',
                    default => $value,
                },
                'marital_status' => $lower,
                'visa_type' => in_array($lower, ['work permit', 'work-permit'], true) ? 'workpermit' : $lower,
                'dob_passport', 'dob_personal', 'joining_date' => preg_match('~\A(\d{1,2})/(\d{1,2})/(\d{4})\z~', $value, $parts)
                    ? sprintf('%04d-%02d-%02d', (int) $parts[3], (int) $parts[2], (int) $parts[1])
                    : preg_replace('/T00:00:00(?:\.0+)?\z/', '', $value) ?? $value,
                'personal_mobile', 'emergency_mobile', 'home_mobile', 'home_emergency_mobile' => preg_match('/[0-9]/', $value)
                    ? str_replace([' ', '(', ')', '-'], '', $value)
                    : $value,
                'phone' => preg_match('/^\s*(?:\+|00|971)[0-9 ()-]+$/D', $value) ? '+'.$this->identifier($field, $value) : $value,
                'employment_status' => str_replace([' ', '-'], '', $lower),
                default => $value,
            };
        }

        return $profile;
    }

    private function invalidFile(string $message): never
    {
        throw ValidationException::withMessages(['file' => $message]);
    }
}
