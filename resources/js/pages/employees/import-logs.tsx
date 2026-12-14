import { Head, Link, router } from '@inertiajs/react';
import { useState } from 'react';
import Heading from '@/components/heading';
import SearchInput from '@/components/search-input';
import { Button } from '@/components/ui/button';
import { formatDateTime } from '@/lib/date-format';
import { create as importCreate, logs } from '@/routes/employees/import';
import { download } from '@/routes/employees/import/logs';

type ImportBatch = {
    batch_id: string;
    batch_label: string;
    status: string;
    file_name: string | null;
    actor_name: string | null;
    started_at: string;
    completed_at: string | null;
    summary: Record<string, number>;
    record_count: number;
    error_count: number;
};

function formatStatus(status: string): string {
    return status.replaceAll('_', ' ');
}

export default function EmployeeImportLogs({
    filters,
    batches,
}: {
    filters: { search: string };
    batches: ImportBatch[];
}) {
    const [search, setSearch] = useState(filters.search);

    return (
        <>
            <Head title="Employee import history" />

            <div className="mx-auto flex w-full max-w-4xl flex-col gap-6 p-6 md:p-8">
                <div className="flex flex-col items-start justify-between gap-4 sm:flex-row sm:items-center">
                    <Heading
                        title="Employee import history"
                        description="Download a private JSON batch log containing row outcomes, errors, and changed-field values."
                    />
                    <Button variant="outline" asChild>
                        <Link href={importCreate.url()}>
                            Back to import
                        </Link>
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

                    {batches.length === 0 ? (
                        <p className="text-sm text-muted-foreground">
                            No import log files found.
                        </p>
                    ) : (
                        <ul className="divide-y border-y text-sm">
                            {batches.map((batch) => (
                                <li
                                    className="flex flex-col gap-3 py-4 sm:flex-row sm:items-center sm:justify-between"
                                    key={batch.batch_id}
                                >
                                    <div className="space-y-1">
                                        <div className="flex flex-wrap items-center gap-2">
                                            <span className="rounded bg-muted px-2 py-0.5 text-xs font-medium capitalize">
                                                {formatStatus(batch.status)}
                                            </span>
                                            <span className="font-medium">
                                                {batch.file_name ??
                                                    'Employee import'}
                                            </span>
                                        </div>
                                        <p className="text-muted-foreground">
                                            Batch {batch.batch_label}
                                            {' · '}
                                            by {batch.actor_name ?? 'Unknown'}
                                            {' · '}
                                            {formatDateTime(batch.started_at)}
                                        </p>
                                        <p className="text-muted-foreground">
                                            {batch.summary.created ?? 0} created
                                            {' · '}
                                            {batch.summary.updated ?? 0} updated
                                            {' · '}
                                            {batch.error_count} errors
                                            {' · '}
                                            {batch.summary.warning_count ?? 0}{' '}
                                            warnings
                                        </p>
                                    </div>
                                    <Button variant="outline" asChild>
                                        <a
                                            href={download.url({
                                                batch: batch.batch_id,
                                            })}
                                        >
                                            Download JSON log
                                        </a>
                                    </Button>
                                </li>
                            ))}
                        </ul>
                    )}
                </section>
            </div>
        </>
    );
}
