<?php

use App\Http\Resources\Api\V1\EmployeeResource;
use App\Models\SalesCrm\Employee;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

uses(TestCase::class);

beforeEach(function (): void {
    Storage::fake('public');
    config(['filesystems.salescrm_asset_url' => 'https://salescrm.example.test/storage/']);
});

test('employee resources expose an encoded SalesCRM photo URL and preserve the stored path', function () {
    $path = 'employees/Test Employee.jpg';
    $employee = new Employee(['image_url' => $path]);
    $employee->setRelation('user', null);

    $data = new EmployeeResource($employee)->toArray(Request::create('/'));

    expect($data['image_url'])->toBe('https://salescrm.example.test/storage/employees/Test%20Employee.jpg')
        ->and($data['image_path'])->toBe($path);
});

test('employee photos uploaded to HRMS still use local storage', function () {
    $path = 'employees/hrms-upload.jpg';
    config(['filesystems.salescrm_employee_photo_path_overrides' => [$path => 'employees/remote.jpg']]);
    Storage::disk('public')->put($path, 'photo');

    expect(new Employee(['image_url' => $path])->photoUrl())->toBe(asset('storage/'.$path));
});

test('HRMS can display a replacement photo without changing the SalesCRM record', function () {
    $path = 'employees/old.jpg';
    config(['filesystems.salescrm_employee_photo_path_overrides' => [$path => 'employees/Current Photo.jpg']]);
    $employee = new Employee(['image_url' => $path]);

    expect($employee->photoUrl())->toBe('https://salescrm.example.test/storage/employees/Current%20Photo.jpg')
        ->and($employee->image_url)->toBe($path);
});

test('employee photo URLs leave absolute URLs and missing photos unchanged', function (?string $value) {
    expect(new Employee(['image_url' => $value])->photoUrl())->toBe($value);
})->with(['https://images.example.test/photo.jpg', null]);
