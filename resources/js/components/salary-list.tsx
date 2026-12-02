import { Link } from '@inertiajs/react';
import { ChevronDown, X } from 'lucide-react';
import { useId, useRef, useState } from 'react';
import Pagination from '@/components/pagination';
import type { PaginationLink } from '@/components/pagination';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { changes, comparison, employeeHistory, index, records } from '@/routes/salaries';

export interface EmployeeOption {
    code: string;
    name: string | null;
    active: boolean;
}

export interface Salary {
    id: number;
    employee_id: string;
    gross_salary: string;
    total_deductions: string;
    net_salary: string;
    currency: string;
    salary_month: string;
    remark: string | null;
    remark_visible_to_employee: boolean;
    employee?: { user?: { name: string } | null } | null;
}

export interface SalaryList {
    data: Salary[];
    links: PaginationLink[];
}

export const money = (amount: number | string, currency: string) =>
    `${currency} ${Number(amount).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;

export const salaryFields = [
    { key: 'gross_salary', label: 'Gross salary' },
    { key: 'total_deductions', label: 'Deductions' },
    { key: 'net_salary', label: 'Net salary' },
] as const;

export type Amounts<T = number> = Record<(typeof salaryFields)[number]['key'], T>;

export function SalaryNavigation({ month, current }: { month: string; current: 'overview' | 'records' | 'history' | 'comparison' | 'changes' }) {
    const options = { query: { month } };
    const links = [
        ['overview', 'Overview', index.url(options)],
        ['records', 'Salary records', records.url(options)],
        ['history', 'Employee salary history', employeeHistory.url(options)],
        ['comparison', 'Comparison', comparison.url()],
        ['changes', 'Salary changes', changes.url(options)],
    ];

    return (
        <nav aria-label="Salary pages" className="flex flex-wrap gap-2">
            {links.map(([key, title, href]) => (
                <Button asChild key={key} variant={key === current ? 'default' : 'outline'}>
                    <Link aria-current={key === current ? 'page' : undefined} href={href}>{title}</Link>
                </Button>
            ))}
        </nav>
    );
}

export function EmployeePicker({ employees, value, onChange }: { employees: EmployeeOption[]; value: string; onChange: (code: string) => void }) {
    const listId = useId();
    const listRef = useRef<HTMLDivElement>(null);
    const [open, setOpen] = useState(false);
    const [query, setQuery] = useState('');
    const [highlighted, setHighlighted] = useState(0);
    const label = ({ code, name, active }: EmployeeOption) => `${name ?? 'Employee'} (${code})${active ? '' : ' - inactive'}`;
    const selected = employees.find(({ code }) => code === value);
    const search = query.trim().toLowerCase();
    const matches = employees.filter(({ code, name }) => `${name ?? ''} ${code}`.toLowerCase().includes(search));

    const close = () => {
        setOpen(false);
        setQuery('');
        setHighlighted(0);
    };

    const choose = (code: string) => {
        close();
        onChange(code);
    };

    return (
        <div className="relative w-72 max-w-full">
            <Input
                aria-activedescendant={open && matches[highlighted] ? `${listId}-${highlighted}` : undefined}
                aria-autocomplete="list"
                aria-controls={open ? listId : undefined}
                aria-expanded={open}
                aria-label="Employee"
                autoComplete="off"
                className={value ? 'pr-16' : 'pr-9'}
                onBlur={close}
                onChange={(event) => {
                    setQuery(event.target.value);
                    setHighlighted(0);
                    setOpen(true);
                    listRef.current?.scrollTo({ top: 0 });
                }}
                onClick={() => setOpen(true)}
                onFocus={() => setOpen(true)}
                onKeyDown={(event) => {
                    if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
                        event.preventDefault();
                        const next = open
                            ? Math.max(0, Math.min(matches.length - 1, highlighted + (event.key === 'ArrowDown' ? 1 : -1)))
                            : 0;
                        setHighlighted(next);
                        setOpen(true);
                        listRef.current?.children.item(next)?.scrollIntoView({ block: 'nearest' });
                    } else if (open && event.key === 'Enter' && !event.nativeEvent.isComposing) {
                        event.preventDefault();
                        const match = matches[highlighted];

                        if (match) {
                            choose(match.code);
                        }
                    } else if (open && event.key === 'Escape') {
                        event.preventDefault();
                        event.stopPropagation();
                        close();
                    }
                }}
                placeholder="Search and select an employee..."
                role="combobox"
                value={open ? query : selected ? label(selected) : value}
            />
            {value && (
                <Button aria-label="Clear employee" className="absolute top-1/2 right-7 size-7 -translate-y-1/2" onClick={() => choose('')} size="icon" type="button" variant="ghost">
                    <X className="size-4" />
                </Button>
            )}
            <ChevronDown aria-hidden="true" className="pointer-events-none absolute top-1/2 right-3 size-4 -translate-y-1/2 text-muted-foreground" />
            {open && (
                <div className="absolute z-50 mt-1 w-full rounded-md border bg-popover text-popover-foreground shadow-md">
                    <div className="max-h-60 overflow-y-auto p-1" id={listId} ref={listRef} role="listbox" aria-label="Employees">
                        {matches.map((employee, index) => (
                            <button
                                aria-selected={value === employee.code}
                                className={`w-full rounded-sm px-3 py-2 text-left text-sm ${index === highlighted ? 'bg-accent text-accent-foreground' : ''}`}
                                id={`${listId}-${index}`}
                                key={employee.code}
                                onClick={() => choose(employee.code)}
                                onMouseDown={(event) => event.preventDefault()}
                                onMouseEnter={() => setHighlighted(index)}
                                role="option"
                                tabIndex={-1}
                                type="button"
                            >
                                {label(employee)}
                            </button>
                        ))}
                    </div>
                    {matches.length === 0 && <p className="px-3 py-2 text-sm text-muted-foreground" role="status">No matching employees.</p>}
                </div>
            )}
        </div>
    );
}

export function SalaryTable({ list, actions }: { list: SalaryList; actions?: (salary: Salary) => React.ReactNode }) {
    return (
        <>
            <div className="overflow-x-auto">
                <table className="w-full min-w-[700px] text-left text-sm">
                    <thead>
                        <tr className="border-b text-muted-foreground">
                            {actions && <th className="p-3">Employee</th>}
                            <th className="p-3">Month</th>
                            <th className="p-3">Gross</th>
                            <th className="p-3">Deductions</th>
                            <th className="p-3">Net</th>
                            <th className="p-3">Remark</th>
                            {actions && <th className="p-3">Actions</th>}
                        </tr>
                    </thead>
                    <tbody>
                        {list.data.map((salary) => (
                            <tr className="border-b last:border-0" key={salary.id}>
                                {actions && <td className="p-3"><div className="font-medium">{salary.employee?.user?.name ?? 'Employee'}</div><div className="text-xs text-muted-foreground">{salary.employee_id}</div></td>}
                                <td className="p-3">{salary.salary_month.slice(0, 7)}</td>
                                <td className="p-3">{money(salary.gross_salary, salary.currency)}</td>
                                <td className="p-3">{money(salary.total_deductions, salary.currency)}</td>
                                <td className="p-3 font-medium">{money(salary.net_salary, salary.currency)}</td>
                                <td className="p-3">{salary.remark ?? '—'}{salary.remark && actions && salary.remark_visible_to_employee ? ' (visible)' : ''}</td>
                                {actions && <td className="p-3">{actions(salary)}</td>}
                            </tr>
                        ))}
                        {list.data.length === 0 && (
                            <tr><td className="p-8 text-center text-muted-foreground" colSpan={actions ? 7 : 5}>No salary records found.</td></tr>
                        )}
                    </tbody>
                </table>
            </div>
            {list.links.length > 3 && <nav aria-label="Salary results pagination" className="mt-4"><Pagination links={list.links} /></nav>}
        </>
    );
}
