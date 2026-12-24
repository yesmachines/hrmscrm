<?php

namespace App\Http\Controllers\Leave;

use App\Http\Controllers\Controller;
use App\Http\Requests\Leave\StoreLeavePolicyRequest;
use App\Http\Requests\Leave\UpdateLeavePolicyRequest;
use App\Models\LeavePolicy;
use App\Models\LeaveType;
use App\Services\LeavePolicyService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class LeavePolicyController extends Controller
{
    public function __construct(private readonly LeavePolicyService $leavePolicyService) {}

    public function index(Request $request): Response
    {
        $search = trim($request->string('search')->toString());
        $status = $request->string('status')->toString();

        $leavePolicies = LeavePolicy::query()
            ->with([
                'leaveType:id,leave_name,code',
                'organisation:id,org_name',
                'tiers',
            ])
            ->when($search !== '', function ($query) use ($search): void {
                $query->where(function ($sub) use ($search): void {
                    $sub->whereHas('leaveType', function ($lt) use ($search): void {
                        $lt->where('leave_name', 'like', "%{$search}%")
                            ->orWhere('code', 'like', "%{$search}%");
                    })->orWhereHas('organisation', fn ($org) => $org->where('org_name', 'like', "%{$search}%"));
                });
            })
            ->when($status !== '', fn ($query) => $query->where('status', (int) $status))
            ->orderByDesc('id')
            ->paginate(10)
            ->withQueryString()
            ->through(fn (LeavePolicy $policy): array => $this->payload($policy));

        return Inertia::render('leave-policies/index', [
            'leavePolicies' => $leavePolicies,
            'filters' => [
                'search' => $search,
                'status' => $status,
            ],
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('leave-policies/create', [
            'leaveTypes' => $this->leaveTypes(),
            'organisations' => $this->organisations(),
            'exclusionRuleOptions' => config('params.leave_policy.exclusion_rules'),
        ]);
    }

    public function store(StoreLeavePolicyRequest $request): RedirectResponse
    {
        $payload = $request->payload();
        $tiers = $payload['tiers'] ?? [];
        unset($payload['tiers']);

        DB::transaction(function () use ($payload, $tiers): void {
            $policy = LeavePolicy::query()->create($payload);
            $policy->tiers()->createMany($tiers);
        });

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => __('Leave policy created.'),
        ]);

        return to_route('leave-policies.index');
    }

    public function show(LeavePolicy $leave_policy): Response
    {
        $leave_policy->load([
            'leaveType:id,leave_name,code',
            'organisation:id,org_name',
            'tiers',
        ]);

        return Inertia::render('leave-policies/show', [
            'leavePolicy' => $this->payload($leave_policy),
            'exclusionRuleOptions' => config('params.leave_policy.exclusion_rules'),
        ]);
    }

    public function edit(LeavePolicy $leave_policy): Response
    {
        $leave_policy->load([
            'leaveType:id,leave_name,code',
            'organisation:id,org_name',
            'tiers',
        ]);

        return Inertia::render('leave-policies/edit', [
            'leavePolicy' => $this->payload($leave_policy),
            'leaveTypes' => $this->leaveTypes(),
            'organisations' => $this->organisations(),
            'exclusionRuleOptions' => config('params.leave_policy.exclusion_rules'),
        ]);
    }

    public function update(
        UpdateLeavePolicyRequest $request,
        LeavePolicy $leave_policy,
    ): RedirectResponse {
        $payload = $request->payload();
        $tiers = $payload['tiers'] ?? null;
        unset($payload['tiers']);

        DB::transaction(function () use ($leave_policy, $payload, $tiers): void {
            $leave_policy->update($payload);

            if ($tiers !== null) {
                $leave_policy->tiers()->delete();
                $leave_policy->tiers()->createMany($tiers);
            }
        });

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => __('Leave policy updated.'),
        ]);

        return to_route('leave-policies.show', $leave_policy);
    }

    public function destroy(LeavePolicy $leave_policy): RedirectResponse
    {
        $leave_policy->delete();

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => __('Leave policy deleted.'),
        ]);

        return to_route('leave-policies.index');
    }

    /**
     * @return list<array{id: int, name: string, disabled: bool}>
     */
    private function leaveTypes(): array
    {
        return LeaveType::query()
            ->where('status', 1)
            ->orderBy('leave_name')
            ->get(['id', 'leave_name', 'code'])
            ->map(fn (LeaveType $leaveType): array => [
                'id' => $leaveType->id,
                'name' => $leaveType->leave_name.' ('.$leaveType->code.')',
                'disabled' => false,
            ])
            ->all();
    }

    /**
     * @return list<array{id: int, name: string}>
     */
    private function organisations(): array
    {
        return array_map(
            fn (array $organisation): array => [
                'id' => $organisation['id'],
                'name' => $organisation['name'],
            ],
            $this->leavePolicyService->organisations(),
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(LeavePolicy $policy): array
    {
        return $this->leavePolicyService->payload($policy);
    }
}
