import { Head, Link, router } from '@inertiajs/react';
import { MonthPicker } from '@/components/month-picker';
import Pagination from '@/components/pagination';
import type { PaginationLink } from '@/components/pagination';
import { SalaryNavigation } from '@/components/salary-list';
import { formatDateTime } from '@/lib/date-format';
import { dashboard } from '@/routes';
import { changes, employeeHistory, index as salariesIndex } from '@/routes/salaries';

interface Props {
    month: string;
    histories: {
        data: {
            id: number;
            employee_id: string;
            employee?: { user?: { name: string } | null } | null;
            actor_name: string | null;
            action: string;
            created_at: string;
        }[];
        links: PaginationLink[];
        per_page?: number;
        total?: number;
    };
}

const actionLabels: Record<string, string> = {
    created: 'Added',
    updated: 'Edited',
    deleted: 'Removed',
    copied: 'Copied',
    imported: 'Imported',
};

export default function SalaryChanges({ month, histories }: Props) {
    return (
        <div className="space-y-6 p-4 md:p-8">
            <Head title="Salary changes" />
            <header>
                <h1 className="text-2xl font-semibold">Salary changes</h1>
                <p className="mt-1 text-sm text-muted-foreground">
                    See who changed salaries for the selected month and when.
                </p>
            </header>
            <SalaryNavigation current="changes" month={month} />
            <section className="space-y-4 rounded-lg border bg-card p-4 sm:p-6">
                <div className="grid w-fit gap-1 text-sm">
                    <label htmlFor="salary-changes-month">Salary month</label>
                    <MonthPicker
                        id="salary-changes-month"
                        onChange={(nextMonth) => {
                            if (nextMonth) {
                                router.get(
                                    changes.url({
                                        query: { month: nextMonth },
                                    }),
                                );
                            }
                        }}
                        value={month}
                    />
                </div>
                {histories.data.length === 0 ? (
                    <p className="text-sm text-muted-foreground">
                        No salary changes found.
                    </p>
                ) : (
                    <ul className="divide-y border-y text-sm">
                        {histories.data.map((entry) => {
                            const actor = `${actionLabels[entry.action] ?? entry.action} by ${entry.actor_name ?? 'Unknown'}`;
                            const time = (
                                <time
                                    className="text-muted-foreground"
                                    dateTime={entry.created_at}
                                >
                                    {formatDateTime(entry.created_at)}
                                </time>
                            );

                            return (
                                <li className="py-3" key={entry.id}>
                                    {entry.action === 'imported' ? (
                                        <details>
                                            <summary className="cursor-pointer space-x-2">
                                                <span className="font-medium">
                                                    {actor}
                                                </span>
                                                {time}
                                                <span className="text-primary">
                                                    View employee
                                                </span>
                                            </summary>
                                            <Link
                                                className="mt-2 inline-block text-primary underline"
                                                href={employeeHistory.url({
                                                    query: {
                                                        month,
                                                        employee:
                                                            entry.employee_id,
                                                    },
                                                })}
                                            >
                                                {entry.employee?.user?.name
                                                    ? `${entry.employee.user.name} (${entry.employee_id})`
                                                    : entry.employee_id}
                                            </Link>
                                        </details>
                                    ) : (
                                        <div className="flex flex-wrap gap-x-3 gap-y-1">
                                            <span className="font-medium">
                                                {actor}
                                            </span>
                                            {time}
                                        </div>
                                    )}
                                </li>
                            );
                        })}
                    </ul>
                )}
                <nav
                    aria-label="Salary changes pagination"
                    className="mt-4 flex flex-wrap items-center justify-between gap-3"
                >
                    {typeof histories.total === 'number' && (
                        <span className="text-sm text-muted-foreground">
                            {histories.total} record
                            {histories.total === 1 ? '' : 's'}
                        </span>
                    )}
                    <Pagination
                        links={histories.links}
                        perPage={histories.per_page}
                        onPerPageChange={(per_page) =>
                            router.get(
                                changes.url({
                                    query: { month, per_page },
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

SalaryChanges.layout = {
    breadcrumbs: [
        { title: 'Dashboard', href: dashboard() },
        { title: 'Salaries', href: salariesIndex.url() },
        { title: 'Audit log', href: changes.url() },
    ],
};
