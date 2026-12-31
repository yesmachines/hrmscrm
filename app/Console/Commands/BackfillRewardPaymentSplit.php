<?php

namespace App\Console\Commands;

use App\Models\Reward;
use App\Models\RewardApprovalStatus;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class BackfillRewardPaymentSplit extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'rewards:backfill-payment-split {--dry-run : Preview changes without modifying the database}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Backfill payment_status, approval_amount, total_paid, remaining_payable, and history amounts on existing rewards.';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $dryRun = (bool) $this->option('dry-run');

        $counts = [
            'approved_paid' => 0,
            'approved_only' => 0,
            'other' => 0,
            'history_updated' => 0,
        ];

        $apply = function () use ($dryRun, &$counts): void {
            Reward::withTrashed()
                ->with(['approvalStatuses' => fn ($q) => $q->orderBy('done_on')->orderBy('id')])
                ->chunkById(200, function ($rewards) use ($dryRun, &$counts): void {
                    foreach ($rewards as $reward) {
                        $currency = $reward->currency ?: 'AED';
                        $claimAmount = round((float) $reward->amount, 2);
                        $histories = $reward->approvalStatuses;

                        if ($reward->status === 'approved') {
                            $paidHistory = $histories->first(fn (RewardApprovalStatus $h): bool => $this->isPaidHistory($h));
                            $isPaid = $reward->payment_status === 'paid'
                                || (float) $reward->total_paid > 0
                                || $paidHistory !== null;

                            if ($isPaid) {
                                $counts['approved_paid']++;

                                if (! $dryRun) {
                                    $reward->forceFill([
                                        'status' => 'approved',
                                        'payment_status' => 'paid',
                                        'approval_amount' => $claimAmount,
                                        'total_paid' => $claimAmount,
                                        'remaining_payable' => 0.00,
                                    ])->saveQuietly();
                                }

                                foreach ($histories as $history) {
                                    $historyPaymentStatus = $this->isPaidHistory($history)
                                        ? 'paid'
                                        : ($history->status === 'approved' ? 'OTP' : 'not_applicable');

                                    $historyAmount = $history->status === 'rejected' || $history->status === 'cancelled'
                                        ? 0.00
                                        : $claimAmount;

                                    $counts['history_updated']++;

                                    if (! $dryRun) {
                                        $history->forceFill([
                                            'status' => $history->status === 'paid' ? 'approved' : $history->status,
                                            'payment_status' => $historyPaymentStatus,
                                            'amount' => $historyAmount,
                                            'currency' => $currency,
                                        ])->saveQuietly();
                                    }
                                }
                            } else {
                                $counts['approved_only']++;

                                if (! $dryRun) {
                                    $reward->forceFill([
                                        'payment_status' => 'not_applicable',
                                        'approval_amount' => $claimAmount,
                                        'total_paid' => 0.00,
                                        'remaining_payable' => 0.00,
                                    ])->saveQuietly();
                                }

                                foreach ($histories as $history) {
                                    $historyAmount = $history->status === 'rejected' || $history->status === 'cancelled'
                                        ? 0.00
                                        : $claimAmount;

                                    $counts['history_updated']++;

                                    if (! $dryRun) {
                                        $history->forceFill([
                                            'payment_status' => 'not_applicable',
                                            'amount' => $historyAmount,
                                            'currency' => $currency,
                                        ])->saveQuietly();
                                    }
                                }
                            }
                        } else {
                            $counts['other']++;

                            if (! $dryRun) {
                                $reward->forceFill([
                                    'payment_status' => 'not_applicable',
                                    'approval_amount' => 0.00,
                                    'total_paid' => 0.00,
                                    'remaining_payable' => 0.00,
                                ])->saveQuietly();
                            }

                            foreach ($histories as $history) {
                                $historyAmount = $history->status === 'pending' ? $claimAmount : 0.00;
                                $counts['history_updated']++;

                                if (! $dryRun) {
                                    $history->forceFill([
                                        'payment_status' => 'not_applicable',
                                        'amount' => $historyAmount,
                                        'currency' => $currency,
                                    ])->saveQuietly();
                                }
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
            $this->info('Backfill completed successfully.');
        }

        $this->table(
            ['Category', 'Count'],
            [
                ['Approved & Paid rewards', $counts['approved_paid']],
                ['Approved Only rewards', $counts['approved_only']],
                ['Pending / Rejected / Cancelled rewards', $counts['other']],
                ['History rows processed', $counts['history_updated']],
            ]
        );

        return self::SUCCESS;
    }

    private function isPaidHistory(RewardApprovalStatus $history): bool
    {
        if ($history->status === 'paid' || $history->payment_status === 'paid') {
            return true;
        }

        return preg_match('/\b(paid|disbursed)\b/i', (string) $history->comments) === 1;
    }
}
