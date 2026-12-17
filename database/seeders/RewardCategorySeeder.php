<?php

namespace Database\Seeders;

use App\Models\RewardCategory;
use Illuminate\Database\Seeder;

class RewardCategorySeeder extends Seeder
{
    public const CATEGORIES = [
        ['reward_name' => 'Marketing Reward', 'short_code' => 'MARKETING'],
        ['reward_name' => 'Demo Reward', 'short_code' => 'DEMO'],
        ['reward_name' => 'Installation Reward', 'short_code' => 'INSTALLATION'],
        ['reward_name' => 'Manager Achievement Reward', 'short_code' => 'MANAGER-ACHIEVEMENT'],
        ['reward_name' => 'Sales Associate Projection Achievement Reward', 'short_code' => 'SALES-ASSOC-PROJECTION'],
        ['reward_name' => 'Receivables and Payables Reward', 'short_code' => 'RECEIVABLES-PAYABLES'],
        ['reward_name' => 'Industrial Photography Reward', 'short_code' => 'INDUSTRIAL-PHOTOGRAPHY'],
        ['reward_name' => 'Delivery on Time Reward', 'short_code' => 'DELIVERY-ON-TIME'],
        ['reward_name' => 'Margin Variance Reward', 'short_code' => 'MARGIN-VARIANCE'],
        ['reward_name' => 'Open House Reward', 'short_code' => 'OPEN-HOUSE'],
        ['reward_name' => 'Exceptional Performance Reward', 'short_code' => 'EXCEPTIONAL-PERFORMANCE'],
        ['reward_name' => 'HFZA Stock List Clearance Reward', 'short_code' => 'HFZA-STOCK-CLEARANCE'],
        ['reward_name' => 'Division Manager Reward', 'short_code' => 'DIVISION-MANAGER'],
        ['reward_name' => 'STG Sales Reward', 'short_code' => 'STG-SALES'],
        ['reward_name' => 'RF Sales Reward', 'short_code' => 'RF-SALES'],
        ['reward_name' => 'GB +', 'short_code' => 'GB-PLUS'],
        ['reward_name' => 'Hospitality Reward', 'short_code' => 'HOSPITALITY'],
        ['reward_name' => 'Overseas Reward', 'short_code' => 'OVERSEAS'],
        ['reward_name' => 'SEO and Inside Sales Enquiry Reward', 'short_code' => 'SEO-INSIDE-SALES-ENQUIRY'],
        ['reward_name' => 'Demo Center Visit Reward', 'short_code' => 'DEMO-CENTER-VISIT'],
        ['reward_name' => 'Google Review', 'short_code' => 'GOOGLE-REVIEW'],
        ['reward_name' => 'Adhoc Reward', 'short_code' => 'ADHOC'],
        ['reward_name' => 'Seek Machine Customer Addition Reward', 'short_code' => 'SEEK-MACHINE'],
        ['reward_name' => 'Betting Reward', 'short_code' => 'BETTING'],
        ['reward_name' => 'G.O.A.T', 'short_code' => 'GOAT'],
        ['reward_name' => 'Star of the Quarter', 'short_code' => 'STAR-OF-QUARTER'],
        ['reward_name' => 'Service Performance Reward', 'short_code' => 'SERVICE-PERFORMANCE'],
        ['reward_name' => 'Buds Reward', 'short_code' => 'BUDS'],
        ['reward_name' => 'Customs Clearance Allowance', 'short_code' => 'CUSTOMS-CLEARANCE'],
        ['reward_name' => 'Overtime Allowance', 'short_code' => 'OVERTIME'],
        ['reward_name' => 'Sales Reference Reward', 'short_code' => 'SALES-REFERENCE'],
        ['reward_name' => 'New Client Reward', 'short_code' => 'NEW-CLIENT'],
        ['reward_name' => 'YA- SPECIAL JOB REWARD', 'short_code' => 'YA-SPECIAL-JOB'],
        ['reward_name' => 'Fulfillment Reward', 'short_code' => 'FULFILLMENT'],
        ['reward_name' => 'Special Job Reward', 'short_code' => 'SPECIAL-JOB'],
        ['reward_name' => 'Demo Reward Installation Reward', 'short_code' => 'DEMO-INSTALLATION'],
        ['reward_name' => 'Coin Reward', 'short_code' => 'COIN'],
    ];

    public function run(): void
    {
        foreach (self::CATEGORIES as $category) {
            $categoryModel = RewardCategory::withTrashed()->updateOrCreate(
                ['short_code' => $category['short_code']],
                [
                    ...$category,
                    'status' => 1,
                ],
            );

            if ($categoryModel->trashed()) {
                $categoryModel->restore();
            }
        }

    }
}
