<?php

namespace App\Http\Controllers\Salaries;

use App\Http\Controllers\Controller;
use App\Models\MonthlySalary;
use App\Models\MonthlySalaryHistory;
use App\Models\SalesCrm\Employee;
use App\Services\MonthlySalaryBulkImportService;
use App\Services\MonthlySalaryService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

class MonthlySalaryController extends Controller
{
    private const IMPORT_PREVIEW_TTL_MINUTES = 60;

    public function index(Request $request): InertiaResponse
    {
        $validated = $request->validate([
            'month' => ['nullable', 'date_format:Y-m'],
            'import_token' => ['nullable', 'string', 'size:40'],
        ]);
        $month = $validated['month'] ?? now()->format('Y-m');
        $monthDate = $month.'-01';
        $activeEmployeeCodes = Employee::query()->where('status', 1)->pluck('employee_code');
        $activeEmployeeCount = $activeEmployeeCodes->count();
        $monthSalaries = MonthlySalary::query()->active()->forMonth($monthDate);
        $enteredCount = $monthSalaries->whereIn('employee_id', $activeEmployeeCodes->filter(fn (?string $code): bool => filled($code)))->count();
        $totals = $this->currencyTotals($monthDate);
        $activeImport = isset($validated['import_token'])
            ? $this->activeImport($request, $validated['import_token'])
            : null;

        return Inertia::render('salaries/index', [
            'month' => $month,
            'summary' => [
                'total_employees' => $activeEmployeeCount,
                'salary_entered' => $enteredCount,
                'salary_pending' => $activeEmployeeCount - $enteredCount,
                'totals' => $totals ?: [config('params.salary.default_currency') => $this->zeroTotals()],
            ],
            'currencies' => config('params.salary.currencies'),
            'defaultCurrency' => config('params.salary.default_currency'),
            'importPreview' => $activeImport === null ? null : [
                'total_rows' => $activeImport['total_rows'],
                'valid_rows' => $activeImport['valid_rows'],
                'invalid_rows' => $activeImport['invalid_rows'],
            ],
            'importToken' => $activeImport['token'] ?? null,
            'importExpired' => isset($validated['import_token']) && $activeImport === null,
        ]);
    }

    public function comparison(Request $request): InertiaResponse
    {
        $validated = $request->validate([
            'month' => ['nullable', 'date_format:Y-m'],
            'compare_month' => ['nullable', 'date_format:Y-m'],
        ]);
        $month = $validated['month'] ?? now()->format('Y-m');
        $compareMonth = $validated['compare_month'] ?? Carbon::parse($month.'-01')->subMonth()->format('Y-m');
        $current = $this->currencyTotals($month.'-01');
        $comparison = $month === $compareMonth ? $current : $this->currencyTotals($compareMonth.'-01');
        $currencies = array_values(array_unique([...array_keys($current), ...array_keys($comparison)]));
        $zero = $this->zeroTotals();

        return Inertia::render('salaries/comparison', [
            'month' => $month,
            'compareMonth' => $compareMonth,
            'totals' => array_map(fn (string $currency): array => [
                'currency' => $currency,
                'current' => $current[$currency] ?? $zero,
                'comparison' => $comparison[$currency] ?? $zero,
            ], $currencies ?: [config('params.salary.default_currency')]),
        ]);
    }

    public function changes(Request $request): InertiaResponse
    {
        $month = $request->validate(['month' => ['nullable', 'date_format:Y-m']])['month'] ?? now()->format('Y-m');

        return Inertia::render('salaries/changes', [
            'month' => $month,
            'histories' => MonthlySalaryHistory::query()
                ->whereIn('monthly_salary_id', MonthlySalary::withTrashed()->forMonth($month.'-01')->select('id'))
                ->with(['employee:employee_code,user_id', 'employee.user:id,name'])
                ->latest('id')
                ->paginate(25, ['id', 'employee_id', 'actor_name', 'action', 'created_at'])
                ->withQueryString(),
        ]);
    }

