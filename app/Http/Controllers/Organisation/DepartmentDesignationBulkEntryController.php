<?php

namespace App\Http\Controllers\Organisation;

use App\Http\Controllers\Controller;
use App\Models\Designation;
use App\Models\SalesCrm\Department;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class DepartmentDesignationBulkEntryController extends Controller
{
    public function create(): Response
    {
        return Inertia::render('departments/bulk-entry');
    }

    public function storeDepartments(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'rows' => ['required', 'array', 'min:1', 'max:100'],
            'rows.*.name' => ['required', 'string', 'max:255'],
            'rows.*.code' => ['nullable', 'string', 'max:50'],
        ]);

        $rows = collect($validated['rows'])->map(fn (array $row): array => [
            'name' => trim($row['name']),
            'code' => isset($row['code']) && trim($row['code']) !== ''
                ? strtoupper(trim($row['code']))
                : null,
        ]);

        $result = Department::query()->getConnection()->transaction(function () use ($rows): array {
            $existingNames = Department::query()
                ->pluck('name')
                ->map(fn (string $name): string => mb_strtolower(trim($name)))
                ->flip();
            $seenNames = [];
            $created = 0;
            $skipped = 0;

            foreach ($rows as $row) {
                $normalizedName = mb_strtolower($row['name']);

                if ($normalizedName === '' || $existingNames->has($normalizedName) || isset($seenNames[$normalizedName])) {
                    $skipped++;

                    continue;
                }

                Department::query()->create([
                    'name' => $row['name'],
                    'code' => $row['code'],
                    'status' => 1,
                ]);
                $seenNames[$normalizedName] = true;
                $created++;
            }

            return ['created' => $created, 'skipped' => $skipped];
        });

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => __('Departments added: :created. Existing or duplicate rows skipped: :skipped.', $result),
        ]);

        return to_route('organisation.catalog.bulk-entry');
    }

    public function storeDesignations(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'rows' => ['required', 'array', 'min:1', 'max:500'],
            'rows.*.department' => ['required', 'string', 'max:255'],
            'rows.*.title' => ['required', 'string', 'max:255'],
            'rows.*.shortcode' => ['required', 'string', 'max:50'],
        ]);

        $rows = collect($validated['rows'])->map(fn (array $row): array => [
            'department' => trim($row['department']),
            'title' => trim($row['title']),
            'shortcode' => strtoupper(trim($row['shortcode'])),
        ]);
        $departments = Department::query()
            ->where('status', 1)
            ->get(['id', 'name'])
            ->groupBy(fn (Department $department): string => mb_strtolower(trim($department->name)));
        $departmentIds = $this->resolveDepartmentIds($rows, $departments);

        $result = Designation::query()->getConnection()->transaction(function () use ($rows, $departmentIds): array {
            $existingTitles = Designation::query()
                ->get(['department_id', 'title'])
                ->mapWithKeys(fn (Designation $designation): array => [
                    $this->designationKey($designation->department_id, $designation->title) => true,
                ]);
            $seenTitles = [];
            $created = 0;
            $skipped = 0;

            foreach ($rows as $index => $row) {
                $departmentId = $departmentIds[$index];
                $key = $this->designationKey($departmentId, $row['title']);

                if ($existingTitles->has($key) || isset($seenTitles[$key])) {
                    $skipped++;

                    continue;
                }

                Designation::query()->create([
                    'department_id' => $departmentId,
                    'title' => $row['title'],
                    'shortcode' => $row['shortcode'],
                    'status' => 1,
                ]);
                $seenTitles[$key] = true;
                $created++;
            }

            return ['created' => $created, 'skipped' => $skipped];
        });

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => __('Designations added: :created. Existing or duplicate rows skipped: :skipped.', $result),
        ]);

        return to_route('organisation.catalog.bulk-entry');
    }

    /**
     * @param  Collection<int, array{department: string, title: string, shortcode: string}>  $rows
     * @param  Collection<string, Collection<int, Department>>  $departments
     * @return array<int, int>
     */
    private function resolveDepartmentIds(Collection $rows, Collection $departments): array
    {
        $ids = [];
        $errors = [];

        foreach ($rows as $index => $row) {
            $matches = $departments->get(mb_strtolower($row['department']), collect());

            if ($matches->count() !== 1) {
                $errors["rows.{$index}.department"] = $matches->isEmpty()
                    ? __('No active department named ":name" exists.', ['name' => $row['department']])
                    : __('The department name ":name" is ambiguous; resolve duplicate department names first.', ['name' => $row['department']]);

                continue;
            }

            $ids[$index] = $matches->first()->id;
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return $ids;
    }

    private function designationKey(int $departmentId, string $title): string
    {
        return $departmentId.':'.mb_strtolower(trim($title));
    }
}
