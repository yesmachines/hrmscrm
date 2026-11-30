<?php

namespace App\Http\Controllers\Organisation;

use App\Actions\StoreOrganisationLogo;
use App\Http\Controllers\Controller;
use App\Http\Requests\Organisation\StoreOrganisationRequest;
use App\Http\Requests\Organisation\UpdateOrganisationRequest;
use App\Models\Organisation;
use App\Support\SalesCrmRoles;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class OrganisationController extends Controller
{
    public function __construct(
        private StoreOrganisationLogo $storeOrganisationLogo,
    ) {}

    public function index(Request $request): Response
    {
        $search = trim((string) $request->input('search', ''));

        $organisations = Organisation::query()
            ->when($search !== '', function ($query) use ($search): void {
                $query->where(function ($q) use ($search): void {
                    $q->where('org_name', 'like', "%{$search}%")
                        ->orWhere('short_name', 'like', "%{$search}%");
                });
            })
            ->orderByDesc('id')
            ->paginate(10)
            ->withQueryString()
            ->through(fn (Organisation $organisation): array => $this->organisationPayload($organisation));

        return Inertia::render('organisations/index', [
            'organisations' => $organisations,
            'canDelete' => $this->canDeleteOrganisations(),
            'filters' => ['search' => $search],
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('organisations/create');
    }

    public function store(StoreOrganisationRequest $request): RedirectResponse
    {
        $payload = $request->organisationPayload();

        if ($request->hasFile('logo')) {
            $payload['logo'] = $this->storeOrganisationLogo->handle($request->file('logo'));
        }

        $organisation = Organisation::query()->create($payload);

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => __('Organisation created.'),
        ]);

        return to_route('organisations.index');
    }

    public function show(Organisation $organisation): Response
    {
        return Inertia::render('organisations/show', [
            'organisation' => $this->organisationPayload($organisation),
            'canDelete' => $this->canDeleteOrganisations(),
        ]);
    }

    public function edit(Organisation $organisation): Response
    {
        return Inertia::render('organisations/edit', [
            'organisation' => $this->organisationPayload($organisation),
        ]);
    }

    public function update(
        UpdateOrganisationRequest $request,
        Organisation $organisation,
    ): RedirectResponse {
        $payload = $request->organisationPayload();

        if ($request->hasFile('logo')) {
            $this->storeOrganisationLogo->delete($organisation->logo);
            $payload['logo'] = $this->storeOrganisationLogo->handle($request->file('logo'));
        }

        $organisation->update($payload);

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => __('Organisation updated.'),
        ]);

        return to_route('organisations.show', $organisation);
    }

    public function destroy(Organisation $organisation): RedirectResponse
    {
        abort_unless($this->canDeleteOrganisations(), 403);

        if ($organisation->officeLocations()->exists()) {
            Inertia::flash('toast', [
                'type' => 'error',
                'message' => __('Cannot delete an organisation that has office locations.'),
            ]);

            return back();
        }

        $organisation->delete();

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => __('Organisation deleted.'),
        ]);

        return to_route('organisations.index');
    }

    public function updateStatus(Request $request, Organisation $organisation): RedirectResponse
    {
        $validated = $request->validate(['status' => 'required|in:0,1']);
        $organisation->update(['status' => (int) $validated['status']]);

        return back();
    }

    private function canDeleteOrganisations(): bool
    {
        $user = request()->user();

        return $user !== null
            && SalesCrmRoles::userHasAnyRole(
                (int) $user->getAuthIdentifier(),
                ['admin', 'superadmin'],
            );
    }

    /**
     * @return array<string, mixed>
     */
    private function organisationPayload(Organisation $organisation): array
    {
        return [
            'id' => $organisation->id,
            'org_name' => $organisation->org_name,
            'short_name' => $organisation->short_name,
            'logo' => $this->storeOrganisationLogo->url($organisation->logo),
            'status' => $organisation->status,
        ];
    }
}
