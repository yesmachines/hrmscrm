<?php

namespace App\Http\Controllers\Benefits;

use App\Http\Controllers\Controller;
use App\Models\BenefitApprovalStatus;
use App\Models\BenefitDocument;
use App\Models\BenefitRequest;
use App\Models\BenefitType;
use App\Models\Organisation;
use App\Models\SalesCrm\Employee;
use App\Models\SalesCrm\User as SalesCrmUser;
use App\Services\BenefitApprovalService;
use App\Services\BenefitEligibilityService;
use App\Services\BenefitRequestImportService;
use App\Services\BenefitRequestService;
use App\Support\BenefitRequestStatus;
use App\Support\Xlsx;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class BenefitRequestController extends Controller
{
    public function create(
        Request $request,
        BenefitEligibilityService $eligibilityService,
    ): Response {
        $validated = $request->validate([
            'employee_id' => ['nullable', 'integer', 'exists:salescrm.employees,id'],
        ]);

        $selectedEmployeeId = isset($validated['employee_id'])
            ? (int) $validated['employee_id']
            : null;
        $selectedEmployee = null;
        $benefitTypes = [];

        if ($selectedEmployeeId !== null) {
            $selectedEmployee = Employee::query()
                ->where('status', 1)
                ->find($selectedEmployeeId);

            if ($selectedEmployee === null) {
                throw ValidationException::withMessages([
                    'employee_id' => ['Select an active employee.'],
                ]);
            }

            $benefitTypes = $eligibilityService->eligibleTypesFor($selectedEmployee)
                ->map(fn (BenefitType $benefitType): array => [
                    'id' => $benefitType->id,
                    'name' => $benefitType->name,
                    'code' => $benefitType->code,
                    'applies_to' => $benefitType->applies_to,
                    'allowed_relationships' => $benefitType->allowed_relationships ?? [],
                    'allowed_documents' => $benefitType->allowed_documents ?? [],
                    'claim_form_url' => $benefitType->claim_form_file === null
                        ? null
                        : route('benefit-types.claim-form', $benefitType),
                ])
                ->all();
        }

        $employees = Employee::query()
            ->with('user:id,name')
            ->where('status', 1)
            ->orderBy('id')
            ->get(['id', 'user_id', 'emp_num', 'employee_code'])
            ->map(function (Employee $employee): array {
                $user = $employee->getRelation('user');

                return [
                    'id' => $employee->id,
                    'name' => $user instanceof SalesCrmUser ? $user->name : 'Employee',
                    'code' => $employee->employee_code ?? $employee->emp_num,
                ];
            })
            ->all();

        return Inertia::render('benefits/requests/create', [
            'employees' => $employees,
            'selectedEmployeeId' => $selectedEmployeeId,
            'benefitTypes' => $benefitTypes,
        ]);
    }

    public function import(): RedirectResponse
    {
        return to_route('benefit-requests.index');
    }

    public function downloadImportTemplate(
        BenefitRequestImportService $importService,
    ): HttpResponse {
        return response($importService->generateTemplateExcel(), 200, [
            'Content-Type' => Xlsx::MIME_TYPE,
            'Content-Disposition' => 'attachment; filename="benefit_requests_import_template.xlsx"',
        ]);
    }

    public function storeImport(
        Request $request,
        BenefitRequestImportService $importService,
    ): RedirectResponse {
        $validated = $request->validate([
            'organisation_id' => ['nullable', 'integer', Rule::exists('organisations', 'id')->where('status', 1)->whereNull('deleted_at')],
            'benefit_type_in_description' => ['sometimes', 'boolean'],
            'birthday_voucher' => ['sometimes', 'boolean'],
            'file' => [
                'required',
                'file',
                'extensions:xlsx',
                'max:5120',
            ],
        ]);

        $file = $request->file('file');

        if (! $file instanceof UploadedFile) {
            throw ValidationException::withMessages([
                'file' => 'Choose an XLSX file to import.',
            ]);
        }

        $importedCount = $importService->importFile(
            $file,
            $this->actorId($request),
            isset($validated['organisation_id']) ? (int) $validated['organisation_id'] : null,
            $request->boolean('benefit_type_in_description'),
            $request->boolean('birthday_voucher'),
        );

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => "Successfully imported {$importedCount} benefit requests.",
        ]);

        return to_route('benefit-requests.index');
    }

    /**
     * @return array{status?: ?string, search?: ?string, benefit_type_id?: int|string|null, employee_id?: int|string|null, date_from?: ?string, date_to?: ?string, per_page?: int|string|null}
     */
    private function requestFilters(Request $request): array
    {
        return $request->validate([
            'status' => [
                'nullable',
                Rule::in(BenefitRequestStatus::REQUEST_STATUSES),
            ],
            'search' => ['nullable', 'string', 'max:100'],
            'benefit_type_id' => ['nullable', 'integer', 'min:1'],
            'employee_id' => ['nullable', 'integer', 'min:1'],
            'date_from' => ['nullable', 'date_format:Y-m-d'],
            'date_to' => ['nullable', 'date_format:Y-m-d', Rule::when($request->filled('date_from'), ['after_or_equal:date_from'])],
            'per_page' => ['nullable', 'integer', 'in:10,25,50'],
        ]);
    }

    /**
     * @param  array{search?: ?string, benefit_type_id?: int|string|null, employee_id?: int|string|null, date_from?: ?string, date_to?: ?string}  $filters
     * @return Builder<BenefitRequest>
     */
    private function filteredRequests(array $filters): Builder
    {
        return BenefitRequest::query()
            ->with([
                'benefitType:id,name,code',
                'employee:id,user_id,emp_num,employee_code',
                'employee.user:id,name',
            ])
            ->when(isset($filters['employee_id']), fn (Builder $query) => $query->where('employee_id', (int) $filters['employee_id']))
            ->when(isset($filters['benefit_type_id']), fn (Builder $query) => $query->where('benefit_type_id', (int) $filters['benefit_type_id']))
            ->when(isset($filters['date_from']), fn (Builder $query) => $query->where('request_date', '>=', $filters['date_from']))
            ->when(isset($filters['date_to']), fn (Builder $query) => $query->where('request_date', '<=', $filters['date_to']))
            ->when(
                filled($filters['search'] ?? null),
                function ($query) use ($filters): void {
                    $search = trim((string) $filters['search']);
                    $employeeIds = Employee::query()
                        ->where(function (Builder $employeeQuery) use ($search): void {
                            $employeeQuery->where('emp_num', 'like', "%{$search}%")
                                ->orWhere('employee_code', 'like', "%{$search}%")
                                ->orWhereHas('user', fn (Builder $userQuery) => $userQuery->where('name', 'like', "%{$search}%"));
                        })
                        ->pluck('id');

                    $query->where(function (Builder $query) use ($search, $employeeIds): void {
                        $query->where('request_no', 'like', "%{$search}%")
                            ->orWhereHas('benefitType', function (Builder $benefitTypeQuery) use ($search): void {
                                $benefitTypeQuery->where('name', 'like', "%{$search}%")
                                    ->orWhere('code', 'like', "%{$search}%");
                            })
                            ->orWhereIn('employee_id', $employeeIds);
                    });
                },
            );
    }

    public function index(Request $request): Response
    {
        $filters = $this->requestFilters($request);
        $query = $this->filteredRequests($filters);
        $statusTotals = $this->buildListingTotals($query);
        $requests = $this->orderedRequests($query, $filters['status'] ?? null)
            ->paginate((int) ($filters['per_page'] ?? 10))
            ->withQueryString()
            ->through(function (BenefitRequest $benefitRequest): array {
                $employee = $this->employeeDetails($benefitRequest);

                return [
                    'id' => $benefitRequest->id,
                    'benefit_type_id' => $benefitRequest->benefit_type_id,
                    'employee_id' => $benefitRequest->employee_id,
                    'request_no' => $benefitRequest->request_no,
                    'request_date' => $benefitRequest->request_date->toDateString(),
                    'remarks' => $benefitRequest->remarks,
                    'status' => $benefitRequest->status,
                    'amount' => $benefitRequest->amount,
                    'net_amount' => $benefitRequest->net_amount,
                    'currency' => $benefitRequest->currency,
                    'is_imported' => $benefitRequest->is_imported,
                    'benefit_type' => [
                        'name' => $benefitRequest->benefitType?->name,
                        'code' => $benefitRequest->benefitType?->code,
                    ],
                    'employee' => [
                        'name' => $employee['name'],
                        'code' => $employee['code'],
                    ],
                ];
            });

        return Inertia::render('benefits/requests/index', [
            'organisations' => Organisation::query()->where('status', 1)->orderBy('org_name')->get(['id', 'org_name']),
            'requests' => $requests,
            'statusTotals' => $statusTotals,
            'employees' => Employee::query()
                ->with('user:id,name')
                ->orderBy('emp_num')
                ->get(['id', 'user_id', 'emp_num'])
                ->map(fn (Employee $employee): array => [
                    'value' => (string) $employee->id,
                    'label' => $employee->user?->name
                        ? "{$employee->user->name} ({$employee->emp_num})"
                        : ($employee->emp_num ?: "Employee #{$employee->id}"),
                ]),
            'benefitTypes' => BenefitType::query()->orderBy('name')->get(['id', 'name', 'code']),
            'filters' => $filters,
        ]);
    }

    /**
     * Build benefit request listing totals grouped by currency.
     *
     * @param  Builder<BenefitRequest>  $query
     * @return list<array{status: string, count: int, amounts: list<array{currency: ?string, amount: string}>}>
     */
    private function buildListingTotals(Builder $query): array
    {
        $rows = (clone $query)->reorder()->get([
            'status',
            'amount',
            'net_amount',
            'currency',
            'request_date',
        ]);

        $buckets = [
            'Total Claims' => ['count' => 0, 'currencies' => []],
            'Total Approved' => ['count' => 0, 'currencies' => []],
            'Total Paid' => ['count' => 0, 'currencies' => []],
            'Total Rejection' => ['count' => 0, 'currencies' => []],
            'Open to Pay' => ['count' => 0, 'currencies' => []],
            'Deductions' => ['count' => 0, 'currencies' => []],
        ];

        $addToBucket = static function (string $label, ?string $currency, float $amount) use (&$buckets): void {
            $curr = $currency ?: 'AED';
            $buckets[$label]['count']++;
            $buckets[$label]['currencies'][$curr] = ($buckets[$label]['currencies'][$curr] ?? 0.0) + $amount;
        };

        $currentYear = now()->year;

        foreach ($rows as $row) {
            $amount = (float) ($row->amount ?? 0);
            $netAmount = (float) ($row->net_amount ?? 0);

            if ($row->request_date?->year === $currentYear) {
                $addToBucket('Total Claims', $row->currency, $amount);
            }

            if (in_array($row->status, [BenefitRequestStatus::Approved->value, BenefitRequestStatus::Paid->value], true)) {
                $addToBucket('Total Approved', $row->currency, $amount);
            }

            if ($row->status === BenefitRequestStatus::Paid->value) {
                $addToBucket('Total Paid', $row->currency, $netAmount);
            } elseif ($row->status === BenefitRequestStatus::Rejected->value) {
                $addToBucket('Total Rejection', $row->currency, $netAmount);
            } elseif ($row->status === BenefitRequestStatus::Approved->value) {
                $addToBucket('Open to Pay', $row->currency, $netAmount);
            }

            if (! in_array($row->status, [BenefitRequestStatus::Rejected->value, BenefitRequestStatus::Submitted->value], true) && $netAmount > 0 && $amount > $netAmount) {
                $addToBucket('Deductions', $row->currency, $amount - $netAmount);
            }
        }

        $result = [];
        foreach ($buckets as $label => $data) {
            ksort($data['currencies']);
            $amounts = [];
            foreach ($data['currencies'] as $currency => $total) {
                $amounts[] = [
                    'currency' => $currency,
                    'amount' => number_format($total, 2, '.', ''),
                ];
            }

            $result[] = [
                'status' => $label,
                'count' => $data['count'],
                'amounts' => $amounts,
            ];
        }

        return $result;
    }

    public function export(Request $request): HttpResponse
    {
        $filters = $this->requestFilters($request);
        $requests = $this->orderedRequests($this->filteredRequests($filters), $filters['status'] ?? null)->get();

        $rows = [['Request number', 'Employee', 'Employee code', 'Benefit', 'Benefit code', 'Request date', 'Status', 'Approved amount', 'Currency']];

        foreach ($requests as $benefitRequest) {
            $employee = $this->employeeDetails($benefitRequest);
            $rows[] = [
                $benefitRequest->request_no,
                $employee['name'],
                $employee['code'],
                $benefitRequest->benefitType?->name,
                $benefitRequest->benefitType?->code,
                $benefitRequest->request_date->toDateString(),
                $benefitRequest->status,
                $benefitRequest->amount === null ? null : (float) $benefitRequest->amount,
                $benefitRequest->currency,
            ];
        }

        return response(Xlsx::write('Benefit Requests', $rows, [24, 30, 18, 30, 22, 16, 16, 18, 12]), 200, [
            'Content-Type' => Xlsx::MIME_TYPE,
            'Content-Disposition' => 'attachment; filename="benefit_requests_'.now()->format('Ymd_His').'.xlsx"',
        ]);
    }

    /**
     * @param  Builder<BenefitRequest>  $query
     * @return Builder<BenefitRequest>
     */
    private function orderedRequests(Builder $query, ?string $status): Builder
    {
        return $query
            ->when($status !== null, fn (Builder $query) => $query->where('status', $status))
            ->orderByDesc('request_date')
            ->orderByDesc('id');
    }

    public function store(
        Request $request,
        BenefitRequestService $benefitRequestService,
    ): RedirectResponse {
        $validated = $request->validate([
            'employee_id' => ['required', 'integer', 'exists:salescrm.employees,id'],
        ]);
        $employee = Employee::query()
            ->where('status', 1)
            ->find((int) $validated['employee_id']);

        if ($employee === null) {
            throw ValidationException::withMessages([
                'employee_id' => ['Select an active employee.'],
            ]);
        }

        $benefitRequest = $benefitRequestService->submitFromRequest(
            $request,
            $employee,
            $this->actorId($request),
        );

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => __('Benefit request submitted on behalf of employee.'),
        ]);

        return to_route('benefit-requests.show', $benefitRequest);
    }

    public function show(BenefitRequest $benefit_request): Response
    {
        $benefit_request->load([
            'benefitType:id,name,code',
            'employee:id,user_id,emp_num,employee_code,designation',
            'employee.user:id,name,email',
            'importedByUser:id,name',
            'documents',
            'approvalStatuses.doneByUser:id,name',
        ]);

        return Inertia::render('benefits/requests/show', [
            'benefitRequest' => [
                'id' => $benefit_request->id,
                'request_no' => $benefit_request->request_no,
                'request_date' => $benefit_request->request_date->toDateString(),
                'remarks' => $benefit_request->remarks,
                'status' => $benefit_request->status,
                'amount' => $benefit_request->amount,
                'currency' => $benefit_request->currency,
                'relationship' => $benefit_request->relationship,
                'is_imported' => $benefit_request->is_imported,
                'imported_by' => $benefit_request->importedByUser?->name,
                'benefit_type' => [
                    'name' => $benefit_request->benefitType?->name,
                    'code' => $benefit_request->benefitType?->code,
                ],
                'employee' => $this->employeeDetails($benefit_request),
                'documents' => $benefit_request->documents->map(fn (BenefitDocument $document): array => [
                    'id' => $document->id,
                    'name' => $document->document_name,
                    'status' => $document->status,
                    'expiry_date' => $document->expiry_date?->toDateString(),
                    'download_url' => route('benefit-requests.documents.download', [
                        'benefit_request' => $benefit_request->id,
                        'benefit_document' => $document->id,
                    ]),
                ])->all(),
                'history' => $benefit_request->approvalStatuses->map(fn ($status): array => [
                    'status' => $status->status,
                    'comments' => $status->comments,
                    'done_on' => $status->done_on->toDateTimeString(),
                    'done_by' => $this->reviewerName($status),
                ])->all(),
            ],
        ]);
    }

    public function approve(
        Request $request,
        BenefitRequest $benefit_request,
        BenefitApprovalService $approvalService,
    ): RedirectResponse {
        $validated = $request->validate([
            'amount' => ['required', 'numeric', 'gt:0', 'decimal:0,2', 'max:9999999999.99'],
            'currency' => ['required', 'string', 'size:3', 'alpha'],
            'comments' => ['nullable', 'string', 'max:2000'],
        ]);

        $approvalService->approve(
            $benefit_request,
            $this->actorId($request),
            (string) $validated['amount'],
            $validated['currency'],
            $validated['comments'] ?? null,
        );

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => __('Benefit request approved.'),
        ]);

        return to_route('benefit-requests.show', $benefit_request);
    }

    public function reject(
        Request $request,
        BenefitRequest $benefit_request,
        BenefitApprovalService $approvalService,
    ): RedirectResponse {
        $validated = $request->validate([
            'comments' => ['required', 'string', 'max:2000'],
        ]);

        $approvalService->reject(
            $benefit_request,
            $this->actorId($request),
            $validated['comments'],
        );

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => __('Benefit request rejected.'),
        ]);

        return to_route('benefit-requests.show', $benefit_request);
    }

    public function complete(
        Request $request,
        BenefitRequest $benefit_request,
        BenefitApprovalService $approvalService,
    ): RedirectResponse {
        $approvalService->complete($benefit_request, $this->actorId($request));

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => __('Benefit request marked paid.'),
        ]);

        return to_route('benefit-requests.show', $benefit_request);
    }

    public function update(Request $request, BenefitRequest $benefit_request): RedirectResponse
    {
        $validated = $request->validate([
            'benefit_type_id' => ['required', 'exists:benefit_types,id'],
            'employee_id' => ['required', 'exists:salescrm.employees,id'],
            'request_date' => ['required', 'date'],
            'amount' => ['nullable', 'numeric', 'min:0', 'decimal:0,2', 'max:9999999999.99'],
            'currency' => ['nullable', 'string', 'max:10'],
            'remarks' => ['nullable', 'string', 'max:2000'],
            'comments' => ['nullable', 'string', 'max:1000'],
        ]);

        $previousAmount = $benefit_request->amount !== null
            ? number_format((float) $benefit_request->amount, 2, '.', '')
            : '0.00';
        $previousCurrency = $benefit_request->currency ?: 'AED';

        $hasAmount = isset($validated['amount']) && $validated['amount'] !== '';
        $newAmount = $hasAmount
            ? number_format((float) $validated['amount'], 2, '.', '')
            : null;
        $newCurrency = $validated['currency'] ?: $previousCurrency;

        $benefit_request->update([
            'benefit_type_id' => $validated['benefit_type_id'],
            'employee_id' => $validated['employee_id'],
            'request_date' => $validated['request_date'],
            'amount' => $hasAmount ? $validated['amount'] : null,
            'currency' => $hasAmount ? $newCurrency : $benefit_request->currency,
            'remarks' => $validated['remarks'] ?? null,
        ]);

        $comment = trim((string) ($validated['comments'] ?? ''));
        if ($comment === '') {
            $newAmountDisplay = $newAmount ?? '0.00';
            $comment = ($previousAmount !== $newAmountDisplay || $previousCurrency !== $newCurrency)
                ? "Previous amount: {$previousCurrency} {$previousAmount} -> New amount: {$newCurrency} {$newAmountDisplay}"
                : 'Benefit request details updated.';
        }

        $benefit_request->approvalStatuses()->create([
            'done_by' => $this->actorId($request),
            'done_on' => now(),
            'comments' => $comment,
            'status' => $benefit_request->status,
            'amount' => (float) ($benefit_request->amount ?? 0),
            'currency' => $benefit_request->currency ?: 'AED',
        ]);

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => __('Benefit request updated.'),
        ]);

        return back();
    }

    public function destroy(BenefitRequest $benefit_request): RedirectResponse
    {
        $paths = DB::transaction(function () use ($benefit_request): array {
            $lockedRequest = BenefitRequest::query()->lockForUpdate()->findOrFail($benefit_request->id);
            $paths = $lockedRequest->documents()->pluck('document_file')->all();
            abort_unless($lockedRequest->delete(), 409, __('Could not delete the benefit request.'));

            return $paths;
        });

        if ($paths !== [] && ! Storage::disk('local')->delete($paths)) {
            Log::warning('Failed to remove files for a deleted benefit request.', [
                'benefit_request_id' => $benefit_request->id,
                'paths' => $paths,
            ]);

            Inertia::flash('toast', [
                'type' => 'error',
                'message' => __('Benefit request deleted, but some attachments could not be removed.'),
            ]);
        } else {
            Inertia::flash('toast', [
                'type' => 'success',
                'message' => __('Benefit request permanently deleted.'),
            ]);
        }

        return to_route('benefit-requests.index');
    }

    public function downloadDocument(
        int $benefit_request,
        int $benefit_document,
    ): StreamedResponse {
        $document = BenefitDocument::query()
            ->where('benefit_request_id', $benefit_request)
            ->findOrFail($benefit_document);

        abort_unless(Storage::disk('local')->exists($document->document_file), 404);

        return Storage::disk('local')->download(
            $document->document_file,
            basename($document->document_file),
        );
    }

    private function actorId(Request $request): int
    {
        $user = $request->user();

        abort_unless($user !== null, 401);

        return (int) $user->getAuthIdentifier();
    }

    /**
     * @return array{name: string, code: string|null, designation: string|null, email: string|null}
     */
    private function employeeDetails(BenefitRequest $benefitRequest): array
    {
        $employee = $benefitRequest->getRelation('employee');

        if (! $employee instanceof Employee) {
            return [
                'name' => 'Employee',
                'code' => null,
                'designation' => null,
                'email' => null,
            ];
        }

        $user = $employee->getRelation('user');

        return [
            'name' => $user instanceof SalesCrmUser ? $user->name : 'Employee',
            'code' => $employee->employee_code ?? $employee->emp_num,
            'designation' => $employee->designation,
            'email' => $user instanceof SalesCrmUser ? $user->email : null,
        ];
    }

    private function reviewerName(BenefitApprovalStatus $approvalStatus): string
    {
        $user = $approvalStatus->getRelation('doneByUser');

        return $user instanceof SalesCrmUser ? $user->name : 'HR';
    }
}
