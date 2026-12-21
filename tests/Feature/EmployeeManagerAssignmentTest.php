<?php

use App\Models\SalesCrm\Department;
use App\Models\SalesCrm\Employee;
use App\Models\SalesCrm\EmployeeManager;
use App\Models\SalesCrm\User as SalesCrmUser;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    DB::connection('salescrm')->table('personal_access_tokens')->delete();
    DB::connection('salescrm')->table('employee_managers')->delete();
    DB::connection('salescrm')->table('departments')->delete();
    DB::connection('salescrm')->table('employees')->delete();
    DB::connection('salescrm')->table('users')->delete();
});

test('guests cannot access employee managers index', function () {
    $this->get(route('employee-managers.index'))->assertRedirect(route('login'));
});

test('authenticated users can view employee managers index with assignments and stats', function () {
    $user = createHrmsLoginUser('admin');

    $managerUser = SalesCrmUser::factory()->create(['name' => 'Sarah Connor']);
    $manager = Employee::query()->create([
        'user_id' => $managerUser->id,
        'emp_num' => 'MGR-001',
        'designation' => 'Engineering Lead',
        'division' => 'sd',
        'status' => 1,
        'has_report' => true,
    ]);

    $employeeUser = SalesCrmUser::factory()->create(['name' => 'John Connor']);
    $employee = Employee::query()->create([
        'user_id' => $employeeUser->id,
        'emp_num' => 'EMP-001',
        'designation' => 'Software Engineer',
        'division' => 'sd',
        'status' => 1,
        'has_report' => false,
    ]);

    $department = Department::query()->create([
        'name' => 'Engineering',
        'code' => 'ENG',
        'status' => 1,
    ]);

    EmployeeManager::query()->create([
        'employee_id' => $employee->id,
        'manager_id' => $manager->id,
        'department_id' => $department->id,
        'priority' => 1,
    ]);

    $this->actingAs($user)
        ->get(route('employee-managers.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('employees/managers/index')
            ->has('employees.data', 2)
            ->where('stats.total_assignments', 1)
            ->where('stats.assigned_employees', 1)
            ->where('stats.active_managers', 1)
            ->where('stats.unassigned_employees', 1)
        );
});

test('authenticated users can assign an employee to a manager with priority and department', function () {
    $user = createHrmsLoginUser('admin');

    $mgrUser = SalesCrmUser::factory()->create(['name' => 'Lead Manager']);
    $manager = Employee::query()->create([
        'user_id' => $mgrUser->id,
        'emp_num' => 'M01',
        'designation' => 'Lead',
        'division' => 'sd',
        'status' => 1,
        'has_report' => true,
    ]);

    $empUser = SalesCrmUser::factory()->create(['name' => 'Junior Staff']);
    $employee = Employee::query()->create([
        'user_id' => $empUser->id,
        'emp_num' => 'E01',
        'designation' => 'Junior Dev',
        'division' => 'sd',
        'status' => 1,
        'has_report' => false,
    ]);

    $dept = Department::query()->create([
        'name' => 'Technology',
        'code' => 'TECH',
        'status' => 1,
    ]);

    $response = $this->actingAs($user)
        ->post(route('employee-managers.store'), [
            'employee_id' => $employee->id,
            'manager_id' => $manager->id,
            'department_id' => $dept->id,
            'priority' => 2,
        ]);

    $response->assertRedirect();

    $assignment = EmployeeManager::query()
        ->where('employee_id', $employee->id)
        ->where('manager_id', $manager->id)
        ->first();

    expect($assignment)->not->toBeNull()
        ->and($assignment->department_id)->toBe($dept->id)
        ->and($assignment->priority)->toBe(2);
});

test('cannot assign an employee as their own manager', function () {
    $user = createHrmsLoginUser('admin');

    $empUser = SalesCrmUser::factory()->create();
    $employee = Employee::query()->create([
        'user_id' => $empUser->id,
        'emp_num' => 'E99',
        'designation' => 'Developer',
        'division' => 'sd',
        'status' => 1,
        'has_report' => false,
    ]);

    $response = $this->actingAs($user)
        ->post(route('employee-managers.store'), [
            'employee_id' => $employee->id,
            'manager_id' => $employee->id,
            'priority' => 1,
        ]);

    $response->assertSessionHasErrors('manager_id');
});

test('authenticated users can update a manager assignment', function () {
    $user = createHrmsLoginUser('admin');

    $manager1User = SalesCrmUser::factory()->create();
    $manager1 = Employee::query()->create([
        'user_id' => $manager1User->id,
        'emp_num' => 'M1',
        'designation' => 'Manager 1',
        'division' => 'sd',
        'status' => 1,
        'has_report' => true,
    ]);

    $manager2User = SalesCrmUser::factory()->create();
    $manager2 = Employee::query()->create([
        'user_id' => $manager2User->id,
        'emp_num' => 'M2',
        'designation' => 'Manager 2',
        'division' => 'sd',
        'status' => 1,
        'has_report' => true,
    ]);

    $employeeUser = SalesCrmUser::factory()->create();
    $employee = Employee::query()->create([
        'user_id' => $employeeUser->id,
        'emp_num' => 'E1',
        'designation' => 'Dev',
        'division' => 'sd',
        'status' => 1,
        'has_report' => false,
    ]);

    $assignment = EmployeeManager::query()->create([
        'employee_id' => $employee->id,
        'manager_id' => $manager1->id,
        'priority' => 1,
    ]);

    $response = $this->actingAs($user)
        ->put(route('employee-managers.update', $assignment), [
            'manager_id' => $manager2->id,
            'priority' => 3,
        ]);

    $response->assertRedirect();

    $assignment->refresh();
    expect($assignment->manager_id)->toBe($manager2->id)
        ->and($assignment->priority)->toBe(3);
});

test('authenticated users can remove an employee manager assignment', function () {
    $user = createHrmsLoginUser('admin');

    $managerUser = SalesCrmUser::factory()->create();
    $manager = Employee::query()->create([
        'user_id' => $managerUser->id,
        'emp_num' => 'M1',
        'designation' => 'Manager',
        'division' => 'sd',
        'status' => 1,
        'has_report' => true,
    ]);

    $employeeUser = SalesCrmUser::factory()->create();
    $employee = Employee::query()->create([
        'user_id' => $employeeUser->id,
        'emp_num' => 'E1',
        'designation' => 'Employee',
        'division' => 'sd',
        'status' => 1,
        'has_report' => false,
    ]);

    $assignment = EmployeeManager::query()->create([
        'employee_id' => $employee->id,
        'manager_id' => $manager->id,
        'priority' => 1,
    ]);

    $response = $this->actingAs($user)
        ->delete(route('employee-managers.destroy', $assignment));

    $response->assertRedirect();
    expect(EmployeeManager::find($assignment->id))->toBeNull();
});

test('authenticated users can view active managers reverse list with subordinates ordered by priority', function () {
    $user = createHrmsLoginUser('admin');

    $manager1 = Employee::query()->create([
        'user_id' => SalesCrmUser::factory()->create(['name' => 'Hussain Adil'])->id,
        'emp_num' => '1030',
        'designation' => 'Inside Sales Lead',
        'division' => 'sd',
        'status' => 1,
        'has_report' => true,
    ]);

    $manager2 = Employee::query()->create([
        'user_id' => SalesCrmUser::factory()->create(['name' => 'Jojo Simon'])->id,
        'emp_num' => '1003',
        'designation' => 'Product Manager',
        'division' => 'sd',
        'status' => 1,
        'has_report' => true,
    ]);

    $emp1 = Employee::query()->create([
        'user_id' => SalesCrmUser::factory()->create(['name' => 'Jimcy Justin'])->id,
        'emp_num' => '1110',
        'designation' => 'Sales Associate',
        'division' => 'sd',
        'status' => 1,
        'has_report' => false,
    ]);

    $emp2 = Employee::query()->create([
        'user_id' => SalesCrmUser::factory()->create(['name' => 'Arjun Nair'])->id,
        'emp_num' => '1111',
        'designation' => 'Sales Executive',
        'division' => 'sd',
        'status' => 1,
        'has_report' => false,
    ]);

    $emp3 = Employee::query()->create([
        'user_id' => SalesCrmUser::factory()->create(['name' => 'Shafna Ashraf'])->id,
        'emp_num' => '2002',
        'designation' => 'Sales Associate',
        'division' => 'sd',
        'status' => 1,
        'has_report' => false,
    ]);

    EmployeeManager::query()->create([
        'employee_id' => $emp2->id,
        'manager_id' => $manager1->id,
        'priority' => 2,
    ]);

    EmployeeManager::query()->create([
        'employee_id' => $emp1->id,
        'manager_id' => $manager1->id,
        'priority' => 1,
    ]);

    EmployeeManager::query()->create([
        'employee_id' => $emp3->id,
        'manager_id' => $manager2->id,
        'priority' => 1,
    ]);

    $this->actingAs($user)
        ->get(route('employee-managers.index', ['tab' => 'managers']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('employees/managers/index')
            ->where('employees', null)
            ->where('filters.tab', 'managers')
            ->where('stats.active_managers', 2)
            ->has('managers.data', 2)
            ->where('managers.data.0.id', $manager1->id)
            ->has('managers.data.0.reporting_subordinates', 2)
            ->where('managers.data.0.reporting_subordinates.0.employee_id', $emp1->id)
            ->where('managers.data.0.reporting_subordinates.0.priority', 1)
            ->where('managers.data.0.reporting_subordinates.1.employee_id', $emp2->id)
            ->where('managers.data.0.reporting_subordinates.1.priority', 2)
            ->where('managers.data.1.id', $manager2->id)
            ->has('managers.data.1.reporting_subordinates', 1)
            ->where('managers.data.1.reporting_subordinates.0.employee_id', $emp3->id)
        );
});

test('active managers reverse list supports search, department, and priority filters', function () {
    $user = createHrmsLoginUser('admin');

    $salesDept = Department::query()->create([
        'name' => 'Inside Sales',
        'code' => 'SALES',
        'status' => 1,
    ]);

    $productDept = Department::query()->create([
        'name' => 'Product',
        'code' => 'PROD',
        'status' => 1,
    ]);

    $manager1 = Employee::query()->create([
        'user_id' => SalesCrmUser::factory()->create(['name' => 'Hussain Adil'])->id,
        'emp_num' => '1030',
        'designation' => 'Inside Sales Lead',
        'division' => 'sd',
        'department_id' => $salesDept->id,
        'status' => 1,
        'has_report' => true,
    ]);

    $manager2 = Employee::query()->create([
        'user_id' => SalesCrmUser::factory()->create(['name' => 'Jojo Simon'])->id,
        'emp_num' => '1003',
        'designation' => 'Product Manager',
        'division' => 'sd',
        'department_id' => $productDept->id,
        'status' => 1,
        'has_report' => true,
    ]);

    $sub1 = Employee::query()->create([
        'user_id' => SalesCrmUser::factory()->create(['name' => 'Jimcy Justin'])->id,
        'emp_num' => '1110',
        'designation' => 'Sales Associate',
        'division' => 'sd',
        'status' => 1,
        'has_report' => false,
    ]);

    $sub2 = Employee::query()->create([
        'user_id' => SalesCrmUser::factory()->create(['name' => 'Arjun Nair'])->id,
        'emp_num' => '1111',
        'designation' => 'Sales Executive',
        'division' => 'sd',
        'status' => 1,
        'has_report' => false,
    ]);

    $sub3 = Employee::query()->create([
        'user_id' => SalesCrmUser::factory()->create(['name' => 'Shafna Ashraf'])->id,
        'emp_num' => '2002',
        'designation' => 'Product Analyst',
        'division' => 'sd',
        'status' => 1,
        'has_report' => false,
    ]);

    EmployeeManager::query()->create([
        'employee_id' => $sub1->id,
        'manager_id' => $manager1->id,
        'department_id' => $salesDept->id,
        'priority' => 1,
    ]);

    EmployeeManager::query()->create([
        'employee_id' => $sub2->id,
        'manager_id' => $manager1->id,
        'department_id' => $salesDept->id,
        'priority' => 2,
    ]);

    EmployeeManager::query()->create([
        'employee_id' => $sub3->id,
        'manager_id' => $manager2->id,
        'department_id' => $productDept->id,
        'priority' => 1,
    ]);

    // Search by subordinate name finds their manager with full team
    $this->actingAs($user)
        ->get(route('employee-managers.index', ['tab' => 'managers', 'search' => 'Shafna']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('managers.data', 1)
            ->where('managers.data.0.id', $manager2->id)
        );

    // Search by manager name finds that manager and all subordinates under them
    $this->actingAs($user)
        ->get(route('employee-managers.index', ['tab' => 'managers', 'search' => 'Hussain']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('managers.data', 1)
            ->where('managers.data.0.id', $manager1->id)
            ->has('managers.data.0.reporting_subordinates', 2)
        );

    // Filter by department_id
    $this->actingAs($user)
        ->get(route('employee-managers.index', ['tab' => 'managers', 'department_id' => $productDept->id]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('managers.data', 1)
            ->where('managers.data.0.id', $manager2->id)
        );

    // Filter by priority scopes both managers and their subordinate rows
    $this->actingAs($user)
        ->get(route('employee-managers.index', ['tab' => 'managers', 'priority' => 2]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('managers.data', 1)
            ->where('managers.data.0.id', $manager1->id)
            ->has('managers.data.0.reporting_subordinates', 1)
            ->where('managers.data.0.reporting_subordinates.0.employee_id', $sub2->id)
        );
});

test('active managers reverse list excludes inactive managers and inactive subordinates', function () {
    $user = createHrmsLoginUser('admin');

    $activeManager = Employee::query()->create([
        'user_id' => SalesCrmUser::factory()->create(['name' => 'Active Manager'])->id,
        'emp_num' => 'M10',
        'designation' => 'Lead',
        'division' => 'sd',
        'status' => 1,
        'has_report' => true,
    ]);

    $inactiveManager = Employee::query()->create([
        'user_id' => SalesCrmUser::factory()->create(['name' => 'Inactive Manager'])->id,
        'emp_num' => 'M11',
        'designation' => 'Former Lead',
        'division' => 'sd',
        'status' => 0,
        'has_report' => true,
    ]);

    $activeSub = Employee::query()->create([
        'user_id' => SalesCrmUser::factory()->create(['name' => 'Active Sub'])->id,
        'emp_num' => 'E10',
        'designation' => 'Staff',
        'division' => 'sd',
        'status' => 1,
        'has_report' => false,
    ]);

    $inactiveSub = Employee::query()->create([
        'user_id' => SalesCrmUser::factory()->create(['name' => 'Inactive Sub'])->id,
        'emp_num' => 'E11',
        'designation' => 'Former Staff',
        'division' => 'sd',
        'status' => 0,
        'has_report' => false,
    ]);

    EmployeeManager::query()->create([
        'employee_id' => $activeSub->id,
        'manager_id' => $activeManager->id,
        'priority' => 1,
    ]);

    EmployeeManager::query()->create([
        'employee_id' => $inactiveSub->id,
        'manager_id' => $activeManager->id,
        'priority' => 2,
    ]);

    EmployeeManager::query()->create([
        'employee_id' => $activeSub->id,
        'manager_id' => $inactiveManager->id,
        'priority' => 2,
    ]);

    $this->actingAs($user)
        ->get(route('employee-managers.index', ['tab' => 'managers']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('stats.active_managers', 1)
            ->has('managers.data', 1)
            ->where('managers.data.0.id', $activeManager->id)
            ->has('managers.data.0.reporting_subordinates', 1)
            ->where('managers.data.0.reporting_subordinates.0.employee_id', $activeSub->id)
        );
});
