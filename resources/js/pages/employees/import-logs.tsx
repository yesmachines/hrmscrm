import { Head, Link, router } from '@inertiajs/react';
import { useState } from 'react';
import { create as importCreate } from '@/actions/App/Http/Controllers/Employees/EmployeeProfileImportController';
import Heading from '@/components/heading';
import Pagination from '@/components/pagination';
import type { PaginationLink } from '@/components/pagination';
import SearchInput from '@/components/search-input';
import { Button } from '@/components/ui/button';
import { formatDateTime } from '@/lib/date-format';
import { logs } from '@/routes/employees/import';

type Change = { old: unknown; new: unknown };

type ImportLog = {
    id: number;
    emp_num: string;
    employee_name: string | null;
    action: 'created' | 'updated';
    actor_name: string | null;
    changes: Record<string, Change>;
    created_at: string;
};

type PaginatedLogs = {
    data: ImportLog[];
    links: PaginationLink[];
};

function formatValue(value: unknown): string {
    if (value === null || value === undefined || value === '') {
        return '—';
    }

    return String(value);
}

const actionLabels: Record<string, string> = {
    created: 'Created',
    updated: 'Updated',
};

export default function EmployeeImportLogs({
    filters,
    logs: importLogs,
}: {
    filters: { search: string };
    logs: PaginatedLogs;
}) {
    const [search, setSearch] = useState(filters.search);

    return (
        <>
            <Head title="Employee import history" />

            <div className="mx-auto flex w-full max-w-4xl flex-col gap-6 p-6 md:p-8">
                <div className="flex flex-col items-start justify-between gap-4 sm:flex-row sm:items-center">
                    <Heading
                        title="Employee import history"
                        description="Every employee created or updated through the profile import, with the exact fields that changed."
                    />
                    <Button variant="outline" asChild>
                        <Link href={importCreate.url()}>Back to import</Link>
                    </Button>
                </div>

                <section className="space-y-4 rounded-xl border border-border p-6">
                    <SearchInput
                        value={search}
                        onChange={setSearch}
                        onSearch={(value) => {
                            router.get(
                                logs.url(),
                                value ? { search: value } : {},
                                { preserveState: true, replace: true },
                            );
                        }}
                        placeholder="Search by employee number or name..."
                        className="relative w-full sm:w-80"
                    />

                    {importLogs.data.length === 0 ? (
                        <p className="text-sm text-muted-foreground">
                            No import activity found.
                        </p>
                    ) : (
                        <ul className="divide-y border-y text-sm">
                            {importLogs.data.map((entry) => (
                                <li className="space-y-2 py-3" key={entry.id}>
                                    <div className="flex flex-wrap items-center gap-x-3 gap-y-1">
                                        <span
                                            className={`inline-block rounded px-1.5 py-0.5 text-xs font-medium ${
                                                entry.action === 'updated'
                                                    ? 'bg-amber-100 text-amber-800 dark:bg-amber-900 dark:text-amber-200'
                                                    : 'bg-emerald-100 text-emerald-800 dark:bg-emerald-900 dark:text-emerald-200'
                                            }`}
                                        >
                                            {actionLabels[entry.action] ??
                                                entry.action}
                                        </span>
                                        <span className="font-medium">
                                            {entry.employee_name ??
                                                'Unknown employee'}{' '}
                                            ({entry.emp_num})
                                        </span>
                                        <span className="text-muted-foreground">
                                            by{' '}
                                            {entry.actor_name ?? 'Unknown'}
                                        </span>
                                        <time
                                            className="text-muted-foreground"
                                            dateTime={entry.created_at}
                                        >
                                            {formatDateTime(entry.created_at)}
                                        </time>
                                    </div>
                                    {Object.keys(entry.changes).length > 0 && (
                                        <table className="w-full max-w-xl text-left text-xs">
                                            <thead>
                                                <tr className="text-muted-foreground">
                                                    <th className="pr-3">
                                                        Field
                                                    </th>
                                                    <th className="pr-3">
                                                        Before
                                                    </th>
                                                    <th>After</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                {Object.entries(
                                                    entry.changes,
                                                ).map(([field, change]) => (
                                                    <tr key={field}>
                                                        <td className="pr-3 font-medium">
                                                            {field}
                                                        </td>
                                                        <td className="pr-3">
                                                            {formatValue(
                                                                change.old,
                                                            )}
                                                        </td>
                                                        <td>
                                                            {formatValue(
                                                                change.new,
                                                            )}
                                                        </td>
                                                    </tr>
                                                ))}
                                            </tbody>
                                        </table>
                                    )}
                                </li>
                            ))}
                        </ul>
                    )}
                    <Pagination links={importLogs.links} />
                </section>
            </div>
        </>
    );
}
