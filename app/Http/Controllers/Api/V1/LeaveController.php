<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Leave\LeaveApplicationRequest;
use App\Models\EmployeeProfile;
use App\Models\LeaveBalance;
use App\Models\LeavePolicy;
use App\Models\LeaveRequest;
use App\Models\LeaveRequestFile;
use App\Models\LeaveType;
use App\Models\SalesCrm\Employee;
use App\Services\FestivalLeaveService;
use App\Services\LeavePdfGenerationService;
use App\Services\LeaveRequestBalanceService;
use App\Services\LeaveTypeEligibilityService;
use App\Services\LeaveTypeRules;
use App\Services\LeaveValidationService;
use App\Services\Notifications\NotificationService;
use App\Services\WorkFromHomeService;
use App\Support\NotificationModule;
use App\Support\NotificationType;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use OpenApi\Attributes as OA;

class LeaveController extends Controller
{
    public function __construct(
        private readonly FestivalLeaveService $festivalLeaveService,
        private readonly LeaveTypeRules $leaveTypeRules,
        private readonly WorkFromHomeService $workFromHomeService,
        private readonly LeavePdfGenerationService $leavePdfGenerationService,
        private readonly LeaveRequestBalanceService $requestBalances,
    ) {}

    /**
     * Get the metadata for the leave application screen.
     */
    #[OA\Get(
        path: '/api/v1/leaves/meta',
        summary: 'Get profile-eligible leave types, balances and application input requirements',
        description: 'Returns active leave types already filtered by employee gender, religion and marital status. policy contains the displayable annual limit, effective balance tracking, remarks_required and separate requires_attachment_after_days and requires_handover_after_days settings, with defaults when no organisation policy exists. Regular policy thresholds are inclusive; configured special handover thresholds are strict (unpaid requires more than 3 days by default). Special handover settings override the stored policy threshold and flag. Internal unpaid ceilings are never exposed. Each entry in field_definitions has an options array of selectable objects with a key, followed by a festival array. Only the festival_id field lists eligible festivals from the separate festivals endpoint; empty lists are returned as []. Other backend-only policy configuration is omitted. Eligibility, usage limits and balance checks still run during validation and submission.',
        security: [['sanctum' => []]],
        tags: ['Leave Management'],
        responses: [
            new OA\Response(response: 200, description: 'Leave metadata retrieved successfully'),
            new OA\Response(response: 401, description: 'Unauthenticated'),
            new OA\Response(response: 404, description: 'Employee not found'),
        ]
    )]
    #[OA\Get(
        path: '/api/v1/hr/leaves/meta',
        summary: 'Get leave application metadata for the selected employee (HR only)',
        description: 'Same response as employee leave metadata, excluding WFH. Eligibility, balances, policies and field definitions are for the selected employee.',
        security: [['sanctum' => []]],
        tags: ['HR Leave'],
        parameters: [new OA\Parameter(name: 'employee_id', in: 'query', required: true, schema: new OA\Schema(type: 'integer'))],
        responses: [
            new OA\Response(response: 200, description: 'Leave metadata retrieved successfully'),
            new OA\Response(response: 403, description: 'HR role required'),
            new OA\Response(response: 422, description: 'Employee ID is missing or invalid'),
        ]
    )]
    public function meta(Request $request, LeaveTypeEligibilityService $eligibilityService): JsonResponse
    {
        $user = $request->user();
        if (! $user) {
            return $this->errorResponse('Unauthenticated.', 401);
        }

        $employee = $this->applicationEmployee($request);

        if (! $employee) {
            return $this->errorResponse('Employee record not found.', 404);
        }

        $profile = EmployeeProfile::where('employee_id', $employee->id)->first();
        $rawEmployeeGender = $profile?->gender ?? $employee->gender ?? null;
        $rawEmployeeReligion = $profile?->religion;
        $leaveTypes = $eligibilityService->filterEligible(
            LeaveType::query()
                ->with([
                    'policies' => fn ($query) => $query
                        ->where('organisation_id', $employee->organisation_id),
                ])
                ->where('status', 1)
                ->when($request->routeIs('api.v1.hr.leaves.*'), fn (Builder $query) => $query->where('code', '!=', WorkFromHomeService::LEAVE_TYPE_CODE))
                ->get(),
            $rawEmployeeGender,
            $rawEmployeeReligion,
            $profile?->marital_status,
        );

        $balances = LeaveBalance::query()
            ->where('employee_id', $employee->id)
            ->where('year', now()->year)
            ->whereIn('leave_type_id', $leaveTypes->modelKeys())
            ->get()
            ->keyBy('leave_type_id');

        $festivals = $leaveTypes->contains(fn (LeaveType $type): bool => $this->leaveTypeRules->isFestivalLeave($type))
            ? $this->getFestivalsAndHolidaysForEmployee($employee)['festivals']->all()
            : [];

        $typesData = $leaveTypes->map(function (LeaveType $type) use ($employee, $balances, $festivals): array {
            $policy = $type->policyForOrganisation($employee->organisation_id);
            $balance = $balances->get($type->id);

            return [
                'id' => $type->id,
                'leave_name' => $type->leave_name,
                'code' => $type->code,
                'is_paid' => (bool) $type->is_paid,
                'requires_approval' => (bool) $type->requires_approval,
                'field_definitions' => $this->appFieldDefinitions($type, $festivals),
                'balance' => [
                    'total' => $balance ? (float) $balance->allocated : 0,
                    'used' => $balance ? (float) $balance->used : 0,
                    'balance' => $balance ? (float) $balance->balance : 0,
                    'pending' => $balance ? (float) $balance->pending : 0,
                ],
                'policy' => $this->policyInputSettings($type, $policy),
            ];
        });

        return $this->successResponse([
            'employee' => [
                'id' => $employee->id,
                'name' => $employee->user?->name,
                'image_url' => $employee->photoUrl(),
            ],
            'leave_types' => $typesData,
        ]);
    }

    /**
     * Validate the current leave form without creating a leave request.
     */
    #[OA\Post(
        path: '/api/v1/leaves/validate',
        summary: 'Validate leave request details',
        description: 'Returns field_definitions in the same format as leave metadata.',
        security: [['sanctum' => []]],
        tags: ['Leave Management'],
        responses: [
            new OA\Response(response: 200, description: 'Leave request is valid'),
            new OA\Response(response: 401, description: 'Unauthenticated'),
            new OA\Response(response: 404, description: 'Employee record not found'),
            new OA\Response(response: 422, description: 'Validation errors'),
        ]
    )]
    #[OA\Post(
        path: '/api/v1/hr/leaves/validate',
        summary: 'Validate leave for the selected employee (HR only)',
        description: 'Uses the same leave fields and response as employee validation, with employee_id required. No leave is created.',
        security: [['sanctum' => []]],
        requestBody: new OA\RequestBody(required: true, content: new OA\MediaType(
            mediaType: 'multipart/form-data',
            schema: new OA\Schema(
                required: ['employee_id', 'leave_type_id', 'start_date', 'end_date'],
                properties: [
                    new OA\Property(property: 'employee_id', type: 'integer'),
                    new OA\Property(property: 'leave_type_id', type: 'integer'),
                    new OA\Property(property: 'start_date', type: 'string', format: 'date'),
                    new OA\Property(property: 'end_date', type: 'string', format: 'date'),
                    new OA\Property(property: 'request_type', type: 'string', enum: ['fullday', 'firsthalf', 'secondhalf']),
                    new OA\Property(property: 'remarks', type: 'string'),
                    new OA\Property(property: 'certificate', type: 'string', format: 'binary'),
                ],
            ),
        )),
        tags: ['HR Leave'],
        responses: [
            new OA\Response(response: 200, description: 'Leave request is valid'),
            new OA\Response(response: 403, description: 'HR role required'),
            new OA\Response(response: 422, description: 'Validation errors'),
        ]
    )]
    public function validateForm(LeaveApplicationRequest $request, LeaveValidationService $validationService): JsonResponse
    {
        $user = $request->user();
        if (! $user) {
            return $this->errorResponse('Unauthenticated.', 401);
        }

        $validated = $request->validated();
        $employee = isset($validated['employee_id'])
            ? Employee::query()->find($validated['employee_id'])
            : Employee::query()->where('user_id', $user->id)->first();
        if (! $employee) {
            return $this->errorResponse('Employee record not found.', 404);
        }

        $ignoreLeaveRequestId = $validated['ignore_leave_request_id'] ?? null;
        $existing = $ignoreLeaveRequestId === null
            ? null
            : $this->leaveRequests($request)->where('employee_id', $employee->id)->with('details')->findOrFail($ignoreLeaveRequestId);
        if ($existing !== null) {
            $validated = $validationService->dataForUpdate($existing, $validated);
        }

        try {
            $validation = $validationService->validateApplication(
                $employee,
                $validated,
                $request->hasFile('certificate') || ($existing?->files()->exists() ?? false),
                $ignoreLeaveRequestId === null ? null : (int) $ignoreLeaveRequestId,
                true,
                $existing === null
                    || Carbon::parse($validated['start_date'])->toDateString() !== Carbon::parse($existing->start_date)->toDateString()
                    || Carbon::parse($validated['end_date'])->toDateString() !== Carbon::parse($existing->end_date)->toDateString(),
            );
        } catch (ValidationException $exception) {
            return $this->errorResponse($exception->getMessage(), 422, $exception->errors());
        }

        $leaveType = $validation['leave_type'];
        $festivals = $this->leaveTypeRules->isFestivalLeave($leaveType)
            ? $this->getFestivalsAndHolidaysForEmployee($employee)['festivals']->all()
            : [];

        return $this->successResponse([
            'eligible' => true,
            'leave_type_id' => $leaveType->id,
            'leave_type_code' => $leaveType->code,
            'total_days' => $validation['total_days'],
            'attachment_required' => $validation['attachment_required'],
            'handover_required' => $validationService->requiresHandover($leaveType, $validation['policy'], $validation['total_days']),
            'policy' => $this->policyInputSettings($leaveType, $validation['policy']),
            'field_definitions' => $this->appFieldDefinitions($leaveType, $festivals),
            'remarks' => $validation['remarks'],
        ], 'Leave request details are valid.');
    }

    /**
     * @param  list<object>  $festivals
     * @return list<array{key: string, label: string, type: string, required: bool, help: string|null, options: list<array{key: string, label: string, group: string, max_days: int}>, festival: list<object>}>
     */
    private function appFieldDefinitions(LeaveType $leaveType, array $festivals): array
    {
        return array_map(function (array $field) use ($festivals): array {
            $options = [];
            foreach ($field['options'] as $key => $option) {
                $options[] = ['key' => $key, ...$option];
            }

            return [
                ...$field,
                'options' => $options,
                'festival' => $field['key'] === 'festival_id' ? $festivals : [],
            ];
        }, $this->leaveTypeRules->fieldDefinitions($leaveType));
    }

    /**
     * @return array{annual_limit: int|null, allow_balance: bool, remarks_required: bool, requires_attachment_after_days: int|null, requires_handover_after_days: int|null, requires_weekend_document: bool, requires_attachment: bool, requires_handover: bool}
     */
    private function policyInputSettings(LeaveType $leaveType, ?LeavePolicy $policy): array
    {
        $requirements = $this->leaveTypeRules->applicationRequirements($leaveType);
        $handoverThreshold = $requirements['handover_after_days'];

        return [
            'annual_limit' => $this->leaveTypeRules->visibleAnnualLimit($leaveType, $policy),
            'allow_balance' => $this->leaveTypeRules->allowsBalance($leaveType, $policy),
            'remarks_required' => $requirements['remarks_required'],
            'requires_attachment_after_days' => $policy?->requires_document_after_days,
            'requires_handover_after_days' => $handoverThreshold ?? $policy?->requires_document_after_days,
            'requires_weekend_document' => (bool) ($policy?->requires_weekend_document ?? false),
            'requires_attachment' => (bool) ($policy?->requires_attachment ?? false),
            'requires_handover' => $handoverThreshold !== null || (bool) ($policy?->requires_handover ?? false),
        ];
    }

    /**
     * Get eligible festivals and holidays for the employee, optionally filtered by month and year.
     */
    public function festivals(Request $request)
    {
        $user = $request->user();
        if (! $user) {
            return $this->errorResponse('Unauthenticated.', 401);
        }

        $employee = $this->applicationEmployee($request);
        if (! $employee) {
            return $this->errorResponse('Employee record not found.', 404);
        }

        [$month, $year] = $this->parseMonthAndYear(
            $request->query('month') ?? $request->input('month'),
            $request->query('year') ?? $request->input('year')
        );

        $data = $this->getFestivalsAndHolidaysForEmployee($employee, $month, $year);

        // Fetch leaves applied by this employee for this month/year (excluding rejected leaves)
        $leavesQuery = $this->leaveRequests($request)->with('leaveType:id,leave_name,code,is_paid')
            ->where('employee_id', $employee->id)
            ->where('status', '!=', 'rejected');

        if ($month && $year) {
            $startOfMonth = Carbon::create($year, $month, 1)->startOfMonth()->toDateString();
            $endOfMonth = Carbon::create($year, $month, 1)->endOfMonth()->toDateString();

            $leavesQuery->where(function ($q) use ($startOfMonth, $endOfMonth) {
                $q->where(function ($sub) use ($startOfMonth, $endOfMonth) {
                    $sub->whereDate('start_date', '<=', $endOfMonth)
                        ->where(function ($inner) use ($startOfMonth) {
                            $inner->whereDate('end_date', '>=', $startOfMonth)
                                ->orWhereNull('end_date');
                        });
                });
            });
        } elseif ($month) {
            $leavesQuery->where(function ($q) use ($month) {
                $q->whereMonth('start_date', $month)
                    ->orWhereMonth('end_date', $month);
            });
        } elseif ($year) {
            $leavesQuery->where(function ($q) use ($year) {
                $q->whereYear('start_date', $year)
                    ->orWhereYear('end_date', $year);
            });
        }

        $appliedLeaves = $leavesQuery
            ->orderBy('start_date', 'asc')
            ->get()
            ->map(fn (LeaveRequest $leave): array => [
                'id' => $leave->id,
                'leave_type_id' => $leave->leave_type_id,
                'leave_type_name' => $leave->leaveType?->leave_name,
                'leave_type_code' => $leave->leaveType?->code,
                'leave_type' => $leave->leaveType ? [
                    'id' => $leave->leaveType->id,
                    'leave_name' => $leave->leaveType->leave_name,
                    'code' => $leave->leaveType->code,
                    'is_paid' => (bool) $leave->leaveType->is_paid,
                ] : null,
                'start_date' => $leave->start_date ? Carbon::parse($leave->start_date)->format('Y-m-d') : null,
                'end_date' => $leave->end_date ? Carbon::parse($leave->end_date)->format('Y-m-d') : null,
                'total_days' => (float) $leave->total_days,
                'status' => $leave->status,
                'remarks' => $leave->remarks,
                'created_at' => $leave->created_at?->format('Y-m-d H:i:s'),
            ]);

        $data['month'] = $month;
        $data['year'] = $year;
        $data['leaves'] = $appliedLeaves;

        return $this->successResponse($data);
    }

    /**
     * Submit a new leave request.
     */
    #[OA\Post(
        path: '/api/v1/leaves',
        summary: 'Submit a new leave request',
        security: [['sanctum' => []]],
        tags: ['Leave Management'],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\MediaType(
                mediaType: 'multipart/form-data',
                schema: new OA\Schema(
                    required: ['leave_type_id', 'start_date', 'end_date'],
                    properties: [
                        new OA\Property(property: 'leave_type_id', type: 'integer'),
                        new OA\Property(property: 'festival_id', type: 'integer', description: 'Required for Festival Leave. Must identify an eligible active festival whose date range contains the requested leave dates.'),
                        new OA\Property(property: 'start_date', type: 'string', format: 'date'),
                        new OA\Property(property: 'end_date', type: 'string', format: 'date'),
                        new OA\Property(property: 'request_type', type: 'string', enum: ['fullday', 'firsthalf', 'secondhalf']),
                        new OA\Property(property: 'reason', type: 'string'),
                        new OA\Property(property: 'due_date', type: 'string', format: 'date', description: 'Required for Maternity Leave.'),
                        new OA\Property(property: 'family_relationship', type: 'string', description: 'Required for Compassionate Leave. Use the key property of an option from the family_relationship field definition in leave metadata. Group A allows up to 5 leave days; Group B allows up to 3 leave days per request.'),
                        new OA\Property(property: 'child_birth_date', type: 'string', format: 'date', description: "Required for Parental Leave. The leave start date must be within six months of the child's birth."),
                        new OA\Property(property: 'handover_person_id', type: 'integer'),
                        new OA\Property(property: 'handover_other_name', type: 'string'),
                        new OA\Property(property: 'handover_other_organisation', type: 'string'),
                        new OA\Property(property: 'handover_other_designation', type: 'string'),
                        new OA\Property(property: 'handover_other_contact_number', type: 'string'),
                        new OA\Property(
                            property: 'handover_description',
                            type: 'string',
                            description: 'JSON-encoded list of task strings, for example ["Cover inbox", "Review approvals"]. Legacy plain-text descriptions are still accepted.',
                        ),
                        new OA\Property(property: 'emergency_contact_no', type: 'string', description: 'Digits only, with an optional leading +.'),
                        new OA\Property(property: 'local_contact_no', type: 'string', description: 'Required for Annual Leave. Must be 7-20 characters, digits only with an optional leading +.'),
                        new OA\Property(property: 'traveling_outside_country', type: 'boolean', description: 'Required for Annual Leave. When true, destination and travel_contact_no are required.'),
                        new OA\Property(property: 'destination', type: 'string', description: 'Destination of vacation; required for Annual Leave when travelling outside the country.'),
                        new OA\Property(property: 'travel_contact_no', type: 'string', description: 'Digits only, with an optional leading +.'),
                        new OA\Property(property: 'ticket_status', type: 'string', enum: ['ticket', 'no_ticket'], description: 'Required for Annual Leave.'),
                        new OA\Property(property: 'certificate', type: 'string', format: 'binary', description: 'Supporting document required by the leave policy. Sick Leave also requires it when an active holiday falls within the leave range or on the immediately preceding or following calendar day.'),
                        new OA\Property(property: 'handover_giver_signature', type: 'string', format: 'binary', description: 'Optional signature image of the person handing over work.'),
                        new OA\Property(property: 'handover_receiver_signature', type: 'string', format: 'binary', description: 'Optional signature image of the person receiving work.'),
                        new OA\Property(property: 'files', type: 'array', items: new OA\Items(type: 'string', format: 'binary')),
                    ]
                )
            )
        ),
        responses: [
            new OA\Response(response: 201, description: 'Leave request submitted successfully'),
            new OA\Response(response: 401, description: 'Unauthenticated'),
            new OA\Response(response: 422, description: 'Validation error'),
        ]
    )]
    public function store(LeaveApplicationRequest $request, LeaveValidationService $validationService): JsonResponse
    {
        $afterTransaction = null;
        $response = DB::transaction(fn (): JsonResponse => $this->storeApplication($request, $validationService, $afterTransaction));

        if ($afterTransaction !== null) {
            $afterTransaction();
        }

        return $response;
    }

    /**
     * @param  (callable(): void)|null  $afterTransaction
     */
    private function storeApplication(
        LeaveApplicationRequest $request,
        LeaveValidationService $validationService,
        ?callable &$afterTransaction = null,
    ): JsonResponse {
        $user = $request->user();
        if (! $user) {
            return $this->errorResponse('Unauthenticated.', 401);
        }

        $employee = Employee::where('user_id', $user->id)->first();
        if (! $employee) {
            return $this->errorResponse('Employee record not found.', 404);
        }

        $validated = $request->validated();
        try {
            $validation = $validationService->validateApplication(
                $employee,
                $validated,
                $request->hasFile('certificate')
            );
        } catch (ValidationException $e) {
            return $this->errorResponse($e->getMessage(), 422, $e->errors());
        }
        $leaveType = $validation['leave_type'];
        $policy = $validation['policy'];
        $startDate = $validation['start_date'];
        $endDate = $validation['end_date'];
        $requestType = $validation['request_type'];
        $totalDays = $validation['total_days'];
        $remarks = $validation['remarks'];
        $requiresApproval = (bool) $leaveType->requires_approval;
        $initialStatus = $requiresApproval ? 'applied' : 'approved';

        $leaveRequest = LeaveRequest::create([
            'employee_id' => $employee->id,
            'leave_type_id' => $leaveType->id,
            'request_type' => $requestType,
            'start_date' => $startDate->toDateString(),
            'end_date' => $endDate->toDateString(),
            'total_days' => $totalDays,
            'remarks' => $remarks,
            'status' => $initialStatus,
            'created_by' => $user->id,
        ]);

        $leaveRequest->histories()->create([
            'action_type' => $initialStatus,
            'remarks' => $requiresApproval
                ? LeaveRequestBalanceService::API_SUBMITTED
                : 'Automatically approved because this leave type does not require approval.',
            'done_by' => $user->id,
            'action_on' => now(),
        ]);

        if ($request->hasFile('certificate')) {
            $path = $request->file('certificate')->store('leave-certificates', 'public');

            LeaveRequestFile::create([
                'leave_request_id' => $leaveRequest->id,
                'file_path' => $path,
                'original_name' => $request->file('certificate')->getClientOriginalName(),
                'mime_type' => $request->file('certificate')->getMimeType(),
                'size' => $request->file('certificate')->getSize(),
                'uploaded_by' => $user->id,
                'uploaded_date' => now(),
            ]);
        }

        // Store signature oath if uploaded as image file
        if ($request->hasFile('signature')) {
            $signaturePath = $request->file('signature')->store('leave-signatures', 'public');

            $leaveRequest->details()->create([
                'field_name' => 'Signature',
                'field_key' => 'signature_path',
                'field_value' => $signaturePath,
            ]);
        }
        $this->storeHandoverSignatures($leaveRequest, $request);

        // Store explicit declaration text or status if provided
        if ($request->filled('declaration')) {
            $leaveRequest->details()->create([
                'field_name' => 'Declaration',
                'field_key' => 'declaration_text',
                'field_value' => (string) $request->input('declaration'),
            ]);
        }

        // Store handover details if required
        if ($validationService->requiresHandover($leaveType, $policy, $totalDays)) {
            $details = [
                ['field_name' => 'Handover Description', 'field_key' => 'handover_description', 'field_value' => (string) $request->input('handover_description')],
            ];

            if ($request->filled('handover_person_id')) {
                array_unshift($details, [
                    'field_name' => 'Handover Person ID',
                    'field_key' => 'handover_person_id',
                    'field_value' => (string) $request->input('handover_person_id'),
                ]);
            } else {
                foreach ([
                    'handover_other_name' => 'Other Handover Name',
                    'handover_other_organisation' => 'Other Handover Organisation',
                    'handover_other_designation' => 'Other Handover Designation',
                    'handover_other_contact_number' => 'Other Handover Contact Number',
                ] as $fieldKey => $fieldName) {
                    $details[] = [
                        'field_name' => $fieldName,
                        'field_key' => $fieldKey,
                        'field_value' => (string) $request->input($fieldKey),
                    ];
                }
            }

            if ($request->filled('emergency_contact_no')) {
                $details[] = ['field_name' => 'Emergency Contact No', 'field_key' => 'emergency_contact_no', 'field_value' => (string) $request->input('emergency_contact_no')];
            }

            if ($leaveType->code !== 'ANNUAL') {
                if (filter_var($request->input('traveling_outside_country'), FILTER_VALIDATE_BOOLEAN)) {
                    $details[] = ['field_name' => 'Traveling Outside Country', 'field_key' => 'traveling_outside_country', 'field_value' => 'Yes'];
                    $details[] = ['field_name' => 'Destination', 'field_key' => 'destination', 'field_value' => (string) $request->input('destination')];
                    $details[] = ['field_name' => 'Travel Contact No', 'field_key' => 'travel_contact_no', 'field_value' => (string) $request->input('travel_contact_no')];
                } else {
                    $details[] = ['field_name' => 'Declaration Signed', 'field_key' => 'declaration_signed', 'field_value' => 'Yes'];
                }
            }

            foreach ($details as $detail) {
                $leaveRequest->details()->create($detail);
            }
        }

        $validationService->syncLeaveTypeDetails($leaveRequest, $leaveType, $validated);

        $workFromHomeSchedule = $validation['wfh_schedule'];
        if ($workFromHomeSchedule !== null) {
            $this->workFromHomeService->linkRequestToSchedule($leaveRequest, $workFromHomeSchedule);
            $this->workFromHomeService->applyRequestBalanceTransition(
                $leaveRequest,
                '',
                0,
                null,
                $initialStatus,
                $totalDays,
                (int) $workFromHomeSchedule->id,
            );
        } elseif ($initialStatus === 'applied') {
            $this->requestBalances->reservePending($leaveRequest, $leaveType, $policy);
        } else {
            $this->requestBalances->deductApproved($leaveRequest, $leaveType, $policy);
        }

        if ($initialStatus === 'approved') {
            $this->leavePdfGenerationService->generateIfAvailable($leaveRequest, (int) $user->id);
        }

        $isWfh = $workFromHomeSchedule !== null || $this->workFromHomeService->isWorkFromHomeType($leaveType);
        $module = $isWfh ? NotificationModule::Wfh : NotificationModule::Leave;
        $employeeName = $user->name ?? $employee->emp_num ?? 'An employee';
        $startFormatted = $startDate->format('d M Y');
        $endFormatted = $endDate->format('d M Y');
        $handoverPersonId = $request->filled('handover_person_id')
            ? (int) $request->input('handover_person_id')
            : null;
        $leaveTypeName = $leaveType->leave_name;
        $userId = (int) $user->id;
        $employeeId = (int) $employee->id;
        $leaveId = (int) $leaveRequest->id;

        if ($initialStatus === 'applied') {
            $afterTransaction = static function () use (
                $isWfh,
                $module,
                $employeeName,
                $leaveTypeName,
                $startFormatted,
                $endFormatted,
                $leaveId,
                $userId,
                $employeeId,
            ): void {
                app(NotificationService::class)->notifyRoles(
                    roles: ['hr', 'admin'],
                    event: $isWfh ? NotificationType::WfhSubmitted : NotificationType::LeaveSubmitted,
                    module: $module,
                    title: $isWfh ? 'New WFH Request' : 'New Leave Request',
                    body: "{$employeeName} submitted a {$leaveTypeName} request ({$startFormatted} – {$endFormatted}).",
                    entityId: $leaveId,
                    route: "/leave-requests/{$leaveId}",
                    excludeUserId: $userId,
                    actorName: $employeeName,
                    employeeId: $employeeId,
                );
            };
        } elseif ($handoverPersonId !== null) {
            $afterTransaction = static function () use (
                $handoverPersonId,
                $employeeName,
                $startFormatted,
                $endFormatted,
                $leaveId,
            ): void {
                app(NotificationService::class)->notifyEmployee(
                    employee: $handoverPersonId,
                    event: NotificationType::LeaveHandoverAssigned,
                    module: NotificationModule::Leave,
                    title: 'Handover Cover Assigned',
                    body: "You are assigned as handover cover for {$employeeName} ({$startFormatted} – {$endFormatted}).",
                    entityId: $leaveId,
                    route: "/leave-requests/{$leaveId}",
                    actorName: $employeeName,
                );
            };
        }

        return $this->successResponse(
            $leaveRequest->load(['files', 'details', 'leaveType']),
            'Leave request submitted successfully.',
            201
        );
    }

    private function storeHandoverSignatures(LeaveRequest $leaveRequest, Request $request): void
    {
        foreach ([
            'handover_giver_signature' => [
                'field_key' => 'handover_giver_signature_path',
                'field_name' => 'Person Handing Over Signature',
            ],
            'handover_receiver_signature' => [
                'field_key' => 'handover_receiver_signature_path',
                'field_name' => 'Person Receiving Work Signature',
            ],
        ] as $input => $detail) {
            if (! $request->hasFile($input)) {
                continue;
            }

            $path = $request->file($input)->store('leave-signatures/handover', 'public');
            $this->updateLeaveRequestDetail($leaveRequest, $detail['field_key'], $detail['field_name'], $path);
        }
    }

    /**
     * Update an applied leave request belonging to the authenticated employee.
     */
    #[OA\Patch(
        path: '/api/v1/leaves/{id}',
        summary: 'Update an applied leave request',
        security: [['sanctum' => []]],
        tags: ['Leave Management'],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Leave request updated successfully'),
            new OA\Response(response: 401, description: 'Unauthenticated'),
            new OA\Response(response: 404, description: 'Leave request not found'),
            new OA\Response(response: 422, description: 'Validation error'),
        ]
    )]
    public function update(LeaveApplicationRequest $request, int|string $id, LeaveValidationService $validationService): JsonResponse
    {
        return DB::transaction(fn (): JsonResponse => $this->updateApplication($request, $id, $validationService));
    }

    private function updateApplication(LeaveApplicationRequest $request, int|string $id, LeaveValidationService $validationService): JsonResponse
    {
        $user = $request->user();
        if (! $user) {
            return $this->errorResponse('Unauthenticated.', 401);
        }

        $employee = Employee::where('user_id', $user->id)->first();
        if (! $employee) {
            return $this->errorResponse('Employee record not found.', 404);
        }

        $leaveRequest = $this->requestBalances->lockRequest(
            $this->leaveRequests($request)->with('details')->where('employee_id', $employee->id),
            $id,
        );

        if (! $leaveRequest) {
            return $this->errorResponse('Leave request not found.', 404);
        }

        if ($leaveRequest->status !== 'applied') {
            return $this->errorResponse(
                'Only leave requests with applied status can be edited.',
                422,
                ['status' => ['Only leave requests with applied status can be edited.']],
            );
        }

        $validated = $request->validated();

        if (
            isset($validated['leave_type_id'])
            && (int) $validated['leave_type_id'] !== (int) $leaveRequest->leave_type_id
        ) {
            return $this->errorResponse(
                'Leave type cannot be changed after the request is created.',
                422,
                ['leave_type_id' => ['Leave type cannot be changed after the request is created.']],
            );
        }

        $validationData = $validationService->dataForUpdate($leaveRequest, $validated);

        try {
            $validation = $validationService->validateApplication(
                $employee,
                $validationData,
                $request->hasFile('certificate') || $leaveRequest->files()->exists(),
                (int) $leaveRequest->id,
                true,
                Carbon::parse($validationData['start_date'])->toDateString() !== Carbon::parse($leaveRequest->start_date)->toDateString()
                    || Carbon::parse($validationData['end_date'])->toDateString() !== Carbon::parse($leaveRequest->end_date)->toDateString(),
            );
        } catch (ValidationException $e) {
            return $this->errorResponse($e->getMessage(), 422, $e->errors());
        }
        $leaveType = $validation['leave_type'];

        if (! $request->exists('remarks')) {
            $validation['remarks'] = $leaveRequest->remarks;
        }

        $oldTotalDays = (float) $leaveRequest->total_days;
        $oldScheduleId = $this->workFromHomeService->isWorkFromHomeType($leaveType)
            ? $this->workFromHomeService->scheduleIdForRequest($leaveRequest)
            : null;
        $workFromHomeSchedule = $validation['wfh_schedule'];

        DB::transaction(function () use (
            $request,
            $user,
            $leaveRequest,
            $validation,
            $validationData,
            $validationService,
            $leaveType,
            $oldTotalDays,
            $oldScheduleId,
            $workFromHomeSchedule,
        ): void {
            if ($workFromHomeSchedule === null) {
                $this->requestBalances->releasePending($leaveRequest);
            }

            $leaveRequest->update([
                'start_date' => $validation['start_date']->toDateString(),
                'end_date' => $validation['end_date']->toDateString(),
                'request_type' => $validation['request_type'],
                'total_days' => $validation['total_days'],
                'remarks' => $validation['remarks'],
            ]);

            if ($workFromHomeSchedule !== null) {
                $this->workFromHomeService->linkRequestToSchedule($leaveRequest, $workFromHomeSchedule);
                $this->workFromHomeService->applyRequestBalanceTransition(
                    $leaveRequest,
                    'applied',
                    $oldTotalDays,
                    $oldScheduleId,
                    'applied',
                    (float) $validation['total_days'],
                    (int) $workFromHomeSchedule->id,
                );
            } else {
                $this->requestBalances->reservePending($leaveRequest, $leaveType, $validation['policy']);
            }

            if ($validationService->requiresHandover($leaveType, $validation['policy'], $validation['total_days'])) {
                $hasEmployeeHandover = ! empty($validationData['handover_person_id']);
                $handoverFields = [
                    'handover_person_id' => ['Handover Person ID', $validationData['handover_person_id'] ?? null],
                    'handover_description' => ['Handover Description', $validationData['handover_description'] ?? null],
                    'handover_other_name' => ['Other Handover Name', $hasEmployeeHandover ? null : ($validationData['handover_other_name'] ?? null)],
                    'handover_other_organisation' => ['Other Handover Organisation', $hasEmployeeHandover ? null : ($validationData['handover_other_organisation'] ?? null)],
                    'handover_other_designation' => ['Other Handover Designation', $hasEmployeeHandover ? null : ($validationData['handover_other_designation'] ?? null)],
                    'handover_other_contact_number' => ['Other Handover Contact Number', $hasEmployeeHandover ? null : ($validationData['handover_other_contact_number'] ?? null)],
                ];

                foreach ($handoverFields as $fieldKey => [$fieldName, $value]) {
                    $this->updateLeaveRequestDetail($leaveRequest, $fieldKey, $fieldName, $value);
                }
            }

            $detailUpdates = [
                'emergency_contact_no' => ['Emergency Contact No', 'emergency_contact_no'],
                'travel_contact_no' => ['Travel Contact No', 'travel_contact_no'],
                'destination' => ['Destination', 'destination'],
                'declaration' => ['Declaration', 'declaration_text'],
            ];

            foreach ($detailUpdates as $input => [$label, $key]) {
                if ($request->exists($input)) {
                    $this->updateLeaveRequestDetail(
                        $leaveRequest,
                        $key,
                        $label,
                        $request->input($input),
                    );
                }

            }

            $validationService->syncLeaveTypeDetails($leaveRequest, $leaveType, $validationData);

            if ($request->exists('traveling_outside_country') && $leaveType->code !== 'ANNUAL') {
                if ($request->boolean('traveling_outside_country')) {
                    $this->updateLeaveRequestDetail($leaveRequest, 'traveling_outside_country', 'Traveling Outside Country', 'Yes');
                } else {
                    $leaveRequest->details()
                        ->whereIn('field_key', ['traveling_outside_country', 'destination', 'travel_contact_no'])
                        ->delete();
                    $this->updateLeaveRequestDetail($leaveRequest, 'declaration_signed', 'Declaration Signed', 'Yes');
                }
            }

            if ($request->hasFile('certificate')) {
                $path = $request->file('certificate')->store('leave-certificates', 'public');
                $leaveRequest->files()->create([
                    'file_path' => $path,
                    'uploaded_by' => $user->id,
                    'uploaded_date' => now(),
                ]);
            }

            if ($request->hasFile('signature')) {
                $signaturePath = $request->file('signature')->store('leave-signatures', 'public');
                $this->updateLeaveRequestDetail($leaveRequest, 'signature_path', 'Signature', $signaturePath);
            }
            $this->storeHandoverSignatures($leaveRequest, $request);

            $leaveRequest->histories()->create([
                'action_type' => 'applied',
                'remarks' => LeaveRequestBalanceService::API_UPDATED,
                'done_by' => $user->id,
                'action_on' => now(),
            ]);
        });

        return $this->successResponse(
            $leaveRequest->fresh()->load(['files', 'details', 'leaveType']),
            'Leave request updated successfully.',
        );
    }

    private function updateLeaveRequestDetail(
        LeaveRequest $leaveRequest,
        string $fieldKey,
        string $fieldName,
        mixed $value,
    ): void {
        if ($value === null || $value === '') {
            $leaveRequest->details()->where('field_key', $fieldKey)->delete();

            return;
        }

        $leaveRequest->details()->updateOrCreate(
            ['field_key' => $fieldKey],
            ['field_name' => $fieldName, 'field_value' => (string) $value],
        );
    }

    /**
     * Get the leave history (requests) for the authenticated employee.
     */
    #[OA\Get(
        path: '/api/v1/leaves',
        summary: 'Get leave requests history',
        security: [['sanctum' => []]],
        tags: ['Leave Management'],
        parameters: [
            new OA\Parameter(name: 'status', in: 'query', schema: new OA\Schema(type: 'string')),
            new OA\Parameter(name: 'year', in: 'query', schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Leave requests retrieved successfully'),
            new OA\Response(response: 401, description: 'Unauthenticated'),
        ]
    )]
    public function index(Request $request)
    {
        $user = $request->user();
        if (! $user) {
            return $this->errorResponse('Unauthenticated.', 401);
        }

        $employee = Employee::where('user_id', $user->id)->first();
        if (! $employee) {
            return $this->errorResponse('Employee record not found.', 404);
        }

        $query = $this->leaveRequests($request)->with('leaveType:id,leave_name')
            ->where('employee_id', $employee->id)
            ->orderBy('created_at', 'desc');

        // Optional filters
        if ($request->filled('leave_type_id')) {
            $query->where('leave_type_id', $request->leave_type_id);
        }

        [$filterMonth, $filterYear] = $this->parseMonthAndYear(
            $request->query('month') ?? $request->input('month'),
            $request->query('year') ?? $request->input('year')
        );

        if ($filterYear) {
            $query->whereYear('created_at', $filterYear);
        }

        if ($filterMonth) {
            $query->whereMonth('created_at', $filterMonth);
        }

        if ($request->filled('start_date') && $request->filled('end_date')) {
            $query->whereBetween('start_date', [$request->start_date, $request->end_date]);
        }

        $leaveRequests = $query->paginate(15);

        $extra = [];
        if ($request->filled('month') || $request->boolean('include_festivals') || $request->boolean('include_holidays')) {
            $festivalData = $this->getFestivalsAndHolidaysForEmployee($employee, $filterMonth, $filterYear);
            $extra['festivals'] = $festivalData['festivals'];
            $extra['holidays'] = $festivalData['holidays'];
        }

        return $this->successPaginatedResponse($leaveRequests, 'leave_requests', 'Success', 200, $extra);
    }

    /**
     * List non-WFH leave requests across employees for HR review.
     */
    #[OA\Get(
        path: '/api/v1/hr/leaves',
        summary: 'List all non-WFH leave requests for HR review',
        security: [['sanctum' => []]],
        tags: ['HR Leave'],
        parameters: [
            new OA\Parameter(name: 'employee_id', in: 'query', schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'employee_name', in: 'query', schema: new OA\Schema(type: 'string')),
            new OA\Parameter(name: 'status', in: 'query', schema: new OA\Schema(type: 'string', enum: ['applied', 'approved', 'rejected', 'cancelled'])),
            new OA\Parameter(name: 'start_date', in: 'query', description: 'Requests ending on or after this date', schema: new OA\Schema(type: 'string', format: 'date')),
            new OA\Parameter(name: 'end_date', in: 'query', description: 'Requests starting on or before this date', schema: new OA\Schema(type: 'string', format: 'date')),
            new OA\Parameter(name: 'page', in: 'query', schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Paginated non-WFH leave requests retrieved successfully'),
            new OA\Response(response: 403, description: 'HR, Admin, or Finance role required'),
            new OA\Response(response: 422, description: 'Invalid filters'),
        ]
    )]
    public function hrIndex(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'employee_id' => ['nullable', 'integer', 'exists:salescrm.employees,id'],
            'employee_name' => ['nullable', 'string', 'max:255'],
            'status' => ['nullable', Rule::in(config('params.leave_request.statuses'))],
            'start_date' => ['nullable', 'date'],
            'end_date' => ['nullable', 'date'],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);
        $employeeIdsByName = isset($filters['employee_name'])
            ? Employee::query()
                ->whereHas('user', fn (Builder $query) => $query->where('name', 'like', '%'.$filters['employee_name'].'%'))
                ->pluck('id')
            : null;

        $leaveRequests = LeaveRequest::query()
            ->with([
                'employee:id,user_id,employee_code,image_url',
                'employee.user:id,name',
                'leaveType:id,leave_name,is_paid,code',
            ])
            ->whereHas(
                'leaveType',
                fn (Builder $query) => $query->where('code', '!=', WorkFromHomeService::LEAVE_TYPE_CODE),
            )
            ->when(isset($filters['employee_id']), fn (Builder $query) => $query->where('employee_id', $filters['employee_id']))
            ->when($employeeIdsByName !== null, fn (Builder $query) => $query->whereIn('employee_id', $employeeIdsByName))
            ->when(isset($filters['status']), fn (Builder $query) => $query->where('status', $filters['status']))
            ->when(isset($filters['start_date']), fn (Builder $query) => $query->whereDate('end_date', '>=', $filters['start_date']))
            ->when(isset($filters['end_date']), fn (Builder $query) => $query->whereDate('start_date', '<=', $filters['end_date']))
            ->orderByDesc('id')
            ->paginate(15)
            ->withQueryString();

        return $this->successPaginatedResponse(
            $leaveRequests,
            'leave_requests',
            'Leave requests retrieved successfully.',
        );
    }

    #[OA\Get(
        path: '/api/v1/leaves/{id}',
        summary: 'Get leave request details',
        description: 'Get details of a single leave request for the authenticated employee.',
        security: [['sanctum' => []]],
        tags: ['Leave Management'],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Leave request details retrieved successfully'),
            new OA\Response(response: 401, description: 'Unauthenticated'),
            new OA\Response(response: 404, description: 'Leave request not found'),
        ]
    )]
    #[OA\Get(
        path: '/api/v1/hr/leaves/{id}',
        summary: 'Get non-WFH leave request details for HR review',
        description: 'HR, Admin, and Finance users can retrieve a non-WFH leave request for any employee.',
        security: [['sanctum' => []]],
        tags: ['HR Leave'],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Leave request details retrieved successfully'),
            new OA\Response(response: 401, description: 'Unauthenticated'),
            new OA\Response(response: 403, description: 'HR, Admin, or Finance role required'),
            new OA\Response(response: 404, description: 'Leave request not found'),
        ]
    )]
    public function show(Request $request, int|string $id): JsonResponse
    {
        $user = $request->user();
        if (! $user) {
            return $this->errorResponse('Unauthenticated.', 401);
        }

        $leaveRequests = $this->leaveRequests($request);
        if (! $request->routeIs('api.v1.hr.leaves.show')) {
            $employee = Employee::where('user_id', $user->id)->first();
            if (! $employee) {
                return $this->errorResponse('Employee record not found.', 404);
            }

            $leaveRequests->where('employee_id', $employee->id);
        }

        $leaveRequest = $leaveRequests->with([
            'leaveType:id,leave_name,code,is_paid,requires_approval',
            'files',
            'details',
            'histories' => function ($query) {
                $query->orderBy('action_on', 'asc');
            },
            'histories.doneBy:id,name,email',
            'approvals' => function ($query) {
                $query->orderBy('approved_date', 'asc');
            },
            'approvals.approver:id,name,email',
        ])->find($id);

        if (! $leaveRequest) {
            return $this->errorResponse('Leave request not found.', 404);
        }

        $files = $leaveRequest->files->map(function ($file) {
            return [
                'id' => $file->id,
                'file_path' => $file->file_path,
                'file_url' => asset('storage/'.$file->file_path),
                'original_name' => $file->original_name ?? basename($file->file_path),
                'mime_type' => $file->mime_type ?? null,
                'size' => $file->size ?? null,
                'uploaded_date' => $file->uploaded_date?->toIso8601String(),
            ];
        });

        $details = $leaveRequest->details->map(function ($detail) {
            $item = [
                'id' => $detail->id,
                'field_name' => $detail->field_name,
                'field_key' => $detail->field_key,
                'field_value' => $detail->field_value,
            ];

            if (str_ends_with($detail->field_key, 'signature_path') && ! empty($detail->field_value)) {
                $item['file_url'] = asset('storage/'.$detail->field_value);
            }

            return $item;
        });

        $histories = $leaveRequest->histories->map(function ($history) {
            return [
                'id' => $history->id,
                'action_type' => $history->action_type,
                'remarks' => $history->remarks,
                'action_on' => $history->action_on?->toIso8601String(),
                'done_by' => $history->doneBy ? [
                    'id' => $history->doneBy->id,
                    'name' => $history->doneBy->name,
                    'email' => $history->doneBy->email,
                ] : null,
            ];
        });

        $approvals = $leaveRequest->approvals->map(function ($approval) {
            return [
                'id' => $approval->id,
                'approval_level' => $approval->approval_level,
                'approver_id' => $approval->approver_id,
                'remarks' => $approval->remarks,
                'approved_date' => $approval->approved_date?->toIso8601String(),
                'approver' => $approval->approver ? [
                    'id' => $approval->approver->id,
                    'name' => $approval->approver->name,
                    'email' => $approval->approver->email,
                ] : null,
            ];
        });

        $signatureDetail = $leaveRequest->details->firstWhere('field_key', 'signature_path');
        $signatureUrl = $signatureDetail && ! empty($signatureDetail->field_value)
            ? asset('storage/'.$signatureDetail->field_value)
            : null;

        return $this->successResponse([
            'id' => $leaveRequest->id,
            'employee_id' => $leaveRequest->employee_id,
            'leave_type_id' => $leaveRequest->leave_type_id,
            'leave_type' => $leaveRequest->leaveType,
            'request_type' => $leaveRequest->request_type ?? 'fullday',
            'start_date' => $leaveRequest->start_date?->format('Y-m-d'),
            'end_date' => $leaveRequest->end_date?->format('Y-m-d'),
            'total_days' => $leaveRequest->total_days,
            'remarks' => $leaveRequest->remarks,
            'status' => $leaveRequest->status,
            'created_at' => $leaveRequest->created_at?->toIso8601String(),
            'updated_at' => $leaveRequest->updated_at?->toIso8601String(),
            'files' => $files,
            'details' => $details,
            'signature_url' => $signatureUrl,
            'histories' => $histories,
            'approvals' => $approvals,
        ], 'Leave request details retrieved successfully.');
    }

    /** @return Builder<LeaveRequest> */
    private function leaveRequests(Request $request): Builder
    {
        $query = LeaveRequest::query();
        if ($request->routeIs('api.v1.hr.leaves.*')) {
            $query->withoutWorkFromHome();
        }

        return $query;
    }

    private function applicationEmployee(Request $request): ?Employee
    {
        if ($request->routeIs('api.v1.hr.leaves.*')) {
            $data = $request->validate([
                'employee_id' => ['required', 'integer', 'exists:salescrm.employees,id'],
            ]);

            return Employee::query()->find($data['employee_id']);
        }

        return Employee::query()->where('user_id', $request->user()->id)->first();
    }

    /**
     * Get eligible festivals and holidays for an employee, optionally filtered by month and year.
     *
     * @return array{festivals: Collection<int, mixed>, holidays: Collection<int, mixed>, limit_reached: bool}
     */
    protected function getFestivalsAndHolidaysForEmployee(Employee $employee, ?int $month = null, ?int $year = null): array
    {
        $profile = EmployeeProfile::where('employee_id', $employee->id)->first();
        if (! $profile) {
            return [
                'festivals' => collect(),
                'holidays' => collect(),
                'limit_reached' => false,
            ];
        }

        $query = DB::table('festivals')
            ->whereNull('festivals.deleted_at')
            ->where('festivals.is_active', true);

        if ($month && $year) {
            $startOfMonth = Carbon::create($year, $month, 1)->startOfMonth()->toDateString();
            $endOfMonth = Carbon::create($year, $month, 1)->endOfMonth()->toDateString();

            $query->where(function ($q) use ($startOfMonth, $endOfMonth) {
                $q->where(function ($sub) use ($startOfMonth, $endOfMonth) {
                    $sub->whereNotNull('festivals.start_date')
                        ->where('festivals.start_date', '<=', $endOfMonth)
                        ->where(function ($inner) use ($startOfMonth) {
                            $inner->where('festivals.end_date', '>=', $startOfMonth)
                                ->orWhere(function ($nullEnd) use ($startOfMonth) {
                                    $nullEnd->whereNull('festivals.end_date')
                                        ->where('festivals.start_date', '>=', $startOfMonth);
                                });
                        });
                })->orWhere(function ($sub) use ($startOfMonth, $endOfMonth) {
                    $sub->whereNull('festivals.start_date')
                        ->whereNotNull('festivals.end_date')
                        ->whereBetween('festivals.end_date', [$startOfMonth, $endOfMonth]);
                });
            });
        } elseif ($month) {
            $query->where(function ($q) use ($month) {
                $q->whereMonth('festivals.start_date', $month)
                    ->orWhereMonth('festivals.end_date', $month);
            });
        } elseif ($year) {
            $query->where(function ($q) use ($year) {
                $q->whereYear('festivals.start_date', $year)
                    ->orWhereYear('festivals.end_date', $year);
            });
        }

        $festivals = $query
            ->select('festivals.id', 'festivals.name', 'festivals.type', 'festivals.religion', 'festivals.shortcode', 'festivals.start_date', 'festivals.end_date')
            ->orderBy('festivals.start_date', 'asc')
            ->get();
        $festivals = $this->festivalLeaveService->filterEligible($festivals, $profile);

        $festivalLeaveType = LeaveType::query()
            ->where(fn ($query) => $query->where('code', 'FESTIVAL')->orWhere('leave_name', 'like', '%Festival%'))
            ->first();
        $limitReached = false;

        if ($festivalLeaveType) {
            $checkYear = $year ?? (int) date('Y');
            $limitReached = $this->festivalLeaveService->hasAnnualRequest($employee->id, $festivalLeaveType->id, $checkYear);
        }

        $grouped = $festivals->groupBy('type');

        return [
            'festivals' => $grouped->get('festival', collect())->values(),
            'holidays' => $grouped->get('holiday', collect())->values(),
            'limit_reached' => $limitReached,
        ];
    }

    /**
     * Parse month and year from request input.
     *
     * @return array{0: int|null, 1: int|null}
     */
    protected function parseMonthAndYear(?string $monthInput, ?string $yearInput = null): array
    {
        $month = null;
        $year = $yearInput ? (int) $yearInput : null;

        if (! empty($monthInput)) {
            $monthInput = trim((string) $monthInput);

            if (preg_match('/^(\d{4})[-\/](\d{1,2})$/', $monthInput, $matches)) {
                $year = (int) $matches[1];
                $month = (int) $matches[2];
            } elseif (preg_match('/^(\d{1,2})[-\/](\d{4})$/', $monthInput, $matches)) {
                $month = (int) $matches[1];
                $year = (int) $matches[2];
            } elseif (is_numeric($monthInput) && (int) $monthInput >= 1 && (int) $monthInput <= 12) {
                $month = (int) $monthInput;
            } else {
                try {
                    $parsed = Carbon::parse($monthInput);
                    $month = $parsed->month;
                    if (preg_match('/\b\d{4}\b/', $monthInput)) {
                        $year = $parsed->year;
                    }
                } catch (\Throwable $e) {
                    // Ignore invalid strings
                }
            }
        }

        return [$month, $year];
    }
}