    /**
     * @return array{gross_salary: float, total_deductions: float, net_salary: float}
     */
    private function zeroTotals(): array
    {
        return ['gross_salary' => 0.0, 'total_deductions' => 0.0, 'net_salary' => 0.0];
    }

    public function records(Request $request): InertiaResponse
    {
        $validated = $request->validate([
            'month' => ['nullable', 'date_format:Y-m'],
            'employee' => ['nullable', 'string', 'max:255'],
            'code' => ['nullable', 'string', 'max:255'],
        ]);
        $month = $validated['month'] ?? now()->format('Y-m');
        $employee = $validated['employee'] ?? '';
        $code = $validated['code'] ?? '';

        return Inertia::render('salaries/records', [
            'month' => $month,
            'filters' => ['employee' => $employee, 'code' => $code],
            'employees' => $this->employeeOptions(),
            'salaries' => MonthlySalary::query()
                ->active()
                ->forMonth($month.'-01')
                ->with(['employee:employee_code,user_id', 'employee.user:id,name'])
                ->when($employee !== '', fn ($query) => $query->where('employee_id', $employee))
                ->when($code !== '', fn ($query) => $query->where('employee_id', $code))
                ->orderBy('employee_id')
                ->paginate(25)
                ->withQueryString(),
            'currencies' => config('params.salary.currencies'),
            'defaultCurrency' => config('params.salary.default_currency'),
        ]);
    }

    public function employeeHistory(Request $request): InertiaResponse
    {
        $validated = $request->validate([
            'employee' => ['nullable', 'string', 'max:255'],
            'month' => ['nullable', 'date_format:Y-m'],
        ]);
        $employee = $validated['employee'] ?? '';

        return Inertia::render('salaries/employee-history', [
            'month' => $validated['month'] ?? now()->format('Y-m'),
            'employee' => $employee,
            'employees' => $this->employeeOptions(),
            'salaries' => $employee === '' ? null : MonthlySalary::query()
                ->active()
                ->where('employee_id', $employee)
                ->orderByDesc('salary_month')
                ->paginate(25)
                ->withQueryString(),
        ]);
    }

    /**
     * @return list<array{code: string, name: string|null, active: bool}>
     */
    private function employeeOptions(): array
    {
        return Employee::query()
            ->whereNotNull('employee_code')
            ->with('user:id,name')
            ->orderBy('employee_code')
            ->get(['employee_code', 'user_id', 'status'])
            ->filter(fn (Employee $employee): bool => filled($employee->employee_code))
            ->map(fn (Employee $employee): array => [
                'code' => (string) $employee->employee_code,
                'name' => $employee->user?->name,
                'active' => $employee->status === 1,
            ])
            ->values()
            ->all();
    }

    public function store(Request $request, MonthlySalaryService $salaryService): RedirectResponse
    {
        $validated = $this->validatedSalary($request);
        $validated['salary_month'] = $validated['salary_month'].'-01';
        $salaryService->save($validated, (int) $request->user()->id, $request->user()->name, 'created');

        return redirect()->route('salaries.records', ['month' => substr($validated['salary_month'], 0, 7)])
            ->with('success', 'Monthly salary saved.');
    }

    public function update(Request $request, MonthlySalary $salary, MonthlySalaryService $salaryService): RedirectResponse
    {
        $validated = $this->validatedSalary($request);
        if ($validated['employee_id'] !== $salary->employee_id
            || $validated['salary_month'] !== $salary->salary_month->format('Y-m')) {
            throw ValidationException::withMessages([
                'employee_id' => 'An existing salary record cannot be moved to another employee or month.',
            ]);
        }
        $validated['salary_month'] = $validated['salary_month'].'-01';
        $salaryService->save($validated, (int) $request->user()->id, $request->user()->name, 'updated', updateExisting: true);

        return redirect()->route('salaries.records', ['month' => substr($validated['salary_month'], 0, 7)])
            ->with('success', 'Monthly salary updated.');
    }

