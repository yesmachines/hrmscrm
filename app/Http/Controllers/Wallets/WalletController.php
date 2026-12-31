<?php

namespace App\Http\Controllers\Wallets;

use App\Http\Controllers\Controller;
use App\Models\Organisation;
use App\Models\SalesCrm\Employee;
use App\Services\EmployeeWalletService;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class WalletController extends Controller
{
    public function index(Request $request, EmployeeWalletService $walletService): Response
    {
        $validated = $request->validate([
            'search' => ['nullable', 'string', 'max:255'],
            'organisation_id' => ['nullable', 'integer'],
            'per_page' => ['nullable', 'integer', 'in:10,25,50'],
        ]);

        $cutoffMonth = $walletService->cutoffMonth();
        $cutoffStart = Carbon::createFromFormat('!Y-m', $cutoffMonth)->startOfMonth();
        $cutoffLabel = 'Till '.$cutoffStart->format('M-Y');
        $completedMonths = (int) $cutoffStart->month;

        $search = trim((string) ($validated['search'] ?? ''));
        $organisationId = isset($validated['organisation_id']) ? (int) $validated['organisation_id'] : null;

        $employeesQuery = Employee::query()
            ->with(['user:id,name', 'organisation:id,org_name'])
            ->where('status', 1)
            ->when($organisationId !== null, fn (Builder $q) => $q->where('organisation_id', $organisationId))
            ->when($search !== '', function (Builder $q) use ($search): void {
                $q->where(function (Builder $inner) use ($search): void {
                    $inner->where('emp_num', 'like', "%{$search}%")
                        ->orWhere('designation', 'like', "%{$search}%")
                        ->orWhereHas('user', fn (Builder $u) => $u->where('name', 'like', "%{$search}%"));
                });
            })
            ->orderBy('emp_num');

        $paginatedEmployees = $employeesQuery
            ->paginate((int) ($validated['per_page'] ?? 15))
            ->withQueryString();

        $summaries = $walletService->summaryForEmployees($paginatedEmployees->getCollection(), $cutoffMonth);

        $paginatedEmployees->setCollection($summaries);

        return Inertia::render('wallets/average-earnings', [
            'records' => $paginatedEmployees,
            'cutoffMonth' => $cutoffMonth,
            'cutoffLabel' => $cutoffLabel,
            'completedMonths' => $completedMonths,
            'organisations' => Organisation::query()->where('status', 1)->orderBy('org_name')->get(['id', 'org_name']),
            'filters' => [
                'search' => $search,
                'organisation_id' => $organisationId ? (string) $organisationId : '',
            ],
        ]);
    }
}
