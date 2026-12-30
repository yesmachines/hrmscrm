import { Link } from '@inertiajs/react';
import EmployeeCombobox from '@/components/employee-combobox';
import Pagination from '@/components/pagination';
import type { PaginationLink } from '@/components/pagination';
import { Button } from '@/components/ui/button';
import {
    changes,
    comparison,
    employeeHistory,
    index,
    pending,
    records,
} from '@/routes/salaries';

export interface EmployeeOption {
    code: string;
    name: string | null;
    active: boolean;
}

export interface Salary {
    id: number;
    employee_id: string;
    gross_salary: string;
    net_salary: string;
    currency: string;
    salary_month: string;
    remark: string | null;
    remark_visible_to_employee: boolean;
    status: number;
    import_batch_id: string | null;
    created_at: string;
    employee?: { user?: { name: string } | null } | null;
}

export interface SalaryList {
    data: Salary[];
    links: PaginationLink[];
    per_page?: number;
    total?: number;
}

export const money = (amount: number | string, currency: string) =>
    `${currency} ${Number(amount).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;

export const salaryFields = [
    { key: 'gross_salary', label: 'Gross salary' },
    { key: 'net_salary', label: 'Net salary' },
] as const;

export type Amounts<T = number> = Record<
    (typeof salaryFields)[number]['key'],
    T
>;

export function SalaryNavigation({
    month,
    current,
}: {
    month: string;
    current:
        | 'overview'
        | 'records'
        | 'history'
        | 'comparison'
        | 'changes'
        | 'pending';
}) {
    const options = { query: { month } };
    const links = [
        ['overview', 'Overview', index.url(options)],
        ['records', 'Salary records', records.url(options)],
        ['pending', 'Pending drafts', pending.url(options)],
        ['history', 'Employee salary history', employeeHistory.url(options)],
        ['comparison', 'Comparison', comparison.url()],
        ['changes', 'Salary changes', changes.url(options)],
    ];

    return (
        <nav aria-label="Salary pages" className="flex flex-wrap gap-2">
            {links.map(([key, title, href]) => (
                <Button
                    asChild
                    key={key}
                    variant={key === current ? 'default' : 'outline'}
                >
                    <Link
                        aria-current={key === current ? 'page' : undefined}
                        href={href}
                    >
                        {title}
                    </Link>
                </Button>
            ))}
        </nav>
    );
}

export function EmployeePicker({
    employees,
    value,
    onChange,
}: {
    employees: EmployeeOption[];
    value: string;
    onChange: (code: string) => void;
}) {
    return (
        <EmployeeCombobox
            className="w-72 max-w-full"
            onChange={onChange}
            options={employees.map(({ code, name, active }) => ({
                value: code,
                label: `${name ?? 'Employee'} (${code})${active ? '' : ' - inactive'}`,
            }))}
            value={value}
        />
    );
}

export function SalaryTable({
    list,
    actions,
    onPerPageChange,
}: {
    list: SalaryList;
    actions?: (salary: Salary) => React.ReactNode;
    onPerPageChange?: (perPage: number) => void;
}) {
    return (
        <>
            <div className="overflow-x-auto">
                <table className="w-full min-w-[800px] text-left text-sm">
                    <thead>
                        <tr className="border-b text-muted-foreground">
                            {actions && <th className="p-3">Employee</th>}
                            <th className="p-3">Month</th>
                            <th className="p-3">Gross</th>
                            <th className="p-3">Net</th>
                            <th className="p-3">Remark</th>
                            {actions && <th className="p-3">Actions</th>}
                        </tr>
                    </thead>
                    <tbody>
                        {list.data.map((salary) => (
                            <tr
                                className="border-b last:border-0"
                                key={salary.id}
                            >
                                {actions && (
                                    <td className="p-3">
                                        <div className="font-medium">
                                            {salary.employee?.user?.name ??
                                                'Employee'}
                                        </div>
                                        <div className="text-xs text-muted-foreground">
                                            {salary.employee_id}
                                        </div>
                                    </td>
                                )}
                                <td className="p-3">
                                    {salary.salary_month.slice(0, 7)}
                                </td>
                                <td className="p-3">
                                    {money(
                                        salary.gross_salary,
                                        salary.currency,
                                    )}
                                </td>
                                <td className="p-3 font-medium">
                                    {money(salary.net_salary, salary.currency)}
                                </td>
                                <td className="p-3">
                                    {salary.remark ?? '—'}
                                    {salary.remark &&
                                    actions &&
                                    salary.remark_visible_to_employee
                                        ? ' (visible)'
                                        : ''}
                                </td>
                                {actions && (
                                    <td className="p-3">{actions(salary)}</td>
                                )}
                            </tr>
                        ))}
                        {list.data.length === 0 && (
                            <tr>
                                <td
                                    className="p-8 text-center text-muted-foreground"
                                    colSpan={actions ? 6 : 4}
                                >
                                    No salary records found.
                                </td>
                            </tr>
                        )}
                    </tbody>
                </table>
            </div>
            {(list.links.length > 3 || onPerPageChange) && (
                <nav
                    aria-label="Salary results pagination"
                    className="mt-4 flex flex-wrap items-center justify-between gap-3"
                >
                    {typeof list.total === 'number' && (
                        <span className="text-sm text-muted-foreground">
                            {list.total} record{list.total === 1 ? '' : 's'}
                        </span>
                    )}
                    <Pagination
                        links={list.links}
                        perPage={list.per_page}
                        onPerPageChange={onPerPageChange}
                    />
                </nav>
            )}
        </>
    );
}
