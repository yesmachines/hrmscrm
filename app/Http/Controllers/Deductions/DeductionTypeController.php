<?php

namespace App\Http\Controllers\Deductions;

use App\Http\Controllers\Controller;
use App\Http\Requests\Deductions\StoreDeductionTypeRequest;
use App\Http\Requests\Deductions\UpdateDeductionTypeRequest;
use App\Models\DeductionType;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class DeductionTypeController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index(Request $request): Response
    {
        //
        $validated = $request->validate([
            'per_page' => ['nullable', 'integer', 'in:10,25,50'],
        ]);
        $search = trim((string) $request->input('search', ''));

        $categories = DeductionType::query()
            ->withCount('deductions')
            ->when($search !== '', function ($query) use ($search): void {
                $query->where(function ($q) use ($search): void {
                    $q->where('deduction_name', 'like', "%{$search}%")
                        ->orWhere('short_code', 'like', "%{$search}%")
                        ->orWhere('details', 'like', "%{$search}%");
                });
            })
            ->orderBy('deduction_name')
            ->paginate((int) ($validated['per_page'] ?? 10))
            ->withQueryString();

        return Inertia::render('deductions/deduction-types', [
            'categories' => $categories,
            'filters' => ['search' => $search],
        ]);
    }

    /**
     * Show the form for creating a new resource.
     */
    public function store(StoreDeductionTypeRequest $request): RedirectResponse
    {
        DeductionType::create($request->validated());

        return to_route('deduction-types.index');
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(UpdateDeductionTypeRequest $request, DeductionType $deduction_type): RedirectResponse
    {
        $deduction_type->update($request->validated());

        return to_route('deduction-types.index');
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(DeductionType $deduction_type): RedirectResponse
    {
        $deduction_type->delete();

        return to_route('deduction-types.index');
    }

    public function updateStatus(Request $request, DeductionType $deduction_type): RedirectResponse
    {
        $validated = $request->validate([
            'status' => ['required', 'integer', 'in:0,1'],
        ]);

        $deduction_type->update($validated);

        return to_route('deduction-types.index');
    }
}
