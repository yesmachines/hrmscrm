<?php

namespace App\Actions;

use App\Models\EmployeeProfile;
use App\Models\SalesCrm\Employee;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Apply an import row's updates to an existing employee.
 *
 * Only a deliberately narrow allowlist of employment and personal-profile
 * fields may be changed this way. Identity fields (name, work email, office
 * mobile, employee number, and an existing original hire date) and the ACL
 * system role are never changed here, since Sales CRM is a live system shared
 * with other connected projects.
 */
class ImportEmployeeUpdate
{
    /**
     * Sales CRM `employees` columns an import row is allowed to update.
     *
     * @var list<string>
     */
    public const SALES_FIELDS = [
        'department_id',
        'designation_id',
        'designation',
        'employment_status',
        'division',
        'organisation_id',
        'office_location_id',
        'joining_date',
    ];

    /**
     * HRMS `employee_profiles` columns an import row is allowed to update.
     *
     * @var list<string>
     */
    public const PROFILE_FIELDS = [
        'gender',
        'dob_personal',
        'marital_status',
        'nationality',
        'religion',
        'blood_group',
        'personal_email',
        'personal_mobile',
        'address_uae',
        'emergency_contact_name',
        'emergency_relation',
        'emergency_mobile',
        'home_country',
        'address_home',
        'home_mobile',
        'home_emergency_name',
        'home_emergency_relation',
        'home_emergency_mobile',
        'visa_type',
        'visa_from',
        'dob_passport',
        'total_experience',
        'highest_education',
    ];

    /**
     * @param  array<string, mixed>  $data  Row data already filtered to allowed fields by the caller.
     *
     * @throws Throwable
     */
    public function handle(Employee $employee, array $data): Employee
    {
        $sales = DB::connection('salescrm');
        $hrms = DB::connection();

        $sales->beginTransaction();
        $hrms->beginTransaction();

        try {
            $employeeChanges = array_intersect_key($data, array_flip(self::SALES_FIELDS));
            if ($employeeChanges !== []) {
                $employee->update($employeeChanges);
            }

            $profileChanges = array_intersect_key($data, array_flip(self::PROFILE_FIELDS));
            if ($profileChanges !== []) {
                EmployeeProfile::query()->updateOrCreate(
                    ['employee_id' => $employee->id],
                    $profileChanges,
                );
            }

            $sales->commit();
            $hrms->commit();

            return $employee->fresh(['user']) ?? $employee;
        } catch (Throwable $exception) {
            $sales->rollBack();
            $hrms->rollBack();

            throw $exception;
        }
    }
}
