<?php

namespace App\Http\Controllers\Benefits;

use App\Http\Controllers\Controller;
use App\Models\BenefitType;
use App\Models\Organisation;
use App\Services\BenefitTypeService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class BenefitTypeController extends Controller
{
    public function index(Request $request): Response
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', 'in:0,1'],
            'per_page' => ['nullable', 'integer', 'in:10,25,50'],
        ]);

        $benefitTypes = BenefitType::query()
            ->with('organisation:id,org_name')
            ->withCount('requests')
            ->when(
                filled($filters['search'] ?? null),
                function ($query) use ($filters): void {
                    $search = trim((string) $filters['search']);
                    $query->where(function ($query) use ($search): void {
                        $query->where('name', 'like', "%{$search}%")
                            ->orWhere('code', 'like', "%{$search}%");
                    });
                },
            )
            ->when(
                isset($filters['status']),
                fn ($query) => $query->where('status', (int) $filters['status']),
            )
            ->orderByDesc('id')
            ->paginate((int) ($filters['per_page'] ?? 10))
            ->withQueryString()
            ->through(fn (BenefitType $benefitType): array => $this->typePayload($benefitType));

        return Inertia::render('benefits/types/index', [
            'benefitTypes' => $benefitTypes,
            'filters' => [
                'search' => $filters['search'] ?? '',
                'status' => $filters['status'] ?? '',
            ],
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('benefits/types/create', $this->formOptions());
    }

    public function store(Request $request, BenefitTypeService $benefitTypeService): RedirectResponse
    {
        $benefitTypeService->createFromRequest($request);

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => __('Benefit type created.'),
        ]);

        return to_route('benefit-types.index');
    }

    public function edit(BenefitType $benefit_type): Response
    {
        return Inertia::render('benefits/types/edit', [
            'benefitType' => $this->typePayload($benefit_type),
            ...$this->formOptions(),
        ]);
    }

    public function update(
        Request $request,
        BenefitType $benefit_type,
        BenefitTypeService $benefitTypeService,
    ): RedirectResponse {
        $benefitTypeService->updateFromRequest($request, $benefit_type);

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => __('Benefit type updated.'),
        ]);

        return to_route('benefit-types.index');
    }

    public function updateStatus(Request $request, BenefitType $benefit_type): RedirectResponse
    {
        $validated = $request->validate(['status' => ['required', 'in:0,1']]);
        $benefit_type->update(['status' => (int) $validated['status']]);

        return back();
    }

    public function downloadClaimForm(BenefitType $benefit_type): StreamedResponse
    {
        $path = $benefit_type->claim_form_file;

        abort_if($path === null || ! Storage::disk('local')->exists($path), 404);

        return Storage::disk('local')->download($path, basename($path));
    }

    /**
     * @return array{organisations: array<int, array{id: int, name: string}>}
     */
    private function formOptions(): array
    {
        return [
            'organisations' => Organisation::query()
                ->orderBy('org_name')
                ->get(['id', 'org_name'])
                ->map(fn (Organisation $organisation): array => [
                    'id' => $organisation->id,
                    'name' => $organisation->org_name,
                ])
                ->values()
                ->all(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function typePayload(BenefitType $benefitType): array
    {
        return [
            'id' => $benefitType->id,
            'organisation_id' => $benefitType->organisation_id,
            'organisation' => $benefitType->organisation?->org_name,
            'name' => $benefitType->name,
            'code' => $benefitType->code,
            'applies_to' => $benefitType->applies_to,
            'claim_count' => $benefitType->claim_count,
            'minimum_service_year' => $benefitType->minimum_service_year,
            'marital_status' => $benefitType->marital_status,
            'allowed_relationships' => $benefitType->allowed_relationships ?? [],
            'allowed_documents' => $benefitType->allowed_documents ?? [],
            'status' => $benefitType->status,
            'claim_form_url' => $benefitType->claim_form_file === null
                ? null
                : route('benefit-types.claim-form', $benefitType),
            'requests_count' => $benefitType->requests_count ?? null,
        ];
    }
}
