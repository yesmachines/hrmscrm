<?php

namespace App\Http\Controllers\Leave;

use App\Http\Controllers\Controller;
use App\Http\Requests\Leave\StoreLeaveTypeRequest;
use App\Http\Requests\Leave\UpdateLeaveTypeRequest;
use App\Models\LeavePolicy;
use App\Models\LeaveType;
use App\Services\LeavePolicyService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class LeaveTypeController extends Controller
{
    public function __construct(private readonly LeavePolicyService $leavePolicyService) {}

    public function index(Request $request): Response
    {
        $search = trim($request->string('search')->toString());
        $status = $request->string('status')->toString();

        $leaveTypes = LeaveType::query()
            ->with(['policies.organisation:id,org_name', 'policies.tiers'])
            ->when($search !== '', function ($query) use ($search): void {
                $query->where(function ($sub) use ($search): void {
                    $sub->where('leave_name', 'like', "%{$search}%")
                        ->orWhere('code', 'like', "%{$search}%");
                });
            })
            ->when($status !== '', fn ($query) => $query->where('status', (int) $status))
            ->orderByDesc('id')
            ->paginate(10)
            ->withQueryString()
            ->through(fn (LeaveType $leaveType): array => $this->payload($leaveType, includePolicies: true));

        return Inertia::render('leave-types/index', [
            'leaveTypes' => $leaveTypes,
            'filters' => [
                'search' => $search,
                'status' => $status,
            ],
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('leave-types/create', [
            ...$this->formOptions(),
            'organisations' => $this->leavePolicyService->organisations(),
            'exclusionRuleOptions' => config('params.leave_policy.exclusion_rules'),
        ]);
    }

    public function store(StoreLeaveTypeRequest $request): RedirectResponse
    {
        DB::transaction(function () use ($request): void {
            $leaveType = LeaveType::query()->create($request->payload());
            $policiesPayload = $request->policiesPayload();

            if ($policiesPayload !== null) {
                $this->leavePolicyService->syncForLeaveType($leaveType, $policiesPayload);
            }
        });

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => __('Leave type created.'),
        ]);

        return to_route('leave-types.index');
    }

    public function show(LeaveType $leave_type): Response
    {
        $leave_type->load(['policies.organisation:id,org_name', 'policies.tiers']);

        return Inertia::render('leave-types/show', [
            'leaveType' => $this->payload($leave_type, includePolicies: true),
            'exclusionRuleOptions' => config('params.leave_policy.exclusion_rules'),
        ]);
    }

    public function edit(LeaveType $leave_type): Response
    {
        $leave_type->load(['policies.organisation:id,org_name', 'policies.tiers']);

        return Inertia::render('leave-types/edit', [
            'leaveType' => $this->payload($leave_type, includePolicies: true),
            ...$this->formOptions(),
            'organisations' => $this->leavePolicyService->organisations(),
            'exclusionRuleOptions' => config('params.leave_policy.exclusion_rules'),
        ]);
    }

    public function update(
        UpdateLeaveTypeRequest $request,
        LeaveType $leave_type,
    ): RedirectResponse {
        DB::transaction(function () use ($request, $leave_type): void {
            $leave_type->update($request->payload());
            $policiesPayload = $request->policiesPayload();

            if ($policiesPayload !== null) {
                $this->leavePolicyService->syncForLeaveType($leave_type, $policiesPayload);
            }
        });

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => __('Leave type updated.'),
        ]);

        return to_route('leave-types.show', $leave_type);
    }

    public function destroy(LeaveType $leave_type): RedirectResponse
    {
        if ($leave_type->requests()->exists()) {
            Inertia::flash('toast', [
                'type' => 'error',
                'message' => __('Cannot delete a leave type that has leave requests.'),
            ]);

            return back();
        }

        if ($leave_type->balances()->exists()) {
            Inertia::flash('toast', [
                'type' => 'error',
                'message' => __('Cannot delete a leave type that has leave balances.'),
            ]);

            return back();
        }

        DB::transaction(function () use ($leave_type): void {
            $leave_type->policies()->delete();
            $leave_type->delete();
        });

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => __('Leave type deleted.'),
        ]);

        return to_route('leave-types.index');
    }

    public function updateStatus(Request $request, LeaveType $leave_type): RedirectResponse
    {
        $validated = $request->validate(['status' => 'required|in:0,1']);
        $leave_type->update(['status' => (int) $validated['status']]);

        return back();
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(LeaveType $leaveType, bool $includePolicies = false): array
    {
        $data = [
            'id' => $leaveType->id,
            'leave_name' => $leaveType->leave_name,
            'code' => $leaveType->code,
            'is_paid' => (int) $leaveType->is_paid,
            'requires_approval' => (int) $leaveType->requires_approval,
            'gender' => LeaveType::normalizeGender($leaveType->gender),
            'religion' => LeaveType::normalizeReligion($leaveType->religion),
            'status' => (int) $leaveType->status,
        ];

        if ($includePolicies) {
            $data['policies'] = $leaveType->policies
                ->sortBy('organisation_id')
                ->values()
                ->map(fn (LeavePolicy $policy): array => $this->leavePolicyService->payload($policy, $leaveType))
                ->all();
        }

        return $data;
    }

    /**
     * @return array{
     *     genderOptions: list<array{value: string, label: string}>,
     *     religionOptions: list<array{value: string, label: string}>
     * }
     */
    private function formOptions(): array
    {
        return [
            'genderOptions' => $this->options(config('params.leave_type.gender_options', [])),
            'religionOptions' => array_map(
                fn (string $religion): array => ['value' => $religion, 'label' => $religion],
                config('params.leave_type.religion_options', []),
            ),
        ];
    }

    /**
     * @param  array<string, string>  $options
     * @return list<array{value: string, label: string}>
     */
    private function options(array $options): array
    {
        $result = [];
        foreach ($options as $value => $label) {
            $result[] = ['value' => $value, 'label' => $label];
        }

        return $result;
    }
}
