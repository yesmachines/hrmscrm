<?php

namespace App\Console\Commands;

use App\Models\BenefitDocument;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('benefits:expire-claim-forms')]
#[Description('Expire benefit claim-form uploads after their annual validity period')]
class ExpireBenefitClaimForms extends Command
{
    public function handle(): int
    {
        $expiredCount = BenefitDocument::query()
            ->whereRaw('LOWER(document_name) = ?', ['approved claim form'])
            ->whereNotNull('expiry_date')
            ->whereDate('expiry_date', '<=', today()->toDateString())
            ->whereIn('status', ['submitted', 'approved'])
            ->update(['status' => 'expired']);

        $this->info("Expired {$expiredCount} benefit claim form(s).");

        return self::SUCCESS;
    }
}
