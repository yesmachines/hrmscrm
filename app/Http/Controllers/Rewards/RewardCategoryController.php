<?php

namespace App\Http\Controllers\Rewards;

use App\Http\Controllers\Controller;
use App\Models\RewardCategory;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class RewardCategoryController extends Controller
{
    /**
     * Display a listing of reward categories.
     */
    public function index(Request $request): Response
    {
        $validated = $request->validate([
            'per_page' => ['nullable', 'integer', 'in:10,25,50'],
        ]);
        $search = trim((string) $request->input('search', ''));

        $categories = RewardCategory::query()
            ->withCount('rewards')
            ->when($search !== '', function ($query) use ($search): void {
                $query->where(function ($q) use ($search): void {
                    $q->where('reward_name', 'like', "%{$search}%")
                        ->orWhere('short_code', 'like', "%{$search}%")
                        ->orWhere('details', 'like', "%{$search}%");
                });
            })
            ->orderBy('reward_name')
            ->paginate((int) ($validated['per_page'] ?? 10))
            ->withQueryString();

        return Inertia::render('rewards/categories', [
            'categories' => $categories,
            'filters' => ['search' => $search],
        ]);
    }

    /**
     * Store a newly created category.
     */
    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'reward_name' => ['required', 'string', 'max:255'],
            'short_code' => ['required', 'string', 'max:50', 'unique:reward_categories,short_code'],
            'status' => ['required', Rule::in([0, 1])],
            'details' => ['nullable', 'string'],
        ]);

        $validated['short_code'] = strtoupper(trim($validated['short_code']));

        RewardCategory::query()->create($validated);

        return redirect()->route('reward-categories.index')
            ->with('success', 'Reward category created successfully.');
    }

    /**
     * Update the specified category.
     */
    public function update(Request $request, RewardCategory $rewardCategory): RedirectResponse
    {
        $validated = $request->validate([
            'reward_name' => ['required', 'string', 'max:255'],
            'short_code' => ['required', 'string', 'max:50', Rule::unique('reward_categories', 'short_code')->ignore($rewardCategory->id)],
            'status' => ['required', Rule::in([0, 1])],
            'details' => ['nullable', 'string'],
        ]);

        $validated['short_code'] = strtoupper(trim($validated['short_code']));

        $rewardCategory->update($validated);

        return redirect()->route('reward-categories.index')
            ->with('success', 'Reward category updated successfully.');
    }

    public function updateStatus(Request $request, RewardCategory $rewardCategory): RedirectResponse
    {
        $validated = $request->validate([
            'status' => ['required', Rule::in([0, 1])],
        ]);

        $rewardCategory->update(['status' => (int) $validated['status']]);

        return back();
    }

    /**
     * Remove the specified category.
     */
    public function destroy(RewardCategory $rewardCategory): RedirectResponse
    {
        if ($rewardCategory->rewards()->exists()) {
            return back()->with('error', 'Cannot delete a reward category that has existing claims attached.');
        }

        $rewardCategory->delete();

        return redirect()->route('reward-categories.index')
            ->with('success', 'Reward category deleted successfully.');
    }
}
