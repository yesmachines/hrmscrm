<?php

namespace App\Http\Controllers\Documents;

use App\Http\Controllers\Controller;
use App\Models\DocumentType;
use App\Models\EmployeeDocument;
use App\Models\EmployeeDocumentFile;
use App\Models\EmployeeDocumentHistory;
use App\Services\Notifications\NotificationService;
use App\Support\NotificationModule;
use App\Support\NotificationType;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class HrPolicyController extends Controller
{
    public function index(Request $request): Response
    {
        $search = trim((string) $request->input('search', ''));

        $policies = EmployeeDocument::query()
            ->with(['documentType', 'files' => fn ($q) => $q->orderByDesc('id')])
            ->where('status', '!=', 'cancelled')
            ->whereHas('documentType.category', function ($q) {
                $q->where('short_code', 'hr_docs');
            })
            ->when($search !== '', function ($query) use ($search): void {
                $query->where(function ($q) use ($search): void {
                    $q->where('document_title', 'like', "%{$search}%")
                        ->orWhere('remarks', 'like', "%{$search}%")
                        ->orWhereHas('documentType', function ($typeQuery) use ($search): void {
                            $typeQuery->where('document_name', 'like', "%{$search}%")
                                ->orWhere('document_code', 'like', "%{$search}%");
                        });
                });
            })
            ->orderBy('id')
            ->paginate(15)
            ->withQueryString()
            ->through(function (EmployeeDocument $doc) {
                $latestFile = $doc->files->first();

                return [
                    'id' => $doc->id,
                    'policy_name' => $doc->document_title ?: $doc->documentType?->document_name,
                    'document_code' => $doc->documentType?->document_code,
                    'version' => 'Version '.($doc->current_version ?? '1.0'),
                    'remarks' => $doc->remarks,
                    'updated_at' => $doc->updated_at?->toISOString(),
                    'file_url' => $latestFile?->fileUrl(),
                    'files' => $doc->files->map(fn ($f) => [
                        'id' => $f->id,
                        'version_no' => $f->version_no,
                        'file_url' => $f->fileUrl(),
                        'uploaded_date' => $f->uploaded_date?->toISOString(),
                        'change_notes' => $f->change_notes,
                    ]),
                ];
            });

        $policyTypes = DocumentType::query()
            ->whereHas('category', fn ($q) => $q->where('short_code', 'hr_docs'))
            ->get(['id', 'document_name', 'document_code']);

        return Inertia::render('hr-policies/index', [
            'policies' => $policies,
            'policyTypes' => $policyTypes,
            'filters' => ['search' => $search],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $request->validate([
            'document_type_id' => 'required|exists:document_types,id',
            'policy_name' => 'required|string|max:255',
            'version' => 'required|string|max:20',
            'remarks' => 'nullable|string',
            'file' => 'required|file|mimes:pdf|max:10240',
        ]);

        $document = DB::transaction(function () use ($request): EmployeeDocument {
            $docType = DocumentType::query()->findOrFail($request->input('document_type_id'));

            $document = EmployeeDocument::query()->create([
                'employee_id' => 0, // 0 signifies company-wide policy
                'document_type_id' => $docType->id,
                'document_title' => $request->input('policy_name'),
                'current_version' => $request->input('version'),
                'remarks' => $request->input('remarks'),
                'status' => 'approved',
                'created_by' => $request->user()?->id,
            ]);

            $filePath = $request->file('file')->store('company_policies', 's3');
            EmployeeDocumentFile::query()->create([
                'employee_document_id' => $document->id,
                'version_no' => $request->input('version'),
                'file_path' => $filePath,
                'uploaded_by' => $request->user()?->id,
                'uploaded_date' => Carbon::now(),
                'change_notes' => $request->input('remarks', 'Initial version release'),
            ]);

            return $document;
        });

        app(NotificationService::class)->notifyActiveEmployees(
            event: NotificationType::DocumentPolicyPublished,
            module: NotificationModule::Document,
            title: 'New HR Policy Published',
            body: "New policy available: {$document->document_title} (v{$document->current_version}).",
            entityId: (int) $document->id,
            route: '/hr-policies',
            excludeUserId: $request->user()?->id,
            actorName: $request->user()?->name,
        );

        return back()->with('toast', ['type' => 'success', 'message' => 'Policy document uploaded successfully.']);
    }

    public function destroy(Request $request, EmployeeDocument $employeeDocument): RedirectResponse
    {
        $employeeDocument->loadMissing('documentType.category');

        if ($employeeDocument->documentType?->category?->short_code !== 'hr_docs') {
            abort(404);
        }

        DB::transaction(function () use ($request, $employeeDocument): void {
            $employeeDocument->update(['status' => 'cancelled']);

            EmployeeDocumentHistory::query()->create([
                'employee_document_id' => $employeeDocument->id,
                'action_type' => 'cancelled',
                'remarks' => 'Policy document cancelled by HR',
                'done_by' => $request->user()?->id,
                'action_on' => Carbon::now(),
            ]);
        });

        return back()->with('toast', ['type' => 'success', 'message' => 'Policy document cancelled successfully.']);
    }
}
