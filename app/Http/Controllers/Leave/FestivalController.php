<?php

namespace App\Http\Controllers\Leave;

use App\Http\Controllers\Controller;
use App\Http\Requests\Leave\StoreFestivalRequest;
use App\Http\Requests\Leave\UpdateFestivalRequest;
use App\Models\Festival;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class FestivalController extends Controller
{
    public function index(Request $request): Response
    {
        $search = trim($request->string('search')->toString());
        $status = $request->string('status')->toString();

        $festivals = Festival::query()
            ->when($search !== '', function ($query) use ($search): void {
                $query->where(function ($sub) use ($search): void {
                    $sub->where('name', 'like', "%{$search}%")
                        ->orWhere('religion', 'like', "%{$search}%");
                });
            })
            ->when($status !== '', fn ($query) => $query->where('is_active', (bool) (int) $status))
            ->orderByDesc('id')
            ->paginate(10)
            ->withQueryString()
            ->through(fn (Festival $festival): array => $this->payload($festival));

        return Inertia::render('festivals/index', [
            'festivals' => $festivals,
            'filters' => [
                'search' => $search,
                'status' => $status,
            ],
        ]);
    }

    public function create(): Response
    {
        $countries = DB::connection('salescrm')
            ->table('countries')
            ->where('status', 1)
            ->select('id', 'name')
            ->orderBy('name')
            ->get();

        return Inertia::render('festivals/create', [
            'countries' => $countries,
            'religionOptions' => $this->religionOptions(),
        ]);
    }

    public function store(StoreFestivalRequest $request): RedirectResponse
    {
        $payload = $request->payload();
        $countries = $payload['countries'] ?? [];
        unset($payload['countries']);

        $festival = Festival::query()->create($payload);

        if (! empty($countries)) {
            $insertData = array_map(fn ($countryId) => [
                'festival_id' => $festival->id,
                'country_id' => (int) $countryId,
                'created_at' => now(),
                'updated_at' => now(),
            ], $countries);
            DB::table('festival_nationality')->insert($insertData);
        }

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => __('Festival created.'),
        ]);

        return to_route('festivals.index');
    }

    public function edit(Festival $festival): Response
    {
        $countries = DB::connection('salescrm')
            ->table('countries')
            ->where('status', 1)
            ->select('id', 'name')
            ->orderBy('name')
            ->get();

        return Inertia::render('festivals/edit', [
            'festival' => $this->payload($festival),
            'countries' => $countries,
            'religionOptions' => $this->religionOptions($festival->religion),
        ]);
    }

    public function update(
        UpdateFestivalRequest $request,
        Festival $festival,
    ): RedirectResponse {
        $payload = $request->payload();
        $countries = $payload['countries'] ?? [];
        unset($payload['countries']);

        $festival->update($payload);

        DB::table('festival_nationality')->where('festival_id', $festival->id)->delete();
        if (! empty($countries)) {
            $insertData = array_map(fn ($countryId) => [
                'festival_id' => $festival->id,
                'country_id' => (int) $countryId,
                'created_at' => now(),
                'updated_at' => now(),
            ], $countries);
            DB::table('festival_nationality')->insert($insertData);
        }

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => __('Festival updated.'),
        ]);

        return to_route('festivals.index');
    }

    public function destroy(Festival $festival): RedirectResponse
    {
        $festival->delete();

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => __('Festival deleted.'),
        ]);

        return to_route('festivals.index');
    }

    public function updateStatus(Request $request, Festival $festival): RedirectResponse
    {
        $validated = $request->validate(['status' => 'required|in:0,1']);
        $festival->update(['is_active' => (int) $validated['status']]);

        return back();
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(Festival $festival): array
    {
        $countries = DB::table('festival_nationality')
            ->where('festival_id', $festival->id)
            ->pluck('country_id')
            ->toArray();

        return [
            'id' => $festival->id,
            'name' => $festival->name,
            'type' => $festival->type,
            'religion' => $festival->religion,
            'shortcode' => $festival->shortcode,
            'is_active' => (int) $festival->is_active,
            'start_date' => $festival->start_date?->format('Y-m-d'),
            'end_date' => $festival->end_date?->format('Y-m-d'),
            'countries' => $countries,
        ];
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    private function religionOptions(?string $currentReligion = null): array
    {
        $religions = config('params.leave_type.religion_options', []);

        if (
            $currentReligion !== null
            && $currentReligion !== ''
            && ! in_array($currentReligion, $religions, true)
        ) {
            $religions[] = $currentReligion;
        }

        return array_map(
            fn (string $religion): array => ['value' => $religion, 'label' => $religion],
            $religions,
        );
    }
}
