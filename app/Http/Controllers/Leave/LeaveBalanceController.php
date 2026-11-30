<?php

namespace App\Http\Controllers\Leave;

use App\Http\Controllers\Controller;
use App\Models\LeaveBalance;
use App\Models\LeaveType;
use App\Models\SalesCrm\Employee;
use App\Services\LeaveBalanceAdjustmentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;

class LeaveBalanceController extends Controller
{
    public function __construct(private readonly LeaveBalanceAdjustmentService $leaveBalanceAdjustmentService) {}

    public function index()
    {
        $balances = LeaveBalance::with([
            'employee:id,user_id,emp_num,employee_code',
            'employee.user:id,name',
            'leaveType:id,leave_name',
        ])->orderBy('id', 'desc')->paginate(15);

        return Inertia::render('leave-balances/index', [
            'balances' => $balances,
        ]);
    }

    public function create()
    {
        return Inertia::render('leave-balances/create', [
            'employees' => Employee::with('user:id,name')->select('id', 'user_id', 'emp_num', 'employee_code')->orderBy('id')->get(),
            'leaveTypes' => LeaveType::select('id', 'leave_name')->get(),
        ]);
    }

    /**
     * Looks up the existing balance for an employee, leave type and year (if any) so the
     * Add Leave Balance form can show current values instead of starting from zero.
     */
    public function lookup(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'employee_id' => 'required|exists:salescrm.employees,id',
            'leave_type_id' => 'required|exists:leave_types,id',
            'year' => 'required|integer|min:2000',
        ]);

        $balance = LeaveBalance::query()
            ->where('employee_id', $validated['employee_id'])
            ->where('leave_type_id', $validated['leave_type_id'])
            ->where('year', $validated['year'])
            ->first();

        return response()->json(['balance' => $balance]);
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'employee_id' => 'required|exists:salescrm.employees,id',
            'leave_type_id' => 'required|exists:leave_types,id',
            'year' => 'required|integer|min:2000',
            'allocated' => 'required|numeric|min:0',
            'carried_forward' => 'required|numeric|min:0',
            'used' => 'required|numeric|min:0',
            'pending' => 'required|numeric|min:0',
            'encashed' => 'required|numeric|min:0',
            'earned' => 'required|numeric|min:0',
            'balance' => 'required|numeric|min:0',
        ]);

        $leaveType = LeaveType::query()->findOrFail($validated['leave_type_id']);
        $employee = Employee::query()->findOrFail($validated['employee_id']);

        $balance = LeaveBalance::query()
            ->where('employee_id', $validated['employee_id'])
            ->where('leave_type_id', $validated['leave_type_id'])
            ->where('year', $validated['year'])
            ->first() ?? new LeaveBalance;

        $balance->fill($validated);
        $this->leaveBalanceAdjustmentService->applyLeaveValidity($balance, $leaveType, $employee->organisation_id);
        $balance->save();

        return redirect()->route('leave-balances.index')->with('success', 'Leave balance added successfully.');
    }

    public function edit(LeaveBalance $leave_balance)
    {
        return Inertia::render('leave-balances/edit', [
            'leave_balance' => $leave_balance,
            'employees' => Employee::with('user:id,name')->select('id', 'user_id', 'emp_num', 'employee_code')->orderBy('id')->get(),
            'leaveTypes' => LeaveType::select('id', 'leave_name')->get(),
        ]);
    }

    public function update(Request $request, LeaveBalance $leave_balance)
    {
        $validated = $request->validate([
            'employee_id' => 'required|exists:salescrm.employees,id',
            'leave_type_id' => 'required|exists:leave_types,id',
            'year' => 'required|integer|min:2000',
            'allocated' => 'required|numeric|min:0',
            'carried_forward' => 'required|numeric|min:0',
            'used' => 'required|numeric|min:0',
            'pending' => 'required|numeric|min:0',
            'encashed' => 'required|numeric|min:0',
            'earned' => 'required|numeric|min:0',
            'balance' => 'required|numeric|min:0',
        ]);

        $leaveType = LeaveType::query()->findOrFail($validated['leave_type_id']);
        $employee = Employee::query()->findOrFail($validated['employee_id']);

        $leave_balance->fill($validated);
        $this->leaveBalanceAdjustmentService->applyLeaveValidity($leave_balance, $leaveType, $employee->organisation_id);
        $leave_balance->save();

        return redirect()->route('leave-balances.index')->with('success', 'Leave balance updated successfully.');
    }

    public function destroy(LeaveBalance $leave_balance)
    {
        $leave_balance->delete();

        return redirect()->route('leave-balances.index')->with('success', 'Leave balance deleted successfully.');
    }
}
