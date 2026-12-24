<?php

namespace App\Http\Controllers\Employees;

use App\Http\Controllers\Controller;
use App\Http\Requests\Employees\StoreEmployeeManagerRequest;
use App\Http\Requests\Employees\UpdateEmployeeManagerRequest;
use App\Models\SalesCrm\Department;
use App\Models\SalesCrm\Employee;
use App\Models\SalesCrm\EmployeeManager;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class EmployeeManagerController extends Controller
{
    /**
     * Display a listing of manager assignments.
     */
    public function index(Request $request): Response
    {
        $search = $request->string('search')->trim()->value() ?: null;
        $departmentId = $request->input('department_id');
        $managerId = $request->input('manager_id');
        $priority = $request->input('priority');
        $tab = $request->input('tab', 'all'); // 'all', 'assigned', 'unassigned', 'managers'

        $employees = $tab === 'managers'
            ? null
            : $this->buildEmployeesPaginator($search, $departmentId, $managerId, $priority, $tab);

        $managers = $tab === 'managers'
            ? $this->buildManagersPaginator($search, $departmentId, $managerId, $priority)
            : null;

        $allEmployees = Employee::query()
            ->where('status', 1)
            ->with('user:id,name,email')
            ->orderBy('id')
            ->get(['id', 'user_id', 'emp_num', 'employee_code', 'designation'])
            ->map(fn (Employee $e) => [
                'id' => $e->id,
                'name' => $e->user?->name ?? "Employee #{$e->emp_num}",
                'email' => $e->user?->email,
                'emp_num' => $e->emp_num,
                'employee_code' => $e->employee_code,
                'designation' => $e->designation,
            ]);

        $departments = Department::query()
            ->orderBy('name')
            ->get(['id', 'name', 'code']);

        $totalAssignments = EmployeeManager::query()->count();
        $assignedEmployeesCount = Employee::query()
            ->where('status', 1)
            ->has('reportingManagers')
            ->count();
        $activeManagersCount = Employee::query()
            ->where('status', 1)
            ->whereHas('reportingSubordinates.employee', function (Builder $query) {
                $query->where('status', 1);
            })
            ->count();
        $totalEmployeesCount = Employee::query()->where('status', 1)->count();
        $unassignedCount = max(0, $totalEmployeesCount - $assignedEmployeesCount);

        return Inertia::render('employees/managers/index', [
            'employees' => $employees,
            'managers' => $managers,
            'allEmployees' => $allEmployees,
            'departments' => $departments,
            'filters' => [
                'search' => $search ?? '',
                'department_id' => $departmentId ?? '',
                'manager_id' => $managerId ?? '',
                'priority' => $priority ?? '',
                'tab' => $tab,
            ],
            'stats' => [
                'total_assignments' => $totalAssignments,
                'assigned_employees' => $assignedEmployeesCount,
                'active_managers' => $activeManagersCount,
                'total_employees' => $totalEmployeesCount,
                'unassigned_employees' => $unassignedCount,
            ],
        ]);
    }

    /**
     * Build the paginated employee-centric listing.
     *
     * @return LengthAwarePaginator<int, Employee>
     */
    private function buildEmployeesPaginator(
        ?string $search,
        mixed $departmentId,
        mixed $managerId,
        mixed $priority,
        string $tab,
    ): LengthAwarePaginator {
        $query = Employee::query()
            ->where('status', 1)
            ->with([
                'user:id,name,email',
                'department:id,name,code',
                'reportingManagers' => function ($q) {
                    $q->with([
                        'manager:id,user_id,emp_num,employee_code,designation,division,image_url',
                        'manager.user:id,name,email',
                        'department:id,name,code',
                    ])->orderBy('priority');
                },
            ]);

        if ($tab === 'assigned') {
            $query->has('reportingManagers');
        } elseif ($tab === 'unassigned') {
            $query->doesntHave('reportingManagers');
        }

        if ($search !== null) {
            $query->where(function (Builder $q) use ($search) {
                $q->where('emp_num', 'like', "%{$search}%")
                    ->orWhere('employee_code', 'like', "%{$search}%")
                    ->orWhere('designation', 'like', "%{$search}%")
                    ->orWhereHas('user', function (Builder $uq) use ($search) {
                        $uq->where('name', 'like', "%{$search}%")
                            ->orWhere('email', 'like', "%{$search}%");
                    })
                    ->orWhereHas('reportingManagers.manager.user', function (Builder $mq) use ($search) {
                        $mq->where('name', 'like', "%{$search}%")
                            ->orWhere('email', 'like', "%{$search}%");
                    })
                    ->orWhereHas('reportingManagers.department', function (Builder $dq) use ($search) {
                        $dq->where('name', 'like', "%{$search}%")
                            ->orWhere('code', 'like', "%{$search}%");
                    });
            });
        }

        if ($departmentId !== null && $departmentId !== '') {
            $query->where(function (Builder $q) use ($departmentId) {
                $q->where('department_id', (int) $departmentId)
                    ->orWhereHas('reportingManagers', function (Builder $rq) use ($departmentId) {
                        $rq->where('department_id', (int) $departmentId);
                    });
            });
        }

        if ($managerId !== null && $managerId !== '') {
            $query->whereHas('reportingManagers', function (Builder $rq) use ($managerId) {
                $rq->where('manager_id', (int) $managerId);
            });
        }

        if ($priority !== null && $priority !== '') {
            $query->whereHas('reportingManagers', function (Builder $rq) use ($priority) {
                $rq->where('priority', (int) $priority);
            });
        }

        return $query
            ->orderBy('id', 'desc')
            ->paginate(15)
            ->withQueryString();
    }

    /**
     * Build the paginated manager-centric reverse listing.
     *
     * @return LengthAwarePaginator<int, Employee>
     */
    private function buildManagersPaginator(
        ?string $search,
        mixed $departmentId,
        mixed $managerId,
        mixed $priority,
    ): LengthAwarePaginator {
        $hasPriority = $priority !== null && $priority !== '';

        $query = Employee::query()
            ->where('status', 1)
            ->whereHas('reportingSubordinates', function (Builder $rq) use ($hasPriority, $priority) {
                $rq->whereHas('employee', function (Builder $eq) {
                    $eq->where('status', 1);
                });

                if ($hasPriority) {
                    $rq->where('priority', (int) $priority);
                }
            })
            ->with([
                'user:id,name,email',
                'department:id,name,code',
                'reportingSubordinates' => function ($q) use ($hasPriority, $priority) {
                    $q->whereHas('employee', function (Builder $eq) {
                        $eq->where('status', 1);
                    });

                    if ($hasPriority) {
                        $q->where('priority', (int) $priority);
                    }

                    $q->with([
                        'employee:id,user_id,department_id,emp_num,employee_code,designation,division,image_url',
                        'employee.user:id,name,email',
                        'employee.department:id,name,code',
                        'department:id,name,code',
                    ])->orderBy('priority')->orderBy('id');
                },
            ])
            ->withCount([
                'reportingSubordinates as active_subordinates_count' => function (Builder $q) use ($hasPriority, $priority) {
                    $q->whereHas('employee', function (Builder $eq) {
                        $eq->where('status', 1);
                    });

                    if ($hasPriority) {
                        $q->where('priority', (int) $priority);
                    }
                },
            ]);

        if ($search !== null) {
            $query->where(function (Builder $q) use ($search) {
                $q->where('emp_num', 'like', "%{$search}%")
                    ->orWhere('employee_code', 'like', "%{$search}%")
                    ->orWhere('designation', 'like', "%{$search}%")
                    ->orWhereHas('user', function (Builder $uq) use ($search) {
                        $uq->where('name', 'like', "%{$search}%")
                            ->orWhere('email', 'like', "%{$search}%");
                    })
                    ->orWhereHas('department', function (Builder $dq) use ($search) {
                        $dq->where('name', 'like', "%{$search}%")
                            ->orWhere('code', 'like', "%{$search}%");
                    })
                    ->orWhereHas('reportingSubordinates', function (Builder $sq) use ($search) {
                        $sq->whereHas('employee', function (Builder $eq) {
                            $eq->where('status', 1);
                        })->where(function (Builder $inner) use ($search) {
                            $inner->whereHas('employee', function (Builder $eq) use ($search) {
                                $eq->where('emp_num', 'like', "%{$search}%")
                                    ->orWhere('employee_code', 'like', "%{$search}%")
                                    ->orWhere('designation', 'like', "%{$search}%")
                                    ->orWhereHas('user', function (Builder $uq) use ($search) {
                                        $uq->where('name', 'like', "%{$search}%")
                                            ->orWhere('email', 'like', "%{$search}%");
                                    });
                            })->orWhereHas('department', function (Builder $dq) use ($search) {
                                $dq->where('name', 'like', "%{$search}%")
                                    ->orWhere('code', 'like', "%{$search}%");
                            });
                        });
                    });
            });
        }

        if ($departmentId !== null && $departmentId !== '') {
            $query->where(function (Builder $q) use ($departmentId) {
                $q->where('department_id', (int) $departmentId)
                    ->orWhereHas('reportingSubordinates', function (Builder $rq) use ($departmentId) {
                        $rq->whereHas('employee', function (Builder $eq) {
                            $eq->where('status', 1);
                        })->where(function (Builder $dq) use ($departmentId) {
                            $dq->where('department_id', (int) $departmentId)
                                ->orWhereHas('employee', function (Builder $eq) use ($departmentId) {
                                    $eq->where('department_id', (int) $departmentId);
                                });
                        });
                    });
            });
        }

        if ($managerId !== null && $managerId !== '') {
            $query->where('id', (int) $managerId);
        }

        return $query
            ->orderByDesc('active_subordinates_count')
            ->orderBy('id', 'desc')
            ->paginate(15)
            ->withQueryString();
    }

    /**
     * Store a newly created manager assignment.
     */
    public function store(StoreEmployeeManagerRequest $request): RedirectResponse
    {
        $payload = $request->assignmentPayload();

        EmployeeManager::query()->updateOrCreate(
            [
                'employee_id' => $payload['employee_id'],
                'manager_id' => $payload['manager_id'],
            ],
            [
                'department_id' => $payload['department_id'],
                'priority' => $payload['priority'],
            ]
        );

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => __('Reporting manager assigned successfully.'),
        ]);

        return back();
    }

    /**
     * Update an existing manager assignment.
     */
    public function update(UpdateEmployeeManagerRequest $request, EmployeeManager $employeeManager): RedirectResponse
    {
        $payload = $request->updatePayload();

        $employeeManager->update($payload);

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => __('Manager assignment updated successfully.'),
        ]);

        return back();
    }

    /**
     * Remove an existing manager assignment.
     */
    public function destroy(EmployeeManager $employeeManager): RedirectResponse
    {
        $employeeManager->delete();

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => __('Manager assignment removed successfully.'),
        ]);

        return back();
    }
}
