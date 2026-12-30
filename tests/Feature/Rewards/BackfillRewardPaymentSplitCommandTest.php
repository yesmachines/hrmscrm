<?php

use App\Models\Reward;
use App\Models\RewardCategory;
use App\Models\SalesCrm\User as SalesCrmUser;
use Illuminate\Support\Facades\Hash;

test('rewards backfill command updates approved-paid, approved-only, and pending/rejected rewards', function () {
    $user = SalesCrmUser::query()->create([
        'name' => 'Backfill Tester',
        'email' => 'backfill.'.uniqid().'@example.com',
        'password' => Hash::make('Password123!'),
    ]);
    $category = RewardCategory::factory()->create();

    $approvedPaid = Reward::factory()->create([
        'category_id' => $category->id,
        'amount' => 1200,
        'currency' => 'AED',
        'status' => 'approved',
        'payment_status' => 'not_applicable',
        'approval_amount' => 0,
        'total_paid' => 0,
        'remaining_payable' => 0,
    ]);
    $approvedPaid->approvalStatuses()->createMany([
        [
            'done_by' => $user->id,
            'done_on' => now()->subDay(),
            'comments' => 'Existing reward recorded as approved.',
            'status' => 'approved',
            'payment_status' => 'not_applicable',
            'amount' => 0,
            'currency' => 'AED',
        ],
        [
            'done_by' => $user->id,
            'done_on' => now(),
            'comments' => 'Paid by HR/Finance via Mobile App.',
            'status' => 'approved',
            'payment_status' => 'not_applicable',
            'amount' => 0,
            'currency' => 'AED',
        ],
    ]);

    $approvedOnly = Reward::factory()->create([
        'category_id' => $category->id,
        'amount' => 800,
        'currency' => 'USD',
        'status' => 'approved',
        'payment_status' => 'not_applicable',
        'approval_amount' => 0,
        'total_paid' => 0,
        'remaining_payable' => 0,
    ]);
    $approvedOnly->approvalStatuses()->create([
        'done_by' => $user->id,
        'done_on' => now(),
        'comments' => 'Approved by manager.',
        'status' => 'approved',
        'payment_status' => 'not_applicable',
        'amount' => 0,
        'currency' => 'USD',
    ]);

    $pending = Reward::factory()->create([
        'category_id' => $category->id,
        'amount' => 500,
        'currency' => 'AED',
        'status' => 'pending',
    ]);
    $pending->approvalStatuses()->create([
        'done_by' => $user->id,
        'done_on' => now(),
        'comments' => 'Submitted.',
        'status' => 'pending',
        'payment_status' => 'not_applicable',
        'amount' => 0,
        'currency' => 'AED',
    ]);

    $rejected = Reward::factory()->create([
        'category_id' => $category->id,
        'amount' => 400,
        'currency' => 'AED',
        'status' => 'rejected',
    ]);
    $rejected->approvalStatuses()->create([
        'done_by' => $user->id,
        'done_on' => now(),
        'comments' => 'Rejected.',
        'status' => 'rejected',
        'payment_status' => 'not_applicable',
        'amount' => 0,
        'currency' => 'AED',
    ]);

    // Dry run does not mutate DB
    $this->artisan('rewards:backfill-payment-split', ['--dry-run' => true])
        ->assertSuccessful();
    expect((float) $approvedPaid->fresh()->approval_amount)->toBe(0.0);

    // Actual run
    $this->artisan('rewards:backfill-payment-split')
        ->assertSuccessful();

    $approvedPaid->refresh();
    expect($approvedPaid->payment_status)->toBe('paid')
        ->and((float) $approvedPaid->approval_amount)->toBe(1200.0)
        ->and((float) $approvedPaid->total_paid)->toBe(1200.0)
        ->and((float) $approvedPaid->remaining_payable)->toBe(0.0);

    $paidHistories = $approvedPaid->approvalStatuses()->orderBy('id')->get();
    expect($paidHistories[0]->payment_status)->toBe('OTP')
        ->and((float) $paidHistories[0]->amount)->toBe(1200.0)
        ->and($paidHistories[1]->payment_status)->toBe('paid')
        ->and((float) $paidHistories[1]->amount)->toBe(1200.0);

    $approvedOnly->refresh();
    expect($approvedOnly->payment_status)->toBe('not_applicable')
        ->and((float) $approvedOnly->approval_amount)->toBe(800.0)
        ->and((float) $approvedOnly->total_paid)->toBe(0.0)
        ->and((float) $approvedOnly->remaining_payable)->toBe(0.0);
    expect($approvedOnly->approvalStatuses()->first()->payment_status)->toBe('not_applicable')
        ->and((float) $approvedOnly->approvalStatuses()->first()->amount)->toBe(800.0);

    $pending->refresh();
    expect($pending->payment_status)->toBe('not_applicable')
        ->and((float) $pending->approval_amount)->toBe(0.0)
        ->and((float) $pending->approvalStatuses()->first()->amount)->toBe(500.0);

    $rejected->refresh();
    expect($rejected->payment_status)->toBe('not_applicable')
        ->and((float) $rejected->approval_amount)->toBe(0.0)
        ->and((float) $rejected->approvalStatuses()->first()->amount)->toBe(0.0);
});
