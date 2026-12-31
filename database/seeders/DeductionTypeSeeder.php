<?php

namespace Database\Seeders;

use App\Models\DeductionType;
use Illuminate\Database\Seeder;

class DeductionTypeSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $types = [
            // Reward Deductions
            [
                'deduction_name' => 'LRF',
                'short_code' => 'LRF',
                'details' => 'Reward deduction: LRF',
                'status' => 1,
            ],
            [
                'deduction_name' => 'MPD',
                'short_code' => 'MPD',
                'details' => 'Reward deduction: MPD',
                'status' => 1,
            ],

            // Salary Deductions
            [
                'deduction_name' => 'LOAN',
                'short_code' => 'LOAN',
                'details' => 'Salary deduction: LOAN',
                'status' => 1,
            ],
            [
                'deduction_name' => 'LOP',
                'short_code' => 'LOP',
                'details' => 'Salary deduction: LOP',
                'status' => 1,
            ],
            [
                'deduction_name' => 'Attendance Shortage',
                'short_code' => 'ATTENDANCE-SHORTAGE',
                'details' => 'Salary deduction: Attendance Shortage',
                'status' => 1,
            ],
            [
                'deduction_name' => 'Excess',
                'short_code' => 'EXCESS',
                'details' => 'Salary deduction: Excess',
                'status' => 1,
            ],
        ];

        foreach ($types as $type) {
            DeductionType::query()->updateOrCreate(
                ['short_code' => $type['short_code']],
                $type
            );
        }
    }
}
