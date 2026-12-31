<?php

namespace App\Services;

use App\Models\BenefitRequest;
use App\Models\BenefitType;
use App\Models\SalesCrm\Employee;
use App\Services\Notifications\NotificationService;
use App\Support\NotificationModule;
use App\Support\NotificationType;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

class BenefitRequestService
{
    public function __construct(
        private BenefitEligibilityService $eligibilityService,
    ) {}

    public function submitFromRequest(
        Request $request,
        Employee $employee,
        int $actorId,
    ): BenefitRequest {
        $benefitTypeId = $request->input('benefit_type_id');
        if (! is_numeric($benefitTypeId)) {
            throw ValidationException::withMessages([
                'benefit_type_id' => ['Select a valid benefit type.'],
            ]);
        }

        $benefitType = BenefitType::query()->find((int) $benefitTypeId);

        if ($benefitType === null) {
            throw ValidationException::withMessages([
                'benefit_type_id' => ['The selected benefit type does not exist.'],
            ]);
        }

        $allowedDocuments = $benefitType->allowed_documents ?? [];
        $this->fillMissingDocumentNames($request, $allowedDocuments);

        $validated = $request->validate([
            'benefit_type_id' => ['required', 'integer'],
            'description' => ['required', 'string'],
            'relationship' => [
                $benefitType->applies_to === 'dependent' ? 'required' : 'nullable',
                'string',
                'max:100',
            ],
            'documents' => ['required', 'array', 'min:1'],
            'documents.*.name' => [
                'required',
                'string',
                'distinct:ignore_case',
                Rule::in($allowedDocuments),
            ],
            'documents.*.file' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:10240'],
        ]);

        /** @var list<array{name: string, file: UploadedFile}> $documents */
        $documents = $validated['documents'];

        foreach ($documents as $document) {
            if (
                strtolower(trim($document['name'])) === 'approved claim form'
                && strtolower((string) $document['file']->guessExtension()) !== 'pdf'
            ) {
                throw ValidationException::withMessages([
                    'documents' => ['The approved claim form must be uploaded as a PDF.'],
                ]);
            }
        }

        $submittedDocumentNames = collect($documents)
            ->pluck('name')
            ->map(fn (string $name): string => strtolower(trim($name)));
        $requiredDocumentNames = collect($allowedDocuments)
            ->map(fn (string $name): string => strtolower(trim($name)));
        $missingDocumentNames = $requiredDocumentNames->diff($submittedDocumentNames);

        if ($missingDocumentNames->isNotEmpty()) {
            throw ValidationException::withMessages([
                'documents' => ['Upload every required document for this benefit.'],
            ]);
        }

        return $this->submit(
            $employee,
            $benefitType,
            $actorId,
            $validated['description'],
            $validated['relationship'] ?? null,
            $documents,
        );
    }

    /**
     * Unnamed documents are matched, in order, to the benefit's required documents.
     *
     * @param  list<string>  $allowedDocuments
     */
    private function fillMissingDocumentNames(Request $request, array $allowedDocuments): void
    {
        $documents = $request->all()['documents'] ?? null;

        if (! is_array($documents)) {
            return;
        }

        $names = [];
        $position = 0;

        foreach ($documents as $key => $document) {
            if (! is_array($document)) {
                $position++;

                continue;
            }

            $name = $document['name'] ?? null;

            $names[$key] = [
                'name' => is_string($name) && trim($name) !== ''
                    ? $name
                    : ($allowedDocuments[$position] ?? null),
            ];
            $position++;
        }

        $request->merge(['documents' => $names]);
    }

    /**
     * @param  list<array{name: string, file: UploadedFile}>  $documents
     */
    public function submit(
        Employee $employee,
        BenefitType $benefitType,
        int $userId,
        string $description,
        ?string $relationship,
        array $documents,
    ): BenefitRequest {
        $storedPaths = [];

        try {
            $submittedRequest = DB::transaction(function () use (
                $employee,
                $benefitType,
                $userId,
                $description,
                $relationship,
                $documents,
                &$storedPaths,
            ): BenefitRequest {
                $lockedBenefitType = BenefitType::query()
                    ->lockForUpdate()
                    ->findOrFail($benefitType->id);

                $this->eligibilityService->assertCanApply(
                    $employee,
                    $lockedBenefitType,
                    $relationship,
                );

                $benefitRequest = BenefitRequest::query()->create([
                    'benefit_type_id' => $lockedBenefitType->id,
                    'employee_id' => $employee->id,
                    'request_no' => 'BEN-'.today()->format('Y').'-'.Str::upper(Str::random(12)),
                    'request_date' => today()->toDateString(),
                    'remarks' => $description,
                    'status' => 'submitted',
                    'amount' => null,
                    'currency' => null,
                    'relationship' => $relationship,
                ]);

                foreach ($documents as $document) {
                    $filePath = $document['file']->store(
                        'benefits/requests/'.$benefitRequest->id,
                        'local',
                    );

                    if (! is_string($filePath) || $filePath === '') {
                        throw new RuntimeException('Failed to store a benefit request document.');
                    }

                    $storedPaths[] = $filePath;
                    $isClaimForm = strtolower(trim($document['name'])) === 'approved claim form';

                    $benefitRequest->documents()->create([
                        'document_name' => trim($document['name']),
                        'document_file' => $filePath,
                        'status' => 'submitted',
                        'expiry_date' => $isClaimForm ? today()->endOfYear()->toDateString() : null,
                    ]);
                }

                $benefitRequest->approvalStatuses()->create([
                    'done_by' => $userId,
                    'done_on' => now(),
                    'comments' => null,
                    'status' => 'submitted',
                    'amount' => (float) ($benefitRequest->amount ?? 0),
                    'currency' => $benefitRequest->currency ?: 'AED',
                ]);

                return $benefitRequest->load([
                    'benefitType',
                    'documents',
                    'approvalStatuses.doneByUser:id,name',
                ]);
            });

            $employee->loadMissing('user:id,name');
            $employeeName = $employee->user?->name ?? $employee->emp_num ?? 'An employee';
            app(NotificationService::class)->notifyRoles(
                roles: ['hr', 'admin'],
                event: NotificationType::BenefitSubmitted,
                module: NotificationModule::Benefit,
                title: 'New Benefit Claim Submitted',
                body: "{$employeeName} submitted a {$submittedRequest->benefitType?->name} claim ({$submittedRequest->request_no}).",
                entityId: (int) $submittedRequest->id,
                route: "/benefit-requests/{$submittedRequest->id}",
                excludeUserId: $userId,
                actorName: $employeeName,
                employeeId: (int) $employee->id,
            );

            return $submittedRequest;
        } catch (Throwable $exception) {
            if ($storedPaths !== []) {
                Storage::disk('local')->delete($storedPaths);
            }

            throw $exception;
        }
    }
}
