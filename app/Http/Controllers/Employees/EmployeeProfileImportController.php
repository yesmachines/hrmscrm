<?php

namespace App\Http\Controllers\Employees;

use App\Actions\CreateEmployee;
use App\Actions\ImportEmployeeUpdate;
use App\Http\Controllers\Controller;
use App\Models\EmployeeImportLog;
use App\Models\Organisation;
use App\Models\SalesCrm\User;
use App\Services\EmployeeProfileImportService;
use App\Support\SalesCrmRoles;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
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

    public function store(Request $request, EmployeeProfileImportService $importService): RedirectResponse
    {
        $validated = $request->validate([
            'file' => ['required', 'file', 'mimes:csv,txt,xls,xml', 'extensions:csv,xls,xml', 'max:5120'],
            'organisation_id' => [
                'required',
                'integer',
                Rule::exists('organisations', 'id')->where('status', 1)->whereNull('deleted_at'),
            ],
        ], [
            'file.mimes' => 'Upload the completed Excel template or a CSV file.',
            'file.extensions' => 'Upload the completed Excel template or a CSV file.',
        ]);

        $token = Str::random(40);
        $request->session()->put($this->sessionKey($request), [
            ...$importService->preview($validated['file'], (int) $validated['organisation_id']),
            'organisation_id' => (int) $validated['organisation_id'],
            'token' => $token,
            'created_at' => now()->getTimestamp(),
        ]);

        return to_route('employees.import.create', ['preview' => $token]);
    }

    public function confirm(Request $request, EmployeeProfileImportService $importService, CreateEmployee $createEmployee, ImportEmployeeUpdate $updateEmployee): RedirectResponse
    {
        $token = $request->validate(['token' => ['required', 'string', 'size:40']])['token'];
        $preview = $this->activePreview($request, $token);
        if ($preview === null) {
            throw ValidationException::withMessages(['token' => 'This preview has expired. Upload the file again.']);
        }

        $actor = $request->user();

        try {
            $result = $importService->confirm(
                $preview['rows'],
                $createEmployee,
                $updateEmployee,
                $actor?->getAuthIdentifier(),
                $actor?->name,
            );
        } catch (LockTimeoutException) {
            throw ValidationException::withMessages(['token' => 'Another employee import is in progress. Try again shortly.']);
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

    public function discard(Request $request): RedirectResponse
    {
        $token = $request->validate(['token' => ['required', 'string', 'size:40']])['token'];
        if ($this->activePreview($request, $token) !== null) {
            $request->session()->forget($this->sessionKey($request));
        }

        return to_route('employees.import.create');
    }

    public function logs(Request $request): Response
    {
        $search = trim((string) $request->query('search', ''));

        return Inertia::render('employees/import-logs', [
            'filters' => ['search' => $search],
            'logs' => EmployeeImportLog::query()
                ->when($search !== '', function ($query) use ($search): void {
                    $query->where(function ($inner) use ($search): void {
                        $inner->where('emp_num', 'like', "%{$search}%")
                            ->orWhere('employee_name', 'like', "%{$search}%");
                    });
                })
                ->latest('id')
                ->paginate(20)
                ->withQueryString(),
        ]);
    }

    private function sessionKey(Request $request): string
    {
        return 'employee_import.'.$this->actorId($request);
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
            'organisation_id' => $preview['organisation_id'],
            'valid' => $preview['valid'],
            'errors' => $preview['errors'],
            'warnings' => is_array($preview['warnings'] ?? null) ? $preview['warnings'] : [],
        ];
    }
}
