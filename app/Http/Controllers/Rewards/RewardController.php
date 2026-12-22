<?php

namespace App\Http\Controllers\Rewards;

use App\Http\Controllers\Controller;
use App\Models\Organisation;
use App\Models\Reward;
use App\Models\RewardCategory;
use App\Models\SalesCrm\Employee;
use App\Services\Notifications\NotificationService;
use App\Services\RewardBulkImportService;
use App\Support\ClaimStatusTotals;
use App\Support\NotificationModule;
use App\Support\NotificationType;
use App\Support\SalesCrmRoles;
use App\Support\Xlsx;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class RewardController extends Controller
{
    /**
     * Display a listing of reward claims with dashboard metrics and filters.
     */
    public function index(Request $request): Response
    {
        $validated = $request->validate(['per_page' => ['nullable', 'integer', 'in:10,25,50']]);
        $currentMonthStart = now()->startOfMonth();
        $currentMonthEnd = now()->endOfMonth();

        // Dashboard Summary Metrics
        $summary = [
            'total_claims' => Reward::query()->count(),
            'paid_this_month' => (float) Reward::query()
                ->where('status', 'paid')
                ->whereBetween('updated_at', [$currentMonthStart, $currentMonthEnd])
                ->sum('amount'),
            'pending_count' => Reward::query()->where('status', 'pending')->count(),
            'pending_amount' => (float) Reward::query()->where('status', 'pending')->sum('amount'),
            'approved_count' => Reward::query()->where('status', 'approved')->count(),
            'approved_amount' => (float) Reward::query()->where('status', 'approved')->sum('amount'),
        ];

        $query = Reward::query()
            ->with([
                'category:id,reward_name,short_code',
                'employee:id,user_id,emp_num,designation',
                'employee.user:id,name,email',
                'approvalStatuses.doneByUser:id,name',
            ]);

        $statusTotals = ClaimStatusTotals::forQuery(Reward::query());
        $this->applyFilters($query, $request);
        $this->applyStatusFilter($query, $request);

        $rewards = $query->orderByDesc('id')
            ->paginate((int) ($validated['per_page'] ?? 10))
            ->withQueryString()
            ->through(fn (Reward $reward): array => array_replace(
                $reward->toArray(),
                ['submitted_date' => $reward->submitted_date?->toDateString()],
            ));

        $categories = RewardCategory::query()
            ->active()
            ->orderBy('reward_name')
            ->get(['id', 'reward_name', 'short_code']);

        $employees = Employee::query()
            ->with('user:id,name')
            ->orderBy('emp_num')
            ->get(['id', 'user_id', 'emp_num', 'designation', 'status']);

        $isHrOrFinance = $request->user() ? SalesCrmRoles::userHasAnyRole((int) $request->user()->id, ['hr', 'admin', 'finance']) : false;

        return Inertia::render('rewards/index', [
            'organisations' => Organisation::query()->where('status', 1)->orderBy('org_name')->get(['id', 'org_name']),
            'importResult' => fn () => $request->session()->get('reward_import_result'),
            'summary' => $summary,
            'rewards' => $rewards,
            'statusTotals' => $statusTotals,
            'categories' => $categories,
            'employees' => $employees->where('status', 1)->values(),
            'employeeOptions' => $employees->map(fn (Employee $employee): array => [
                'value' => (string) $employee->id,
                'label' => $employee->user?->name
                    ? "{$employee->user->name} ({$employee->emp_num})"
                    : ($employee->emp_num ?: "Employee #{$employee->id}"),
            ]),
            'filters' => $request->only(['status', 'category_id', 'employee_id', 'date_filter', 'search', 'date_from', 'date_to']),
            'isHrOrFinance' => $isHrOrFinance,
        ]);
    }

    /**
     * Export rewards (respecting the active list filters) as an Excel sheet.
     */
    public function export(Request $request, RewardBulkImportService $importService): HttpResponse
    {
        $query = Reward::query()
            ->with([
                'category:id,reward_name,short_code',
                'employee:id,user_id,emp_num,designation',
                'employee.user:id,name',
            ]);

        $this->applyFilters($query, $request);
        $this->applyStatusFilter($query, $request);

        $workbook = $importService->generateExportExcel($query->orderByDesc('id')->get());

        return response($workbook, 200, [
            'Content-Type' => Xlsx::MIME_TYPE,
            'Content-Disposition' => 'attachment; filename="rewards_export_'.now()->format('Ymd_His').'.xlsx"',
        ]);
    }

    /**
     * Apply the filters shared by the list, export, and status totals.
     *
     * @param  Builder<Reward>  $query
     */
    private function applyFilters(Builder $query, Request $request): void
    {
        $filters = $request->validate([
            'employee_id' => ['nullable', 'integer', 'min:1'],
            'date_from' => ['nullable', 'date_format:Y-m-d'],
            'date_to' => ['nullable', 'date_format:Y-m-d', Rule::when($request->filled('date_from'), ['after_or_equal:date_from'])],
        ]);

        $query
            ->when(isset($filters['employee_id']), fn (Builder $query) => $query->where('submitted_by', (int) $filters['employee_id']))
            ->when(isset($filters['date_from']), fn (Builder $query) => $query->where('submitted_date', '>=', $filters['date_from']))
            ->when(isset($filters['date_to']), fn (Builder $query) => $query->where('submitted_date', '<', Carbon::parse($filters['date_to'])->addDay()->toDateString()));

        // Filter by Reward Category / Type
        if ($request->filled('category_id') && $request->input('category_id') !== 'all') {
            $query->where('category_id', $request->input('category_id'));
        }

        // Filter by Search Query (claim_no, employee name, description)
        if ($request->filled('search')) {
            $search = trim((string) $request->input('search'));
            $employeeIds = Employee::query()
                ->whereHas('user', fn (Builder $userQuery) => $userQuery->where('name', 'like', "%{$search}%"))
                ->pluck('id');

            $query->where(function (Builder $q) use ($search, $employeeIds): void {
                $q->where('claim_no', 'like', "%{$search}%")
                    ->orWhere('description', 'like', "%{$search}%")
                    ->orWhereIn('submitted_by', $employeeIds)
                    ->orWhereHas('category', function (Builder $catQ) use ($search): void {
                        $catQ->where('reward_name', 'like', "%{$search}%");
                    });
            });
        }

        // Flexible Date Filter (today, this_month, last_month, or YYYY-MM)
        if ($request->filled('date_filter') && $request->input('date_filter') !== 'all') {
            $dateFilter = strtolower(trim((string) $request->input('date_filter')));

            if ($dateFilter === 'today') {
                $query->whereDate('submitted_date', now()->toDateString());
            } elseif ($dateFilter === 'this_month') {
                $query->whereBetween('submitted_date', [now()->startOfMonth(), now()->endOfMonth()]);
            } elseif ($dateFilter === 'last_month') {
                $query->whereBetween('submitted_date', [now()->subMonth()->startOfMonth(), now()->subMonth()->endOfMonth()]);
            } elseif (preg_match('/^(\d{4})[-_\/](0?[1-9]|1[0-2])$/', $dateFilter, $m)) {
                $start = Carbon::create((int) $m[1], (int) $m[2], 1)->startOfMonth();
                $end = (clone $start)->endOfMonth();
                $query->whereBetween('submitted_date', [$start, $end]);
            } else {
                try {
                    $exact = Carbon::parse($dateFilter)->toDateString();
                    $query->whereDate('submitted_date', $exact);
                } catch (\Throwable) {
                    // ignore invalid date string
                }
            }
        }
    }

    /** @param Builder<Reward> $query */
    private function applyStatusFilter(Builder $query, Request $request): void
    {
        if ($request->filled('status') && $request->input('status') !== 'all') {
            $query->where('status', $request->input('status'));
        }
    }

    /**
     * Store a newly submitted reward claim or existing reward.
     */
    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'category_id' => ['required', 'exists:reward_categories,id'],
            'submitted_by' => ['nullable', 'exists:salescrm.employees,id'],
            'amount' => ['required', 'numeric', 'min:0.01'],
            'currency' => ['nullable', 'string', 'max:10'],
            'description' => ['required', 'string'],
            'document' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png,webp', 'max:10240'],
            'status' => ['nullable', Rule::in(['pending', 'approved', 'paid'])],
            'submitted_date' => ['nullable', 'date'],
            'comments' => ['nullable', 'string', 'max:1000'],
        ]);

        $status = $validated['status'] ?? 'pending';

        if (in_array($status, ['approved', 'paid'], true)) {
            $user = $request->user();
            if (! $user || ! SalesCrmRoles::userHasAnyRole((int) $user->id, ['admin', 'hr', 'finance'])) {
                abort(403, 'Only HR, Finance, and Admin users can add approved or paid rewards.');
            }
        }

        // Resolve employee ID
        $employeeId = $validated['submitted_by'] ?? null;
        if (! $employeeId && $request->user()) {
            $employeeId = Employee::query()->where('user_id', $request->user()->id)->value('id');
        }

        if (! $employeeId) {
            $employeeId = Employee::query()->where('status', 1)->value('id');
        }

        // Generate unique claim reference: REW-YYYY-XXXX
        $year = date('Y');
        $prefix = "REW-{$year}-";
        $lastClaim = Reward::withTrashed()->where('claim_no', 'like', "{$prefix}%")->orderByDesc('id')->value('claim_no');
        $nextSeq = 1;
        if ($lastClaim && preg_match('/REW-\d{4}-(\d+)/', $lastClaim, $matches)) {
            $nextSeq = (int) $matches[1] + 1;
        }
        $claimNo = $prefix.str_pad((string) $nextSeq, 4, '0', STR_PAD_LEFT);

        $filePath = null;
        if ($request->hasFile('document')) {
            $filePath = $request->file('document')->store('rewards', 'public');
        }

        $submittedDate = ! empty($validated['submitted_date'])
            ? Carbon::parse($validated['submitted_date'])
            : now();

        $reward = Reward::query()->create([
            'category_id' => $validated['category_id'],
            'submitted_by' => $employeeId,
            'claim_no' => $claimNo,
            'description' => $validated['description'],
            'amount' => $validated['amount'],
            'currency' => $validated['currency'] ?? 'AED',
            'document_file' => $filePath,
            'submitted_date' => $submittedDate,
            'status' => $status,
        ]);

        $defaultComment = match ($status) {
            'paid' => 'Existing reward recorded as paid.',
            'approved' => 'Existing reward recorded as approved.',
            default => 'Claim applied and submitted for approval.',
        };

        // Create initial history log
        $reward->approvalStatuses()->create([
            'done_by' => $request->user()?->id ?? 1,
            'done_on' => $submittedDate,
            'comments' => ! empty($validated['comments']) ? $validated['comments'] : $defaultComment,
            'status' => $status,
        ]);

        $notifications = app(NotificationService::class);
        if ($status === 'pending' && $employeeId) {
            $employee = Employee::query()->with('user:id,name')->find($employeeId);
            $employeeName = $employee?->user?->name ?? $employee?->emp_num ?? 'An employee';
            $notifications->notifyRoles(
                roles: ['hr', 'admin', 'finance'],
                event: NotificationType::RewardSubmitted,
                module: NotificationModule::Reward,
                title: 'New Reward Claim',
                body: "{$employeeName} submitted reward claim {$claimNo} ({$reward->currency} {$reward->amount}).",
                entityId: (int) $reward->id,
                route: '/rewards',
                excludeUserId: $request->user()?->id,
                actorName: $employeeName,
                employeeId: (int) $employeeId,
            );
        } elseif ($employeeId && in_array($status, ['approved', 'paid'], true)) {
            $notifications->notifyEmployee(
                employee: (int) $employeeId,
                event: $status === 'paid' ? NotificationType::RewardPaid : NotificationType::RewardApproved,
                module: NotificationModule::Reward,
                title: 'Reward '.ucfirst($status),
                body: "Your reward claim {$claimNo} ({$reward->currency} {$reward->amount}) was recorded as {$status}.",
                entityId: (int) $reward->id,
                route: '/rewards',
            );
        }

        return redirect()->route('rewards.index')
            ->with('success', "Reward claim {$claimNo} recorded successfully.");
    }

    /**
     * Update an existing reward claim and log the change in approval status history.
     */
    public function update(Request $request, Reward $reward): RedirectResponse
    {
        $user = $request->user();
        if (! $user || ! SalesCrmRoles::userHasAnyRole((int) $user->id, ['admin', 'hr', 'finance'])) {
            abort(403, 'Only HR, Finance, and Admin users can edit reward claims.');
        }

        $validated = $request->validate([
            'category_id' => ['required', 'exists:reward_categories,id'],
            'submitted_by' => ['nullable', 'exists:salescrm.employees,id'],
            'amount' => ['required', 'numeric', 'min:0.01'],
            'currency' => ['nullable', 'string', 'max:10'],
            'description' => ['required', 'string'],
            'document' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png,webp', 'max:10240'],
            'submitted_date' => ['nullable', 'date'],
            'comments' => ['nullable', 'string', 'max:1000'],
        ]);

        $previousAmount = number_format((float) $reward->amount, 2, '.', '');
        $previousCurrency = $reward->currency ?: 'AED';
        $newAmount = number_format((float) $validated['amount'], 2, '.', '');
        $newCurrency = $validated['currency'] ?? $previousCurrency;

        $filePath = $reward->document_file;
        if ($request->hasFile('document')) {
            if ($filePath && Storage::disk('public')->exists($filePath)) {
                Storage::disk('public')->delete($filePath);
            }
            $filePath = $request->file('document')->store('rewards', 'public');
        }

        $reward->update([
            'category_id' => $validated['category_id'],
            'submitted_by' => $validated['submitted_by'] ?? $reward->submitted_by,
            'amount' => $validated['amount'],
            'currency' => $newCurrency,
            'description' => $validated['description'],
            'document_file' => $filePath,
            'submitted_date' => ! empty($validated['submitted_date'])
                ? Carbon::parse($validated['submitted_date'])
                : $reward->submitted_date,
        ]);

        $comment = trim((string) ($validated['comments'] ?? ''));
        if ($comment === '') {
            $comment = ($previousAmount !== $newAmount || $previousCurrency !== $newCurrency)
                ? "Previous amount: {$previousCurrency} {$previousAmount} -> New amount: {$newCurrency} {$newAmount}"
                : 'Reward claim details updated.';
        }

        $reward->approvalStatuses()->create([
            'done_by' => $user->id,
            'done_on' => now(),
            'comments' => $comment,
            'status' => $reward->status,
        ]);

        return redirect()->route('rewards.index')
            ->with('success', "Reward claim {$reward->claim_no} updated successfully.");
    }

    /**
     * Update claim approval status (Approve, Mark as Paid, Reject).
     */
    public function updateStatus(Request $request, Reward $reward): RedirectResponse
    {
        $validated = $request->validate([
            'status' => ['required', Rule::in(['approved', 'paid', 'rejected'])],
            'comments' => ['nullable', 'string', 'max:1000'],
        ]);

        $newStatus = $validated['status'];
        $comments = $validated['comments'] ?? null;

        // Finance and Admin can approve or mark as paid.
        if (in_array($newStatus, ['approved', 'paid'], true)) {
            $user = $request->user();
            if (! $user || ! SalesCrmRoles::userHasAnyRole((int) $user->id, ['finance', 'admin'])) {
                abort(403, 'Only Finance or Admin users can approve or pay reward claims.');
            }
        }

        if ($newStatus === 'rejected' && empty($comments)) {
            return back()->withErrors(['comments' => 'Please provide a reason for rejecting this claim.']);
        }

        $reward->update([
            'status' => $newStatus,
        ]);

        $reward->approvalStatuses()->create([
            'done_by' => $request->user()?->id ?? 1,
            'done_on' => now(),
            'comments' => $comments ?: ucfirst($newStatus).' by HR/Management.',
            'status' => $newStatus,
        ]);

        if ($reward->submitted_by) {
            $body = match ($newStatus) {
                'paid' => "Your reward claim {$reward->claim_no} ({$reward->currency} {$reward->amount}) has been marked as Paid.",
                'rejected' => "Your reward claim {$reward->claim_no} was rejected. Reason: {$comments}",
                default => "Your reward claim {$reward->claim_no} ({$reward->currency} {$reward->amount}) was approved.",
            };

            app(NotificationService::class)->notifyEmployee(
                employee: (int) $reward->submitted_by,
                event: match ($newStatus) {
                    'paid' => NotificationType::RewardPaid,
                    'rejected' => NotificationType::RewardRejected,
                    default => NotificationType::RewardApproved,
                },
                module: NotificationModule::Reward,
                title: 'Reward '.ucfirst($newStatus),
                body: $body,
                entityId: (int) $reward->id,
                route: '/rewards',
            );
        }

        return redirect()->route('rewards.index')
            ->with('success', "Reward claim {$reward->claim_no} updated to {$newStatus}.");
    }

    /**
     * Download or print the formatted Reward Claim Form Voucher.
     */
    public function downloadForm(Reward $reward): HttpResponse
    {
        $reward->load([
            'category',
            'employee.user',
            'approvalStatuses.doneByUser',
        ]);

        $approvalStatuses = $reward->approvalStatuses->reverse();
        $hrApproval = $approvalStatuses->first(fn ($approval): bool => $approval->status === 'approved'
            && array_intersect(['hr', 'admin'], $approval->doneByUser?->roleNames() ?? []) !== []
        );
        $financeApproval = $approvalStatuses->first(function ($approval): bool {
            $roles = $approval->doneByUser?->roleNames() ?? [];

            return (in_array($approval->status, ['approved', 'paid'], true) && in_array('finance', $roles, true))
                || ($approval->status === 'paid' && in_array('admin', $roles, true));
        });

        return response()->view('rewards.claim-voucher', [
            'reward' => $reward,
            'hrApproval' => $hrApproval,
            'financeApproval' => $financeApproval,
        ]);
    }

    /**
     * Download the uploaded receipt/certificate attachment.
     */
    public function downloadAttachment(Reward $reward): BinaryFileResponse|RedirectResponse
    {
        if (! $reward->document_file || ! Storage::disk('public')->exists($reward->document_file)) {
            return back()->with('error', 'Attachment file not found.');
        }

        return response()->download(
            Storage::disk('public')->path($reward->document_file),
            $reward->claim_no.'-attachment.'.pathinfo($reward->document_file, PATHINFO_EXTENSION)
        );
    }

    /**
     * Download sample CSV or Excel template for bulk importing rewards.
     */
    public function downloadTemplate(Request $request, RewardBulkImportService $importService): HttpResponse
    {
        $format = strtolower((string) $request->query('format', 'excel'));

        if ($format === 'csv') {
            $csv = $importService->generateTemplateCsv();

            return response($csv, 200, [
                'Content-Type' => 'text/csv; charset=UTF-8',
                'Content-Disposition' => 'attachment; filename="rewards_bulk_import_template.csv"',
            ]);
        }

        $workbook = $importService->generateTemplateExcel();

        return response($workbook, 200, [
            'Content-Type' => Xlsx::MIME_TYPE,
            'Content-Disposition' => 'attachment; filename="rewards_bulk_import_template.xlsx"',
        ]);
    }

    /**
     * Bulk import employee rewards via CSV upload.
     */
    public function bulkImport(Request $request, RewardBulkImportService $importService): RedirectResponse
    {
        $user = $request->user();

        $validated = $request->validate([
            'organisation_id' => ['nullable', 'integer', Rule::exists('organisations', 'id')->where('status', 1)->whereNull('deleted_at')],
            'award_year' => ['nullable', 'integer', 'digits:4', 'min:1900', 'max:'.now()->year],
            'file' => ['required', 'file', 'extensions:csv,txt,xlsx', 'max:5120'],
        ]);

        try {
            $file = $request->file('file');
            $organisationId = isset($validated['organisation_id']) ? (int) $validated['organisation_id'] : null;
            $result = strtolower($file->getClientOriginalExtension()) === 'xlsx'
                ? $importService->importExcel($file, $user, $organisationId, isset($validated['award_year']) ? (int) $validated['award_year'] : null)
                : $importService->importCsv($file, $user, $organisationId);

            if ($result['failed_count'] > 0) {
                $errorMsg = "Imported {$result['imported_count']} records, but {$result['failed_count']} failed. First error: ".($result['errors'][0]['error'] ?? 'Unknown error');

                return redirect()->route('rewards.index')->with([
                    'warning' => $errorMsg,
                    'reward_import_result' => [
                        'importedCount' => $result['imported_count'],
                        'errors' => array_column($result['errors'], 'error'),
                    ],
                ]);
            }

            Inertia::flash('toast', [
                'type' => 'success',
                'message' => "Successfully imported all {$result['imported_count']} employee rewards.",
            ]);

            return redirect()->route('rewards.index')
                ->with('success', "Successfully imported all {$result['imported_count']} employee rewards.");
        } catch (\InvalidArgumentException $e) {
            return redirect()->route('rewards.index')
                ->with('error', $e->getMessage())
                ->withErrors(['file' => $e->getMessage()]);
        } catch (\Throwable $e) {
            return redirect()->route('rewards.index')->with('error', 'Bulk import failed: '.$e->getMessage());
        }
    }

    /**
     * Remove the specified reward claim (soft delete).
     */
    public function destroy(Reward $reward): RedirectResponse
    {
        $reward->delete();

        return redirect()->route('rewards.index')
            ->with('success', 'Reward claim removed successfully.');
    }
}
