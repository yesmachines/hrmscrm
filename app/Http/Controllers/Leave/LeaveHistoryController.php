<?php

namespace App\Http\Controllers\Leave;

use App\Http\Controllers\Controller;
use App\Models\LeaveHistory;
use App\Models\LeaveRequest;
use App\Models\SalesCrm\User;
use App\Rules\Iso8601DateTime;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Inertia\Inertia;

class LeaveHistoryController extends Controller
{
    public function index(Request $request)
    {
        $search = trim($request->string('search')->toString());
        $actionType = $request->string('action_type')->toString();

        $histories = LeaveHistory::with([
            'leaveRequest:id,start_date,end_date',
            'doneBy:id,name',
        ])
            ->when($search !== '', function ($query) use ($search): void {
                $query->where(function ($sub) use ($search): void {
                    $sub->where('remarks', 'like', "%{$search}%")
                        ->orWhere('leave_request_id', 'like', "%{$search}%")
                        ->orWhereHas('doneBy', fn ($u) => $u->where('name', 'like', "%{$search}%"));
                });
            })
            ->when($actionType !== '', fn ($query) => $query->where('action_type', $actionType))
            ->orderBy('id', 'desc')
            ->paginate(15)
            ->withQueryString();

        return Inertia::render('leave-histories/index', [
            'histories' => $histories,
            'filters' => [
                'search' => $search,
                'action_type' => $actionType,
            ],
        ]);
    }

    public function create()
    {
        return Inertia::render('leave-histories/create', [
            'leaveRequests' => LeaveRequest::select('id', 'start_date', 'end_date', 'status')->get(),
            'users' => User::select('id', 'name')->where('status', 1)->get(),
        ]);
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'leave_request_id' => 'required|exists:leave_requests,id',
            'action_type' => 'required|in:applied,approved,rejected,cancelled',
            'remarks' => 'nullable|string',
            'done_by' => 'nullable|exists:users,id',
            'action_on' => ['nullable', 'date', new Iso8601DateTime],
        ]);

        if (! empty($validated['action_on'])) {
            $validated['action_on'] = Carbon::parse($validated['action_on'])->utc();
        }

        LeaveHistory::create($validated);

        return redirect()->route('leave-histories.index')->with('success', 'Leave history record added successfully.');
    }

    public function edit(LeaveHistory $leave_history)
    {
        return Inertia::render('leave-histories/edit', [
            'leave_history' => $leave_history,
            'leaveRequests' => LeaveRequest::select('id', 'start_date', 'end_date', 'status')->get(),
            'users' => User::select('id', 'name')->where('status', 1)->get(),
        ]);
    }

    public function update(Request $request, LeaveHistory $leave_history)
    {
        $validated = $request->validate([
            'leave_request_id' => 'required|exists:leave_requests,id',
            'action_type' => 'required|in:applied,approved,rejected,cancelled',
            'remarks' => 'nullable|string',
            'done_by' => 'nullable|exists:users,id',
            'action_on' => ['nullable', 'date', new Iso8601DateTime],
        ]);

        if (! empty($validated['action_on'])) {
            $validated['action_on'] = Carbon::parse($validated['action_on'])->utc();
        }

        $leave_history->update($validated);

        return redirect()->route('leave-histories.index')->with('success', 'Leave history record updated successfully.');
    }

    public function destroy(LeaveHistory $leave_history)
    {
        $leave_history->delete();

        return redirect()->route('leave-histories.index')->with('success', 'Leave history record deleted successfully.');
    }
}
