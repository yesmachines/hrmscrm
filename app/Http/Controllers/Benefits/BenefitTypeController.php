<?php

namespace App\Http\Controllers\Benefits;

use App\Http\Controllers\Controller;
use App\Models\BenefitType;
use App\Models\Organisation;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class BenefitTypeController extends Controller
{
    public function index(Request $request): Response
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', 'in:0,1'],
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
            ->paginate(15)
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

    public function store(Request $request): RedirectResponse
    {
        $payload = $this->validatedPayload($request);
        $claimFormPath = null;
        $claimForm = $request->file('claim_form');

        if ($claimForm instanceof UploadedFile) {
            $claimFormPath = $this->storeClaimForm($claimForm);
            $payload['claim_form_file'] = $claimFormPath;
        }

        try {
            DB::transaction(fn () => BenefitType::query()->create($payload));
        } catch (Throwable $exception) {
            $this->deleteStoredFile($claimFormPath);

            throw $exception;
        }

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

    public function update(Request $request, BenefitType $benefit_type): RedirectResponse
    {
        $payload = $this->validatedPayload($request, $benefit_type);
        $originalClaimFormPath = $benefit_type->claim_form_file;
        $newClaimFormPath = null;
        $claimForm = $request->file('claim_form');

        if ($claimForm instanceof UploadedFile) {
            $newClaimFormPath = $this->storeClaimForm($claimForm);
            $payload['claim_form_file'] = $newClaimFormPath;
        }

        try {
            DB::transaction(fn () => $benefit_type->update($payload));
        } catch (Throwable $exception) {
            $this->deleteStoredFile($newClaimFormPath);

            throw $exception;
        }

        if (
            $newClaimFormPath !== null
            && $originalClaimFormPath !== null
            && ! Storage::disk('local')->delete($originalClaimFormPath)
        ) {
            Log::warning('Failed to remove the replaced benefit claim form.');
        }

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
     * @return array<string, mixed>
     */
    private function validatedPayload(Request $request, ?BenefitType $benefitType = null): array
    {
        $codeRule = Rule::unique('benefit_types', 'code');

        if ($benefitType !== null) {
            $codeRule->ignore($benefitType->id);
        }

        $validated = $request->validate([
            'organisation_id' => ['required', 'integer', 'exists:organisations,id'],
            'name' => ['required', 'string', 'max:255'],
            'code' => ['required', 'string', 'max:50', $codeRule],
            'applies_to' => ['required', Rule::in(['employee', 'dependent'])],
            'claim_count' => ['required', 'integer', 'min:1', 'max:255'],
            'minimum_service_year' => ['required', 'integer', 'min:0'],
            'marital_status' => ['required', Rule::in(['married', 'unmarried', 'any'])],
            'allowed_relationships' => ['nullable', 'string', 'max:500'],
            'allowed_documents' => ['required', 'string', 'max:2000'],
            'status' => ['required', 'in:0,1'],
            'claim_form' => ['nullable', 'file', 'mimes:pdf', 'max:10240'],
        ]);

        $allowedDocuments = $this->parseList($validated['allowed_documents']);

        if ($allowedDocuments === []) {
            throw ValidationException::withMessages([
                'allowed_documents' => ['Add at least one required document.'],
            ]);
        }

        $normalizedDocuments = array_map(
            fn (string $name): string => strtolower($name),
            $allowedDocuments,
        );

        if (count(array_unique($normalizedDocuments)) !== count($normalizedDocuments)) {
            throw ValidationException::withMessages([
                'allowed_documents' => ['Required document names must be unique.'],
            ]);
        }

        $allowedRelationships = $validated['applies_to'] === 'dependent'
            ? array_values(array_unique(array_map(
                fn (string $relationship): string => strtolower($relationship),
                $this->parseList($validated['allowed_relationships'] ?? ''),
            )))
            : [];
        $permittedRelationships = ['child', 'wife', 'father', 'mother'];

        if (
            $validated['applies_to'] === 'dependent'
            && (
                $allowedRelationships === []
                || array_diff($allowedRelationships, $permittedRelationships) !== []
            )
        ) {
            throw ValidationException::withMessages([
                'allowed_relationships' => [
                    'Choose one or more allowed relationships: Child, wife, father, or mother.',
                ],
            ]);
        }

        return [
            'organisation_id' => (int) $validated['organisation_id'],
            'name' => trim($validated['name']),
            'code' => strtoupper(trim($validated['code'])),
            'applies_to' => $validated['applies_to'],
            'claim_count' => (int) $validated['claim_count'],
            'minimum_service_year' => (int) $validated['minimum_service_year'],
            'marital_status' => $validated['marital_status'],
            'allowed_relationships' => $allowedRelationships,
            'allowed_documents' => $allowedDocuments,
            'status' => (int) $validated['status'],
        ];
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

    /**
     * @return list<string>
     */
    private function parseList(string $value): array
    {
        $items = preg_split('/[\r\n,]+/', $value) ?: [];
        $items = array_map(fn (string $item): string => trim($item), $items);

        return array_values(array_unique(array_filter(
            $items,
            fn (string $item): bool => $item !== '',
        )));
    }

    private function storeClaimForm(UploadedFile $file): string
    {
        $path = $file->store('benefits/claim-forms', 'local');

        if (! is_string($path) || $path === '') {
            throw new RuntimeException('Failed to store the benefit claim form.');
        }

        return $path;
    }

    private function deleteStoredFile(?string $path): void
    {
        if ($path !== null && ! Storage::disk('local')->delete($path)) {
            Log::warning('Failed to remove a benefit claim form after a database operation failed.');
        }
    }
}
