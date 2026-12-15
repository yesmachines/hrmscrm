<?php

namespace App\Console\Commands;

use App\Models\RewardCategory;
use Database\Seeders\RewardCategorySeeder;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

#[Signature('rewards:prune-categories {--apply : Apply cleanup instead of previewing it}')]
#[Description('Remove unused categories outside the reward catalog and deactivate those with claim history')]
class PruneRewardCategories extends Command
{
    public function handle(): int
    {
        $obsolete = RewardCategory::query()
            ->whereNotIn('short_code', array_column(RewardCategorySeeder::CATEGORIES, 'short_code'));
        $unused = (clone $obsolete)->whereDoesntHave('rewards', fn ($query) => $query->withTrashed());
        $used = (clone $obsolete)->active()->whereHas('rewards', fn ($query) => $query->withTrashed());

        if (! $this->option('apply')) {
            $this->info("Preview: {$unused->count()} to soft-delete, {$used->count()} to deactivate. Use --apply to make changes.");

            return self::SUCCESS;
        }

        [$deleted, $deactivated] = DB::transaction(fn (): array => [
            $unused->delete(),
            $used->update(['status' => 0]),
        ]);

        $this->info("Soft-deleted {$deleted} obsolete categories and deactivated {$deactivated} with claim history.");

        return self::SUCCESS;
    }
}
