<?php

namespace App\Support;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class ClaimStatusTotals
{
    /**
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     * @return list<array{status: string, count: int, amounts: list<array{currency: ?string, amount: string}>}>
     */
    public static function forQuery(Builder $query): array
    {
        $rows = (clone $query)->toBase()
            ->select('status', 'currency')
            ->selectRaw('COUNT(*) AS claim_count, SUM(amount) AS total_amount')
            ->groupBy('status', 'currency')
            ->orderBy('status')
            ->orderBy('currency')
            ->get()
            ->groupBy('status');

        $totals = [];

        foreach ($rows as $status => $groups) {
            $amounts = [];

            foreach ($groups as $group) {
                if ($group->total_amount !== null) {
                    $amounts[] = ['currency' => $group->currency, 'amount' => (string) $group->total_amount];
                }
            }

            $totals[] = ['status' => $status, 'count' => (int) $groups->sum('claim_count'), 'amounts' => $amounts];
        }

        return $totals;
    }
}