    public function copyPreview(Request $request, MonthlySalaryService $salaryService): JsonResponse
    {
        $validated = $request->validate([
            'month' => ['required', 'date_format:Y-m'],
            'employee_ids' => ['sometimes', 'array'],
            'employee_ids.*' => ['required', 'string', 'max:255'],
        ]);
        $records = $salaryService->previousMonthRecords($validated['month'].'-01', $validated['employee_ids'] ?? null);

        return response()->json(['records' => $records]);
    }

    public function copyConfirm(Request $request, MonthlySalaryService $salaryService): RedirectResponse
    {
        $validated = $request->validate([
            'month' => ['required', 'date_format:Y-m'],
            'employee_ids' => ['required', 'array', 'min:1'],
            'employee_ids.*' => ['required', 'string', 'max:255'],
        ]);
        $selectedIds = array_values(array_unique($validated['employee_ids']));
        $records = $salaryService->previousMonthRecords(
            $validated['month'].'-01',
            $selectedIds,
        );
        if ($records === []) {
            throw ValidationException::withMessages(['employee_ids' => 'None of the selected employees can be copied. They may be inactive, have no previous-month record, or already have a record for this month.']);
        }

        $count = $salaryService->copyPreviousMonth(
            $validated['month'].'-01',
            $records,
            (int) $request->user()->id,
            $request->user()->name,
        );

        $skipped = count($selectedIds) - $count;
        $message = "{$count} salary records copied.";
        if ($skipped > 0) {
            $message .= " {$skipped} skipped (inactive, missing, or already entered).";
        }

        return redirect()->route('salaries.index', ['month' => $validated['month']])
            ->with('success', $message);
    }

    public function importPreview(Request $request, MonthlySalaryBulkImportService $importService): RedirectResponse
    {
        $request->merge(['currency' => $this->normalizedCurrency($request->input('currency')) ?? config('params.salary.default_currency')]);
        $validated = $request->validate([
            'month' => ['required', 'date_format:Y-m'],
            'currency' => ['required', Rule::in(config('params.salary.currencies'))],
            'file' => ['required', 'file', 'mimes:csv,txt,xls,xlsx', 'max:5120'],
        ]);
        try {
            $preview = $importService->preview($request->file('file'), $validated['month'], $validated['currency']);
        } catch (\InvalidArgumentException $exception) {
            return back()->withErrors(['file' => $exception->getMessage()]);
        }
        $token = Str::random(40);

        $request->session()->put($this->importSessionKey($request), [
            'token' => $token,
            'created_at' => now()->timestamp,
            'month' => $validated['month'],
            'total_rows' => $preview['total_rows'],
            'valid_rows' => $preview['valid_rows'],
            'invalid_rows' => $preview['invalid_rows'],
        ]);

        return redirect()->route('salaries.index', ['month' => $validated['month'], 'import_token' => $token]);
    }

    public function importDiscard(Request $request): RedirectResponse
    {
        $validated = $request->validate(['month' => ['nullable', 'date_format:Y-m']]);
        $request->session()->forget($this->importSessionKey($request));

        return redirect()->route('salaries.index', array_filter(['month' => $validated['month'] ?? null]))
            ->with('success', 'Import preview discarded.');
    }

    public function importConfirm(Request $request, MonthlySalaryService $salaryService): RedirectResponse
    {
        $validated = $request->validate([
            'token' => ['required', 'string', 'size:40'],
        ]);
        $preview = $this->activeImport($request, $validated['token']);
        if ($preview === null) {
            throw ValidationException::withMessages(['token' => 'This import preview has expired. Upload the file again.']);
        }

        DB::transaction(function () use ($preview, $salaryService, $request): void {
            foreach ($preview['valid_rows'] as $row) {
                if (MonthlySalary::query()
                    ->where('employee_id', $row['employee_id'])
                    ->where('salary_month', $row['salary_month'])
                    ->exists()) {
                    throw ValidationException::withMessages([
                        'file' => "A salary record for {$row['employee_code']} was added after the preview. Upload the file again.",
                    ]);
                }
            }

            foreach ($preview['valid_rows'] as $row) {
                $salaryService->save($row, (int) $request->user()->id, $request->user()->name, 'imported');
            }
        });
        $request->session()->forget($this->importSessionKey($request));

        return redirect()->route('salaries.index', ['month' => $preview['month']])
            ->with('success', count($preview['valid_rows']).' salary records imported.');
    }

