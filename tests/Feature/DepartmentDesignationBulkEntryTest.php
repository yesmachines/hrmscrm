<?php

use App\Models\Designation;
use App\Models\SalesCrm\Department;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

test('guests cannot access department and designation bulk entry', function () {
    $this->get(route('organisation.catalog.bulk-entry'))
        ->assertRedirect(route('login'));
});

test('authenticated users can view department and designation bulk entry', function () {
    $user = createHrmsLoginUser('admin');

    $this->actingAs($user)
        ->get(route('organisation.catalog.bulk-entry'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('departments/bulk-entry')
        );
});

test('bulk department entry requires a code', function () {
    $user = createHrmsLoginUser('admin');
    $name = 'Bulk Entry Department Missing Code '.Str::upper(Str::random(8));

    $this->actingAs($user)
        ->from(route('organisation.catalog.bulk-entry'))
        ->post(route('organisation.catalog.bulk-entry.departments'), [
            'rows' => [[
                'name' => $name,
                'code' => '',
            ]],
        ])
        ->assertSessionHasErrors('rows.0.code');

    expect(Department::query()->where('name', $name)->exists())->toBeFalse();
});

test('bulk designation entry saves active records for active departments', function () {
    $user = createHrmsLoginUser('admin');
    $token = Str::upper(Str::random(8));
    $department = Department::query()->create([
        'name' => "Bulk Entry Department {$token}",
        'code' => "BED{$token}",
        'status' => 1,
    ]);
    $title = "Bulk Entry Designation {$token}";

    try {
        $this->actingAs($user)
            ->post(route('organisation.catalog.bulk-entry.designations'), [
                'rows' => [[
                    'department' => $department->name,
                    'title' => $title,
                    'shortcode' => 'BED',
                ]],
            ])
            ->assertRedirect(route('organisation.catalog.bulk-entry'));

        $designation = Designation::query()
            ->where('department_id', $department->id)
            ->where('title', $title)
            ->firstOrFail();

        expect($designation->status)->toBe(1)
            ->and($designation->shortcode)->toBe('BED');
    } finally {
        Designation::query()->where('title', $title)->delete();
        $department->delete();
    }
});

test('bulk designation entry rejects unknown departments without partial writes', function () {
    $user = createHrmsLoginUser('admin');
    $token = Str::upper(Str::random(8));
    $title = "Unmapped Bulk Entry {$token}";

    $this->actingAs($user)
        ->from(route('organisation.catalog.bulk-entry'))
        ->post(route('organisation.catalog.bulk-entry.designations'), [
            'rows' => [[
                'department' => "Unknown Department {$token}",
                'title' => $title,
                'shortcode' => 'UBE',
            ]],
        ])
        ->assertSessionHasErrors('rows.0.department');

    expect(Designation::query()->where('title', $title)->exists())->toBeFalse();
});
