import { Head, Link, router } from '@inertiajs/react';
import { useState } from 'react';
import { MonthPicker } from '@/components/month-picker';
import Pagination from '@/components/pagination';
import type { PaginationLink } from '@/components/pagination';
import { SalaryNavigation, money } from '@/components/salary-list';
import type { Salary } from '@/components/salary-list';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { dashboard } from '@/routes';
import { index as salariesIndex, pending } from '@/routes/salaries';
import { activate as activateDrafts } from '@/routes/salaries/drafts';
import { activate as activateImportBatch } from '@/routes/salaries/import-batches';

interface SalaryDraft extends Salary {
    employee?: { user?: { name: string } | null } | null;
}

interface Props {
    month: string | null;
    salaries: {
        data: SalaryDraft[];
        links: PaginationLink[];
        current_page: number;
        last_page: number;
        per_page?: number;
        total: number;
    };
    batchCounts: Record<string, number>;
    canApprove: boolean;
    errors?: Record<string, string>;
}

export default function PendingSalaryDrafts(props: Props) {
    return (
        <PendingPage
            key={`${props.month ?? 'all'}:${props.salaries.current_page}:${props.salaries.per_page ?? 50}`}
            {...props}
        />
    );
}

function PendingPage({
    month,
    salaries,
    batchCounts,
    canApprove,
    errors,
}: Props) {
    const [filterMonth, setFilterMonth] = useState(month ?? '');
    const [selectedIds, setSelectedIds] = useState<number[]>([]);
    const [processing, setProcessing] = useState(false);
    const batchIds = [
        ...new Set(
            salaries.data
                .map(({ import_batch_id }) => import_batch_id)
                .filter((id): id is string => Boolean(id)),
        ),
    ];
    const selectedAll =
        salaries.data.length > 0 &&
        salaries.data.every(({ id }) => selectedIds.includes(id));

    const activateSelected = () => {
        router.post(
            activateDrafts.url(),
            { ids: selectedIds },
            {
                preserveScroll: true,
                onStart: () => setProcessing(true),
                onSuccess: () => setSelectedIds([]),
                onFinish: () => setProcessing(false),
            },
        );
    };

    const activateBatch = (batchId: string) => {
        const count = batchCounts[batchId] ?? 0;

        if (
            count > 0 &&
            window.confirm(
                `Activate all ${count} draft salaries in this import batch?`,
            )
        ) {
            router.post(
                activateImportBatch.url(batchId),
                {},
                {
                    preserveScroll: true,
                    onStart: () => setProcessing(true),
                    onFinish: () => setProcessing(false),
                },
            );
        }
    };

    return (
        <div className="space-y-6 p-4 md:p-8">
            <Head title="Pending salary drafts" />
            <header>
                <h1 className="text-2xl font-semibold">
                    Pending salary drafts
                </h1>
                <p className="mt-1 text-sm text-muted-foreground">
                    {canApprove
                        ? 'Review draft salaries and activate an import batch or selected records.'
                        : 'These salaries are drafts awaiting Finance/Admin approval.'}
                </p>
            </header>
            <SalaryNavigation current="pending" month={month ?? ''} />
            <section className="space-y-4 rounded-lg border bg-card p-4 sm:p-6">
                <div className="flex flex-wrap items-end gap-3">
                    <div className="grid gap-1 text-sm">
                        <label htmlFor="salary-pending-month">
                            Salary month
                        </label>
                        <MonthPicker
                            clearable
                            id="salary-pending-month"
                            onChange={(nextMonth) => {
                                setFilterMonth(nextMonth);
                                router.get(
                                    pending.url({
                                        query: { month: nextMonth || null },
                                    }),
                                    {},
                                    { preserveState: true, preserveScroll: true, replace: true },
                                );
                            }}
                            placeholder="All months"
                            value={filterMonth}
                        />
                    </div>
                    {filterMonth !== '' && (
                        <Button
                            onClick={() => {
                                setFilterMonth('');
                                router.get(pending.url(), {}, { preserveScroll: true });
                            }}
                            type="button"
                            variant="outline"
                        >
                            Reset Filters
                        </Button>
                    )}
                </div>

                {canApprove && batchIds.length > 0 && (
                    <div className="space-y-2 rounded-md border bg-muted/20 p-4">
                        <h2 className="font-medium">Imported batches</h2>
                        <div className="flex flex-wrap gap-2">
                            {batchIds.map((batchId) => (
                                <Button
                                    disabled={processing}
                                    key={batchId}
                                    onClick={() => activateBatch(batchId)}
                                    type="button"
                                    variant="outline"
                                >
                                    Activate batch {batchId.slice(0, 8)} (
                                    {batchCounts[batchId] ?? 0})
                                </Button>
                            ))}
                        </div>
                    </div>
                )}

                {canApprove && salaries.data.length > 0 && (
                    <div className="flex flex-wrap items-center justify-between gap-3">
                        <label className="flex items-center gap-2 text-sm">
                            <input
                                checked={selectedAll}
                                disabled={processing}
                                onChange={(event) =>
                                    setSelectedIds(
                                        event.target.checked
                                            ? salaries.data.map(({ id }) => id)
                                            : [],
                                    )
                                }
                                type="checkbox"
                            />
                            Select all on this page
                        </label>
                        <Button
                            disabled={processing || selectedIds.length === 0}
                            onClick={activateSelected}
                            type="button"
                        >
                            {processing
                                ? 'Activating...'
                                : `Activate selected (${selectedIds.length})`}
                        </Button>
                    </div>
                )}

                {errors?.ids && (
                    <p className="text-sm text-destructive" role="alert">
                        {errors.ids}
                    </p>
                )}

                <div className="overflow-x-auto">
                    <table className="w-full min-w-[950px] text-left text-sm">
                        <thead>
                            <tr className="border-b text-muted-foreground">
                                {canApprove && <th className="p-3">Select</th>}
                                <th className="p-3">Employee</th>
                                <th className="p-3">Month</th>
                                <th className="p-3">Gross</th>
                                <th className="p-3">Deduction type</th>
                                <th className="p-3">Deductions</th>
                                <th className="p-3">Net</th>
                                <th className="p-3">Status / source</th>
                            </tr>
                        </thead>
                        <tbody>
                            {salaries.data.map((salary) => (
                                <tr
                                    className="border-b last:border-0"
                                    key={salary.id}
                                >
                                    {canApprove && (
                                        <td className="p-3">
                                            <input
                                                checked={selectedIds.includes(
                                                    salary.id,
                                                )}
                                                disabled={processing}
                                                onChange={(event) =>
                                                    setSelectedIds((ids) =>
                                                        event.target.checked
                                                            ? [
                                                                  ...ids,
                                                                  salary.id,
                                                              ]
                                                            : ids.filter(
                                                                  (id) =>
                                                                      id !==
                                                                      salary.id,
                                                              ),
                                                    )
                                                }
                                                type="checkbox"
                                            />
                                        </td>
                                    )}
                                    <td className="p-3">
                                        <div className="font-medium">
                                            {salary.employee?.user?.name ??
                                                'Employee'}
                                        </div>
                                        <div className="text-xs text-muted-foreground">
                                            {salary.employee_id}
                                        </div>
                                    </td>
                                    <td className="p-3">
                                        {salary.salary_month.slice(0, 7)}
                                    </td>
                                    <td className="p-3">
                                        {money(
                                            salary.gross_salary,
                                            salary.currency,
                                        )}
                                    </td>
                                    <td className="p-3">
                                        {salary.deduction_type ?? '—'}
                                    </td>
                                    <td className="p-3">
                                        {money(
                                            salary.total_deductions,
                                            salary.currency,
                                        )}
                                    </td>
                                    <td className="p-3 font-medium">
                                        {money(
                                            salary.net_salary,
                                            salary.currency,
                                        )}
                                    </td>
                                    <td className="space-y-1 p-3">
                                        <Badge variant="secondary">Draft</Badge>
                                        <div className="text-xs text-muted-foreground">
                                            {salary.import_batch_id
                                                ? `Import ${salary.import_batch_id.slice(0, 8)}`
                                                : 'Manual entry'}
                                        </div>
                                    </td>
                                </tr>
                            ))}
                            {salaries.data.length === 0 && (
                                <tr>
                                    <td
                                        className="p-8 text-center text-muted-foreground"
                                        colSpan={canApprove ? 8 : 7}
                                    >
                                        No pending salary drafts.
                                    </td>
                                </tr>
                            )}
                        </tbody>
                    </table>
                </div>
                <nav
                    aria-label="Pending salary drafts pagination"
                    className="mt-4 flex flex-wrap items-center justify-between gap-3"
                >
                    <span className="text-sm text-muted-foreground">
                        {salaries.total} record{salaries.total === 1 ? '' : 's'}
                    </span>
                    <Pagination
                        links={salaries.links}
                        perPage={salaries.per_page}
                        onPerPageChange={(per_page) =>
                            router.get(
                                pending.url({
                                    query: {
                                        month: month || null,
                                        per_page,
                                    },
                                }),
                                {},
                                { preserveScroll: true },
                            )
                        }
                    />
                </nav>
            </section>
        </div>
    );
}

PendingSalaryDrafts.layout = {
    breadcrumbs: [
        { title: 'Dashboard', href: dashboard() },
        { title: 'Salaries', href: salariesIndex.url() },
        { title: 'Pending drafts', href: pending.url() },
    ],
};
