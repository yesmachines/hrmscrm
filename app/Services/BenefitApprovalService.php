<?php

namespace App\Services;

use App\Models\BenefitRequest;
use App\Services\Notifications\NotificationService;
use App\Support\BenefitRequestStatus;
use App\Support\NotificationModule;
use App\Support\NotificationType;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Throwable;

class BenefitApprovalService
{
    public function __construct(
        private BenefitPdfWatermarkService $watermarkService,
    ) {}

    public function approve(
        BenefitRequest $benefitRequest,
        int $userId,
        string $amount,
        string $currency,
        ?string $comments,
    ): void {
        $originalFilePath = null;
        $watermarkedFilePath = null;

        try {
            DB::transaction(function () use (
                $benefitRequest,
                $userId,
                $amount,
                $currency,
                $comments,
                &$originalFilePath,
                &$watermarkedFilePath,
            ): void {
                $lockedRequest = BenefitRequest::query()
                    ->with(['benefitType', 'documents'])
                    ->lockForUpdate()
                    ->findOrFail($benefitRequest->id);

                $this->assertSubmitted($lockedRequest);

                $claimForm = $lockedRequest->documents->first(
                    fn ($document): bool => strtolower(trim($document->document_name)) === 'approved claim form',
                );
                $claimFormIsRequired = collect($lockedRequest->benefitType->allowed_documents ?? [])
                    ->contains(fn (string $name): bool => strtolower(trim($name)) === 'approved claim form');

                if ($claimFormIsRequired && $claimForm === null) {
                    throw ValidationException::withMessages([
                        'documents' => ['The required approved claim form is missing.'],
                    ]);
                }

                if ($claimForm !== null) {
                    $originalFilePath = $claimForm->document_file;
                    $watermarkedFilePath = $this->watermarkService->watermark($claimForm);
                    $claimForm->update(['document_file' => $watermarkedFilePath]);
                }

                $lockedRequest->documents()->update(['status' => 'approved']);
                $lockedRequest->update([
                    'status' => 'approved',
                    'amount' => $amount,
                    'net_amount' => $amount,
                    'currency' => strtoupper($currency),
                ]);
                $lockedRequest->approvalStatuses()->create([
                    'done_by' => $userId,
                    'done_on' => now(),
                    'comments' => $comments,
                    'status' => 'approved',
                    'amount' => (float) $amount,
                    'currency' => strtoupper($currency),
                ]);
            });
        } catch (Throwable $exception) {
            if (
                $watermarkedFilePath !== null
                && ! Storage::disk('local')->delete($watermarkedFilePath)
            ) {
                Log::warning('Failed to remove a benefit claim PDF after approval rolled back.');
            }

            throw $exception;
        }

        if (
            $originalFilePath !== null
            && $watermarkedFilePath !== null
            && ! Storage::disk('local')->delete($originalFilePath)
        ) {
            Log::warning('Failed to remove the original benefit claim PDF after approval.');
        }

        $benefitRequest->refresh()->loadMissing('benefitType');
        $typeName = $benefitRequest->benefitType?->name ?? 'Benefit';
        $upperCurrency = strtoupper($currency);
        app(NotificationService::class)->notifyEmployee(
            employee: (int) $benefitRequest->employee_id,
            event: NotificationType::BenefitApproved,
            module: NotificationModule::Benefit,
            title: 'Benefit Claim Approved',
            body: "Your {$typeName} claim ({$benefitRequest->request_no}) was approved for {$upperCurrency} {$amount}.",
            entityId: (int) $benefitRequest->id,
            route: "/benefit-requests/{$benefitRequest->id}",
        );
    }

    public function reject(BenefitRequest $benefitRequest, int $userId, string $comments): void
    {
        DB::transaction(function () use ($benefitRequest, $userId, $comments): void {
            $lockedRequest = BenefitRequest::query()
                ->lockForUpdate()
                ->findOrFail($benefitRequest->id);

            $this->assertSubmitted($lockedRequest);
            $lockedRequest->update(['status' => 'rejected']);
            $lockedRequest->approvalStatuses()->create([
                'done_by' => $userId,
                'done_on' => now(),
                'comments' => $comments,
                'status' => 'rejected',
                'amount' => (float) ($lockedRequest->amount ?? 0),
                'currency' => $lockedRequest->currency ?: 'AED',
            ]);
        });

        $benefitRequest->refresh()->loadMissing('benefitType');
        $typeName = $benefitRequest->benefitType?->name ?? 'Benefit';
        app(NotificationService::class)->notifyEmployee(
            employee: (int) $benefitRequest->employee_id,
            event: NotificationType::BenefitRejected,
            module: NotificationModule::Benefit,
            title: 'Benefit Claim Rejected',
            body: "Your {$typeName} claim ({$benefitRequest->request_no}) was rejected. Reason: {$comments}",
            entityId: (int) $benefitRequest->id,
            route: "/benefit-requests/{$benefitRequest->id}",
        );
    }

    public function complete(BenefitRequest $benefitRequest, int $userId): void
    {
        DB::transaction(function () use ($benefitRequest, $userId): void {
            $lockedRequest = BenefitRequest::query()
                ->lockForUpdate()
                ->findOrFail($benefitRequest->id);

            if ($lockedRequest->status !== BenefitRequestStatus::Approved->value) {
                throw ValidationException::withMessages([
                    'status' => ['Only approved benefit requests can be marked paid.'],
                ]);
            }

            $lockedRequest->update([
                'status' => BenefitRequestStatus::Paid->value,
            ]);
            $lockedRequest->approvalStatuses()->create([
                'done_by' => $userId,
                'done_on' => now(),
                'status' => BenefitRequestStatus::Paid->value,
                'amount' => (float) ($lockedRequest->net_amount ?: $lockedRequest->amount ?: 0),
                'currency' => $lockedRequest->currency ?: 'AED',
            ]);
        });

        $benefitRequest->refresh()->loadMissing('benefitType');
        $typeName = $benefitRequest->benefitType?->name ?? 'Benefit';
        app(NotificationService::class)->notifyEmployee(
            employee: (int) $benefitRequest->employee_id,
            event: NotificationType::BenefitPaid,
            module: NotificationModule::Benefit,
            title: 'Benefit Claim Paid',
            body: "Your {$typeName} claim ({$benefitRequest->request_no}) has been marked as Paid.",
            entityId: (int) $benefitRequest->id,
            route: "/benefit-requests/{$benefitRequest->id}",
        );
    }

    private function assertSubmitted(BenefitRequest $benefitRequest): void
    {
        if ($benefitRequest->status !== 'submitted') {
            throw ValidationException::withMessages([
                'status' => ['Only submitted benefit requests can be reviewed.'],
            ]);
        }
    }
}
