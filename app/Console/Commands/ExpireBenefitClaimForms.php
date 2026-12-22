<?php

namespace App\Console\Commands;

use App\Models\BenefitDocument;
use App\Services\Notifications\NotificationService;
use App\Support\NotificationModule;
use App\Support\NotificationType;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('benefits:expire-claim-forms')]
#[Description('Expire benefit claim-form uploads after their annual validity period')]
class ExpireBenefitClaimForms extends Command
{
    public function handle(NotificationService $notifications): int
    {
        $expiringDocuments = BenefitDocument::query()
            ->with('benefitRequest:id,employee_id,request_no')
            ->whereRaw('LOWER(document_name) = ?', ['approved claim form'])
            ->whereNotNull('expiry_date')
            ->whereDate('expiry_date', '<=', today()->toDateString())
            ->whereIn('status', ['submitted', 'approved'])
            ->get(['id', 'benefit_request_id']);

        if ($expiringDocuments->isEmpty()) {
            $this->info('Expired 0 benefit claim form(s).');

            return self::SUCCESS;
        }

        $expiredCount = BenefitDocument::query()
            ->whereIn('id', $expiringDocuments->pluck('id')->all())
            ->update(['status' => 'expired']);

        foreach ($expiringDocuments as $document) {
            $benefitRequest = $document->benefitRequest;
            if ($benefitRequest === null) {
                continue;
            }

            $notifications->notifyEmployee(
                employee: (int) $benefitRequest->employee_id,
                event: NotificationType::BenefitClaimFormExpired,
                module: NotificationModule::Benefit,
                title: 'Benefit Claim Form Expired',
                body: "Your approved claim form for benefit request {$benefitRequest->request_no} has expired.",
                entityId: (int) $benefitRequest->id,
                route: "/benefit-requests/{$benefitRequest->id}",
            );
        }

        $this->info("Expired {$expiredCount} benefit claim form(s).");

        return self::SUCCESS;
    }
}
