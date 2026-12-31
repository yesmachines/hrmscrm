<?php

namespace App\Console\Commands;

use App\Models\BenefitRequest;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class RevertBenefitNetAmount extends Command
{
    /**
     * @var list<string>
     */
    private const DEFAULT_REQUEST_NOS = [
        'YM-BEN-1FRF5BBONBRI',
        'YM-BEN-GFIUXJUBVHOA',
    ];

    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'benefits:revert-net-amount
        {request_nos?* : Request numbers to revert (defaults to YM-BEN-1FRF5BBONBRI and YM-BEN-GFIUXJUBVHOA)}
        {--dry-run : Preview changes without modifying the database}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Revert net_amount on specific benefit_requests and amount on their benefit_approval_statuses.';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $rawNos = $this->argument('request_nos');
        $requestNos = collect(is_array($rawNos) && $rawNos !== [] ? $rawNos : self::DEFAULT_REQUEST_NOS)
            ->map(fn (string $no): string => trim($no))
            ->filter()
            ->unique()
            ->values()
            ->all();

        $counts = [
            'requests_reverted' => 0,
            'history_reverted' => 0,
        ];

        $apply = function () use ($requestNos, $dryRun, &$counts): void {
            $requests = BenefitRequest::query()
                ->with('approvalStatuses')
                ->whereIn('request_no', $requestNos)
                ->get();

            foreach ($requests as $benefitRequest) {
                $counts['requests_reverted']++;

                if (! $dryRun) {
                    $benefitRequest->forceFill([
                        'net_amount' => 0.00,
                    ])->saveQuietly();
                }

                foreach ($benefitRequest->approvalStatuses as $history) {
                    $counts['history_reverted']++;

                    if (! $dryRun) {
                        $history->forceFill([
                            'amount' => 0.00,
                        ])->saveQuietly();
                    }
                }
            }
        };

        if ($dryRun) {
            $apply();
            $this->info('Dry run complete (no database changes made).');
        } else {
            DB::transaction($apply);
            $this->info('Benefit net_amount revert completed successfully.');
        }

        $this->table(
            ['Category', 'Count'],
            [
                ['Target request numbers', count($requestNos)],
                ['Benefit requests reverted', $counts['requests_reverted']],
                ['Approval status rows reverted', $counts['history_reverted']],
            ]
        );

        return self::SUCCESS;
    }
}