    public function downloadTemplate(Request $request, MonthlySalaryBulkImportService $importService): Response
    {
        $month = $request->validate(['month' => ['required', 'date_format:Y-m']])['month'];
        if ($request->query('format') === 'csv') {
            return response($importService->generateTemplateCsv($month), 200, [
                'Content-Type' => 'text/csv; charset=UTF-8',
                'Content-Disposition' => 'attachment; filename="monthly_salary_template.csv"',
            ]);
        }

        return response($importService->generateTemplateExcel($month), 200, [
            'Content-Type' => 'application/vnd.ms-excel; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="monthly_salary_template.xls"',
        ]);
    }

    public function downloadErrors(Request $request, MonthlySalaryBulkImportService $importService): Response
    {
        $validated = $request->validate(['token' => ['required', 'string', 'size:40']]);
        $preview = $this->activeImport($request, $validated['token']);
        if ($preview === null) {
            abort(404);
        }

        return response($importService->errorsToCsv($preview['invalid_rows']), 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="monthly_salary_import_errors.csv"',
        ]);
    }

    public function destroy(Request $request, MonthlySalary $salary, MonthlySalaryService $salaryService): RedirectResponse
    {
        $salaryService->recordDeletion($salary, (int) $request->user()->id, $request->user()->name);

        return redirect()->route('salaries.records', ['month' => $salary->salary_month->format('Y-m')])
            ->with('success', 'Monthly salary removed.');
    }

    /**
     * @return array<string, mixed>
     */
    private function validatedSalary(Request $request): array
    {
        $request->merge(['currency' => $this->normalizedCurrency($request->input('currency'))]);

        return $request->validate([
            'employee_id' => ['required', 'string', 'max:255'],
            'salary_month' => ['required', 'date_format:Y-m'],
            'gross_salary' => ['required', 'numeric', 'min:0.01', 'max:9999999999.99'],
            'total_deductions' => ['nullable', 'numeric', 'min:0', 'max:9999999999.99'],
            'currency' => ['nullable', Rule::in(config('params.salary.currencies'))],
            'remark' => ['nullable', 'string'],
            'remark_visible_to_employee' => ['nullable', 'boolean'],
        ]);
    }

    private function importSessionKey(Request $request): string
    {
        return 'salary_import.'.$request->user()->id;
    }

    /**
     * The signed-in user's latest import preview if the token matches and it has not expired.
     *
     * @return array<string, mixed>|null
     */
    private function activeImport(Request $request, ?string $token): ?array
    {
        $key = $this->importSessionKey($request);
        $import = $request->session()->get($key);
        if (! is_array($import)) {
            return null;
        }

        if (now()->timestamp - (int) $import['created_at'] > self::IMPORT_PREVIEW_TTL_MINUTES * 60) {
            $request->session()->forget($key);

            return null;
        }

        return $token !== null && hash_equals((string) $import['token'], $token) ? $import : null;
    }

    private function normalizedCurrency(mixed $currency): ?string
    {
        $currency = strtoupper(trim((string) $currency));

        return $currency === '' ? null : $currency;
    }

    /**
     * @return array<string, array{gross_salary: float, total_deductions: float, net_salary: float}>
     */
    private function currencyTotals(string $month): array
    {
        return MonthlySalary::query()
            ->active()
            ->forMonth($month)
            ->selectRaw('currency, SUM(gross_salary) as gross, SUM(total_deductions) as deductions, SUM(net_salary) as net')
            ->groupBy('currency')
            ->get()
            ->mapWithKeys(fn (MonthlySalary $row): array => [
                (string) $row->currency => [
                    'gross_salary' => round((float) $row->getAttribute('gross'), 2),
                    'total_deductions' => round((float) $row->getAttribute('deductions'), 2),
                    'net_salary' => round((float) $row->getAttribute('net'), 2),
                ],
            ])
            ->all();
    }
}
