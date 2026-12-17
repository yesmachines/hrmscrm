<?php

namespace App\Http\Controllers\Documents;

use App\Http\Controllers\Controller;
use App\Models\EmployeeDocument;
use App\Models\SalesCrm\Employee;
use App\Services\EmployeeDocumentReminderService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class DocumentReminderController extends Controller
{
    public function index(Request $request, EmployeeDocumentReminderService $reminderService): Response
    {
        $today = Carbon::today();
        $filter = $request->input('urgency');
        $search = $request->input('search');
        $query = $reminderService
            ->remindersQuery(
                is_string($filter) ? $filter : null,
                is_string($search) ? $search : null,
            )
            ->with(['documentType.category', 'files' => fn ($q) => $q->orderByDesc('id')]);

        $reminders = $query->paginate(15)
            ->withQueryString()
            ->through(function (EmployeeDocument $doc) use ($reminderService, $today) {
                $employee = Employee::query()->with('user:id,name,email')->find($doc->employee_id);
                $daysRemaining = $reminderService->daysRemaining($doc->expiry_date, $today);

                return [
                    'id' => $doc->id,
                    'employee_id' => $doc->employee_id,
                    'employee_name' => $employee?->user?->name ?? "Employee #{$doc->employee_id}",
                    'employee_email' => $employee?->user?->email,
                    'emp_num' => $employee?->emp_num,
                    'document_name' => $doc->documentType?->document_name,
                    'document_number' => $doc->document_number,
                    'expiry_date' => $doc->expiry_date?->format('d M Y'),
                    'days_remaining' => $daysRemaining,
                    'urgency' => $reminderService->urgencyFor($daysRemaining),
                    'status' => $doc->status,
                ];
            });

        return Inertia::render('document-reminders/index', [
            'reminders' => $reminders,
            'filters' => $request->only(['urgency', 'search']),
        ]);
    }
}
