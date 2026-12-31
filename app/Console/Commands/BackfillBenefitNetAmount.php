<?php

namespace App\Console\Commands;

use App\Models\BenefitRequest;
use App\Support\BenefitRequestStatus;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class BackfillBenefitNetAmount extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'benefits:backfill-net-amount {--dry-run : Preview changes without modifying the database}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Backfill net_amount on existing benefit_requests and amount/currency on benefit_approval_statuses.';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $dryRun = (bool) $this->option('dry-run');

        $counts = [
            'approved_or_paid' => 0,
            'other' => 0,
            'history_updated' => 0,
        ];

        $apply = function () use ($dryRun, &$counts): void {
            BenefitRequest::query()
                ->with(['approvalStatuses' => fn ($q) => $q->orderBy('done_on')->orderBy('id')])
                ->chunkById(200, function ($requests) use ($dryRun, &$counts): void {
                    foreach ($requests as $benefitRequest) {
                        $currency = $benefitRequest->currency ?: 'AED';
                        $claimAmount = round((float) $benefitRequest->amount, 2);
                        $isApprovedOrPaid = in_array(
                            $benefitRequest->status,
                            [BenefitRequestStatus::Approved->value, BenefitRequestStatus::Paid->value],
                            true,
                        );

                        if ($isApprovedOrPaid) {
                            $counts['approved_or_paid']++;

                            if (! $dryRun) {
                                $benefitRequest->forceFill([
                                    'net_amount' => $claimAmount,
                                ])->saveQuietly();
                            }
                        } else {
                            $counts['other']++;

                            if (! $dryRun) {
                                $benefitRequest->forceFill([
                                    'net_amount' => 0.00,
                                ])->saveQuietly();
                            }
                        }

                        foreach ($benefitRequest->approvalStatuses as $history) {
                            $historyAmount = in_array(
                                $history->status,
                                [BenefitRequestStatus::Rejected->value, BenefitRequestStatus::Cancelled->value],
                                true,
                            ) ? 0.00 : $claimAmount;

                            $counts['history_updated']++;

                            if (! $dryRun) {
                                $history->forceFill([
                                    'amount' => $historyAmount,
                                    'currency' => $currency,
                                ])->saveQuietly();
                            }
                        }
                    }
                });
        };

        if ($dryRun) {
            $apply();
            $this->info('Dry run complete (no database changes made).');
        } else {
            DB::transaction($apply);
            $this->info('Benefit net_amount backfill completed successfully.');
        }

        $this->table(
            ['Category', 'Count'],
            [
                ['Approved / Paid benefit requests', $counts['approved_or_paid']],
                ['Submitted / Rejected / Cancelled benefit requests', $counts['other']],
                ['History rows processed', $counts['history_updated']],
            ]
        );

        return self::SUCCESS;
    }
}
