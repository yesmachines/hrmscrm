<?php

namespace App\Http\Controllers\Documents;

use App\Http\Controllers\Controller;
use App\Http\Requests\Documents\StoreDocumentTemplateRequest;
use App\Http\Requests\Documents\UpdateDocumentTemplateRequest;
use App\Models\DocumentTemplate;
use App\Models\DocumentType;
use App\Models\Organisation;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class DocumentTemplateController extends Controller
{
    public function index(Request $request): Response
    {
        $search = trim((string) $request->input('search', ''));

        $templates = DocumentTemplate::query()
            ->with(['documentType:id,document_name,document_code', 'organisation:id,org_name,short_name'])
            ->when($search !== '', function ($query) use ($search): void {
                $query->where(function ($q) use ($search): void {
                    $q->where('template_name', 'like', "%{$search}%")
                        ->orWhere('template_code', 'like', "%{$search}%")
                        ->orWhereHas('documentType', function ($typeQuery) use ($search): void {
                            $typeQuery->where('document_name', 'like', "%{$search}%")
                                ->orWhere('document_code', 'like', "%{$search}%");
                        });
                });
            })
            ->orderByDesc('id')
            ->paginate(10)
            ->withQueryString()
            ->through(fn (DocumentTemplate $template): array => $this->payload($template));

        return Inertia::render('document-templates/index', [
            'templates' => $templates,
            'filters' => ['search' => $search],
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('document-templates/create', [
            'documentTypes' => $this->documentTypes(),
            'organisations' => $this->organisations(),
        ]);
    }

    public function store(StoreDocumentTemplateRequest $request): RedirectResponse
    {
        $template = DocumentTemplate::query()->create($request->payload());

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => __('Document template created.'),
        ]);

        return to_route('document-templates.show', $template);
    }

    public function show(DocumentTemplate $document_template): Response
    {
        $document_template->load(['documentType:id,document_name,document_code', 'organisation:id,org_name,short_name']);

        return Inertia::render('document-templates/show', [
            'template' => $this->payload($document_template),
            'companyLogoUrl' => asset('yes_machinery_logo.png'),
        ]);
    }

    public function edit(DocumentTemplate $document_template): Response
    {
        $document_template->load(['documentType:id,document_name,document_code', 'organisation:id,org_name,short_name']);

        return Inertia::render('document-templates/edit', [
            'template' => $this->payload($document_template),
            'documentTypes' => $this->documentTypes(),
            'organisations' => $this->organisations(),
        ]);
    }

    public function update(
        UpdateDocumentTemplateRequest $request,
        DocumentTemplate $document_template,
    ): RedirectResponse {
        $document_template->update($request->payload());

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => __('Document template updated.'),
        ]);

        return to_route('document-templates.show', $document_template);
    }

    public function destroy(DocumentTemplate $document_template): RedirectResponse
    {
        $document_template->delete();

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => __('Document template deleted.'),
        ]);

        return to_route('document-templates.index');
    }

    public function updateStatus(Request $request, DocumentTemplate $document_template): RedirectResponse
    {
        $validated = $request->validate(['status' => 'required|in:0,1']);
        $document_template->update(['status' => (int) $validated['status']]);

        return back();
    }

    /**
     * @return list<array{id: int, name: string, code: string}>
     */
    private function documentTypes(): array
    {
        return DocumentType::query()
            ->orderBy('document_name')
            ->get(['id', 'document_name', 'document_code'])
            ->map(fn (DocumentType $type): array => [
                'id' => $type->id,
                'name' => $type->document_name,
                'code' => $type->document_code,
            ])
            ->all();
    }

    /**
     * @return list<array{id: int, name: string, short_name: string}>
     */
    private function organisations(): array
    {
        return Organisation::query()
            ->where('status', 1)
            ->orderBy('org_name')
            ->get(['id', 'org_name', 'short_name'])
            ->map(fn (Organisation $org): array => [
                'id' => $org->id,
                'name' => $org->org_name,
                'short_name' => $org->short_name,
            ])
            ->all();
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(DocumentTemplate $template): array
    {
        return [
            'id' => $template->id,
            'document_type_id' => $template->document_type_id,
            'organisation_id' => $template->organisation_id,
            'template_name' => $template->template_name,
            'template_code' => $template->template_code,
            'status' => $template->status,
            'document_type' => $template->documentType
                ? [
                    'id' => $template->documentType->id,
                    'name' => $template->documentType->document_name,
                    'code' => $template->documentType->document_code,
                ]
                : null,
            'organisation' => $template->organisation
                ? [
                    'id' => $template->organisation->id,
                    'name' => $template->organisation->org_name,
                    'short_name' => $template->organisation->short_name,
                ]
                : null,
        ];
    }
}
