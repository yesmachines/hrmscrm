<?php

namespace App\Http\Controllers\Employees;

use App\Actions\CreateEmployee;
use App\Actions\ImportEmployeeUpdate;
use App\Http\Controllers\Controller;
use App\Models\Organisation;
use App\Models\SalesCrm\User;
use App\Services\EmployeeImportLogFileService;
use App\Services\EmployeeProfileImportService;
use App\Support\SalesCrmRoles;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class EmployeeProfileImportController extends Controller
{
    public function create(Request $request): Response
    {
        $token = $request->query('preview');
        $preview = is_string($token) ? $this->activePreview($request, $token) : null;
        $nameToken = $request->query('name_preview');
        $namePreview = is_string($nameToken) ? $this->activeNamePreview($request, $nameToken) : null;

        return Inertia::render('employees/import', [
            'organisations' => Organisation::query()
                ->where('status', 1)
                ->orderBy('org_name')
                ->get(['id', 'org_name'])
                ->map(fn (Organisation $organisation): array => [
                    'id' => $organisation->getKey(),
                    'name' => $organisation->getAttribute('org_name'),
                ])
                ->values(),
            'roles' => SalesCrmRoles::employeeRoleOptions(),
            'preview' => $preview === null ? null : [
                'token' => $token,
                'organisationId' => $preview['organisation_id'],
                'valid' => $preview['valid'],
                'errors' => $preview['errors'],
                'warnings' => $preview['warnings'],
            ],
            'previewExpired' => $token !== null && $preview === null,
            'namePreview' => $namePreview === null ? null : [
                'token' => $nameToken,
                'valid' => $namePreview['valid'],
                'errors' => $namePreview['errors'],
            ],
            'namePreviewExpired' => $nameToken !== null && $namePreview === null,
        ]);
    }

    public function template(Request $request, EmployeeProfileImportService $importService): HttpResponse
    {
        $format = $request->query('format', 'csv');
        abort_unless(in_array($format, ['csv', 'xls'], true), 404);
        $excel = $format === 'xls';

        return response($importService->template($excel), 200, [
            'Content-Type' => $excel ? 'application/vnd.ms-excel; charset=UTF-8' : 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="employee_profile_import_template.'.$format.'"',
        ]);
    }

    public function nameTemplate(Request $request, EmployeeProfileImportService $importService): HttpResponse
    {
        $format = $request->query('format', 'xls');
        abort_unless(in_array($format, ['csv', 'xls'], true), 404);
        $excel = $format === 'xls';

        return response($importService->nameTemplate($excel), 200, [
            'Content-Type' => $excel ? 'application/vnd.ms-excel; charset=UTF-8' : 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="temporary_employee_name_import_template.'.$format.'"',
        ]);
    }

    public function storeNames(
        Request $request,
        EmployeeProfileImportService $importService,
        EmployeeImportLogFileService $logFiles,
    ): RedirectResponse {
        $batchId = (string) Str::uuid();
        $actor = $request->user();
        $initialLog = [
            'batch_id' => $batchId,
            'status' => 'validating',
            'file_name' => $request->file('file') === null
                ? null
                : basename(str_replace('\\', '/', $request->file('file')->getClientOriginalName())),
            'started_at' => now()->toIso8601String(),
            'completed_at' => null,
            'actor' => [
                'id' => $this->actorId($request),
                'name' => $actor?->name,
            ],
            'organisation' => null,
            'summary' => [
                'ready' => 0,
                'created' => 0,
                'updated' => 0,
                'error_count' => 0,
                'warning_count' => 0,
            ],
            'records' => [],
            'errors' => [],
            'warnings' => [],
        ];

        try {
            $validated = $request->validate([
                'file' => ['required', 'file', 'mimes:csv,txt,xls,xlsx,xml', 'extensions:csv,xls,xlsx,xml', 'max:5120'],
            ], [
                'file.mimes' => 'Upload an Excel workbook (.xls or .xlsx) or a CSV file.',
                'file.extensions' => 'Upload an Excel workbook (.xls or .xlsx) or a CSV file.',
            ]);
            $preview = $importService->previewNames($validated['file']);
        } catch (\Throwable $exception) {
            $logFiles->recordFailure($batchId, $initialLog, $exception);

            throw $exception;
        }

        $initialLog['status'] = 'previewed';
        $initialLog['summary'] = [
            'ready' => count($preview['valid']),
            'created' => 0,
            'updated' => count(array_filter($preview['valid'], fn (array $row): bool => $row['action'] === 'update')),
            'error_count' => count($preview['errors']),
            'warning_count' => 0,
        ];
        $initialLog['records'] = array_map(fn (array $row): array => [
            'row' => $row['row'],
            'employee_number' => $row['number'],
            'employee_name' => $row['name'],
            'planned_action' => $row['action'],
            'changes' => $row['action'] === 'update'
                ? ['Name' => ['old' => $row['current_name'], 'new' => $row['name']]]
                : [],
        ], $preview['valid']);
        $initialLog['errors'] = $preview['errors'];
        $logFiles->write($batchId, $initialLog);

        $token = Str::random(40);
        $request->session()->put($this->nameSessionKey($request), [
            ...$preview,
            'batch_id' => $batchId,
            'token' => $token,
            'created_at' => now()->getTimestamp(),
        ]);

        return to_route('employees.import.create', ['name_preview' => $token]);
    }

    public function confirmNames(
        Request $request,
        EmployeeProfileImportService $importService,
        EmployeeImportLogFileService $logFiles,
    ): RedirectResponse {
        $token = $request->validate(['token' => ['required', 'string', 'size:40']])['token'];
        $preview = $this->activeNamePreview($request, $token);
        if ($preview === null) {
            throw ValidationException::withMessages(['token' => 'This preview has expired. Upload the file again.']);
        }

        try {
            $result = $importService->confirmNames($preview['rows']);
            $logFiles->recordCompletion($preview['batch_id'], [
                'created' => 0,
                'updated' => $result['updated'],
                'total' => $result['total'],
                'records' => $result['records'],
            ]);
        } catch (LockTimeoutException $exception) {
            $logFiles->recordFailure($preview['batch_id'], [], $exception);

            throw ValidationException::withMessages(['token' => 'Another employee import is in progress. Try again shortly.']);
        } catch (\Throwable $exception) {
            $logFiles->recordFailure($preview['batch_id'], [], $exception);

            throw $exception;
        }

        $request->session()->forget($this->nameSessionKey($request));
        Inertia::flash('toast', [
            'type' => 'success',
            'message' => trans_choice(':count employee name updated.|:count employee names updated.', $result['updated']),
        ]);

        return to_route('employees.index');
    }

    public function discardNames(Request $request, EmployeeImportLogFileService $logFiles): RedirectResponse
    {
        $token = $request->validate(['token' => ['required', 'string', 'size:40']])['token'];
        $preview = $this->activeNamePreview($request, $token);
        if ($preview !== null) {
            $logFiles->recordDiscard($preview['batch_id']);
            $request->session()->forget($this->nameSessionKey($request));
        }

        return to_route('employees.import.create');
    }

    public function store(
        Request $request,
        EmployeeProfileImportService $importService,
        EmployeeImportLogFileService $logFiles,
    ): RedirectResponse {
        $batchId = (string) Str::uuid();
        $actor = $request->user();
        $initialLog = [
            'batch_id' => $batchId,
            'status' => 'validating',
            'file_name' => $request->file('file') === null
                ? null
                : basename(str_replace('\\', '/', $request->file('file')->getClientOriginalName())),
            'started_at' => now()->toIso8601String(),
            'completed_at' => null,
            'actor' => [
                'id' => $this->actorId($request),
                'name' => $actor?->name,
            ],
            'organisation' => null,
            'summary' => [
                'ready' => 0,
                'created' => 0,
                'updated' => 0,
                'error_count' => 0,
                'warning_count' => 0,
            ],
            'records' => [],
            'errors' => [],
            'warnings' => [],
        ];

        try {
            $validated = $request->validate([
                'file' => ['required', 'file', 'mimes:csv,txt,xls,xlsx,xml', 'extensions:csv,xls,xlsx,xml', 'max:5120'],
                'organisation_id' => [
                    'required',
                    'integer',
                    Rule::exists('organisations', 'id')->where('status', 1)->whereNull('deleted_at'),
                ],
            ], [
                'file.mimes' => 'Upload the completed Excel template (.xls or .xlsx) or a CSV file.',
                'file.extensions' => 'Upload the completed Excel template (.xls or .xlsx) or a CSV file.',
            ]);
            $organisation = Organisation::query()->findOrFail($validated['organisation_id']);
            $preview = $importService->preview($validated['file'], (int) $validated['organisation_id']);
        } catch (\Throwable $exception) {
            $logFiles->recordFailure($batchId, $initialLog, $exception);

            throw $exception;
        }

        $validRows = $preview['valid'];
        $initialLog['status'] = 'previewed';
        $initialLog['organisation'] = [
            'id' => $organisation->getKey(),
            'name' => $organisation->getAttribute('org_name'),
        ];
        $initialLog['summary'] = [
            'ready' => count($validRows),
            'created' => count(array_filter($validRows, fn (array $row): bool => $row['action'] === 'create')),
            'updated' => count(array_filter($validRows, fn (array $row): bool => $row['action'] === 'update')),
            'error_count' => count($preview['errors']),
            'warning_count' => count($preview['warnings']),
        ];
        $initialLog['records'] = array_map(fn (array $row): array => [
            'row' => $row['row'],
            'employee_number' => $row['number'],
            'employee_name' => $row['name'],
            'planned_action' => $row['action'],
            'changes' => $row['changes'],
        ], $validRows);
        $initialLog['errors'] = $preview['errors'];
        $initialLog['warnings'] = $preview['warnings'];
        $logFiles->write($batchId, $initialLog);

        $token = Str::random(40);
        $request->session()->put($this->sessionKey($request), [
            ...$preview,
            'organisation_id' => (int) $validated['organisation_id'],
            'batch_id' => $batchId,
            'token' => $token,
            'created_at' => now()->getTimestamp(),
        ]);

        return to_route('employees.import.create', ['preview' => $token]);
    }

    public function confirm(
        Request $request,
        EmployeeProfileImportService $importService,
        EmployeeImportLogFileService $logFiles,
        CreateEmployee $createEmployee,
        ImportEmployeeUpdate $updateEmployee,
    ): RedirectResponse {
        $token = $request->validate(['token' => ['required', 'string', 'size:40']])['token'];
        $preview = $this->activePreview($request, $token);
        if ($preview === null) {
            throw ValidationException::withMessages(['token' => 'This preview has expired. Upload the file again.']);
        }

        try {
            $result = $importService->confirm(
                $preview['rows'],
                $createEmployee,
                $updateEmployee,
                $preview['batch_id'],
                $logFiles,
            );
        } catch (LockTimeoutException $exception) {
            $logFiles->recordFailure($preview['batch_id'], [], $exception);

            throw ValidationException::withMessages(['token' => 'Another employee import is in progress. Try again shortly.']);
        } catch (\Throwable $exception) {
            $logFiles->recordFailure($preview['batch_id'], [], $exception);

            throw $exception;
        }

        $request->session()->forget($this->sessionKey($request));
        Inertia::flash('toast', [
            'type' => 'success',
            'message' => $this->confirmMessage($result['created'], $result['updated']),
        ]);

        return to_route('employees.index');
    }

    private function confirmMessage(int $created, int $updated): string
    {
        $parts = [];
        if ($created > 0) {
            $parts[] = trans_choice(':count new employee.|:count new employees.', $created);
        }
        if ($updated > 0) {
            $parts[] = trans_choice(':count existing employee updated.|:count existing employees updated.', $updated);
        }

        return $parts === [] ? 'No employees were imported.' : implode(' ', $parts);
    }

    public function errors(Request $request): StreamedResponse
    {
        $token = $request->validate(['token' => ['required', 'string', 'size:40']])['token'];
        $preview = $this->activePreview($request, $token);
        abort_if($preview === null, 404);

        return response()->streamDownload(function () use ($preview): void {
            $file = fopen('php://output', 'w');
            if ($file === false) {
                throw new \RuntimeException('Could not open the import error report.');
            }
            fputcsv($file, ['Row', 'Employee Number', 'Error'], escape: '');
            foreach ($preview['errors'] as $error) {
                $number = $error['number'];
                if (preg_match('/^[\t\r\n]|^\s*[=+@-]/', $number)) {
                    $number = "'".$number;
                }
                fputcsv($file, [$error['row'], $number, $error['message']], escape: '');
            }
            fclose($file);
        }, 'employee_import_errors.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function discard(Request $request, EmployeeImportLogFileService $logFiles): RedirectResponse
    {
        $token = $request->validate(['token' => ['required', 'string', 'size:40']])['token'];
        $preview = $this->activePreview($request, $token);
        if ($preview !== null) {
            $logFiles->recordDiscard($preview['batch_id']);
            $request->session()->forget($this->sessionKey($request));
        }

        return to_route('employees.import.create');
    }

    public function logs(Request $request, EmployeeImportLogFileService $logFiles): Response
    {
        $search = trim((string) $request->query('search', ''));

        return Inertia::render('employees/import-logs', [
            'filters' => ['search' => $search],
            'batches' => $logFiles->all($search),
        ]);
    }

    public function downloadLog(string $batch, EmployeeImportLogFileService $logFiles): StreamedResponse
    {
        $path = $logFiles->path($batch);
        abort_unless(Storage::disk('local')->exists($path), 404);

        return Storage::disk('local')->download(
            $path,
            'employee-import-'.$batch.'.json',
            ['Content-Type' => 'application/json; charset=UTF-8'],
        );
    }

    private function sessionKey(Request $request): string
    {
        return 'employee_import.'.$this->actorId($request);
    }

    private function nameSessionKey(Request $request): string
    {
        return 'employee_name_import.v2.'.$this->actorId($request);
    }

    private function actorId(Request $request): int
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return (int) $user->getAuthIdentifier();
    }

    /**
     * @return array<string, mixed>|null
     */
    private function activePreview(Request $request, string $token): ?array
    {
        $key = $this->sessionKey($request);
        $preview = $request->session()->get($key);
        if (! is_array($preview) || ! is_string($preview['token'] ?? null)
            || ! is_string($preview['batch_id'] ?? null) || ! Str::isUuid($preview['batch_id'])
            || ! is_int($preview['created_at'] ?? null) || ! is_array($preview['rows'] ?? null)
            || ! is_int($preview['organisation_id'] ?? null)
            || ! is_array($preview['valid'] ?? null) || ! is_array($preview['errors'] ?? null)) {
            return null;
        }
        if (now()->getTimestamp() - $preview['created_at'] > 3600) {
            $request->session()->forget($key);

            return null;
        }

        if (! hash_equals($preview['token'], $token)) {
            return null;
        }

        return [
            'rows' => $preview['rows'],
            'batch_id' => $preview['batch_id'],
            'organisation_id' => $preview['organisation_id'],
            'valid' => $preview['valid'],
            'errors' => $preview['errors'],
            'warnings' => is_array($preview['warnings'] ?? null) ? $preview['warnings'] : [],
        ];
    }

    /**
     * @return array{
     *     rows: array<int, array{emp_num: string, phone: string, user_id: int, name: string, current_name: string}>,
     *     batch_id: string,
     *     valid: list<array{row: int, number: string, name: string, current_name: string, action: string}>,
     *     errors: list<array{row: int, number: string, message: string}>
     * }|null
     */
    private function activeNamePreview(Request $request, string $token): ?array
    {
        $key = $this->nameSessionKey($request);
        $preview = $request->session()->get($key);
        if (! is_array($preview) || ! is_string($preview['token'] ?? null)
            || ! is_string($preview['batch_id'] ?? null) || ! Str::isUuid($preview['batch_id'])
            || ! is_int($preview['created_at'] ?? null) || ! is_array($preview['rows'] ?? null)
            || ! is_array($preview['valid'] ?? null) || ! is_array($preview['errors'] ?? null)) {
            return null;
        }
        if (now()->getTimestamp() - $preview['created_at'] > 3600) {
            $request->session()->forget($key);

            return null;
        }
        if (! hash_equals($preview['token'], $token)) {
            return null;
        }

        return [
            'rows' => $preview['rows'],
            'batch_id' => $preview['batch_id'],
            'valid' => $preview['valid'],
            'errors' => $preview['errors'],
        ];
    }
}
