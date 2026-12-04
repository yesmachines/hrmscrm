<?php

namespace App\Services;

use App\Models\BenefitType;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

class BenefitTypeService
{
    public function createFromRequest(Request $request): BenefitType
    {
        $payload = $this->validatedPayload($request);
        $claimFormPath = null;
        $claimForm = $request->file('claim_form');

        if ($claimForm instanceof UploadedFile) {
            $claimFormPath = $this->storeClaimForm($claimForm);
            $payload['claim_form_file'] = $claimFormPath;
        }

        try {
            return DB::transaction(fn (): BenefitType => BenefitType::query()->create($payload));
        } catch (Throwable $exception) {
            $this->deleteStoredFile($claimFormPath);

            throw $exception;
        }
    }

    public function updateFromRequest(Request $request, BenefitType $benefitType): BenefitType
    {
        $payload = $this->validatedPayload($request, $benefitType);
        $originalClaimFormPath = $benefitType->claim_form_file;
        $newClaimFormPath = null;
        $claimForm = $request->file('claim_form');

        if ($claimForm instanceof UploadedFile) {
            $newClaimFormPath = $this->storeClaimForm($claimForm);
            $payload['claim_form_file'] = $newClaimFormPath;
        }

        try {
            DB::transaction(fn (): bool => $benefitType->update($payload));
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

        return $benefitType;
    }

    /**
     * @return array<string, mixed>
     */
    private function validatedPayload(Request $request, ?BenefitType $benefitType = null): array
    {
        foreach (['allowed_relationships', 'allowed_documents'] as $listField) {
            $value = $request->input($listField);

            if (is_array($value)) {
                $request->merge([
                    $listField => implode("\n", array_filter($value, 'is_string')),
                ]);
            }
        }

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
