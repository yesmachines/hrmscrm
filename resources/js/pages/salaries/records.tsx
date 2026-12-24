import { Head, Link, router, useForm } from '@inertiajs/react';
import { useState } from 'react';
import EmployeeCombobox from '@/components/employee-combobox';
import { MonthPicker } from '@/components/month-picker';
import {
    EmployeePicker,
    SalaryNavigation,
    SalaryTable,
} from '@/components/salary-list';
import type {
    EmployeeOption,
    Salary,
    SalaryList,
} from '@/components/salary-list';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { dashboard } from '@/routes';
import { destroy, index as salariesIndex, pending, records, store, update } from '@/routes/salaries';

interface Props {
    month: string;
    filters: { employee: string; code: string };
    employees: EmployeeOption[];
    salaries: SalaryList;
    deductionTypes: string[];
    currencies: string[];
    defaultCurrency: string;
    canManageSalaryStatus: boolean;
}

export default function SalaryRecords(props: Props) {
    return (
        <RecordsPage
            key={JSON.stringify([
                props.month,
                props.filters.employee,
                props.filters.code,
            ])}
            {...props}
        />
    );
}

function RecordsPage({
    month,
    filters,
    employees,
    salaries,
    deductionTypes,
    currencies,
    defaultCurrency,
    canManageSalaryStatus,
}: Props) {
    const [filterMonth, setFilterMonth] = useState(month);
    const [employee, setEmployee] = useState(filters.employee);
    const [code, setCode] = useState(filters.code);
    const [open, setOpen] = useState(false);
    const [editing, setEditing] = useState<Salary | null>(null);
    const [netEdited, setNetEdited] = useState(false);
    const form = useForm({
        employee_id: '',
        salary_month: month,
        gross_salary: '',
        deduction_type: '',
        total_deductions: '',
        net_salary: '',
        currency: defaultCurrency,
        remark: '',
        remark_visible_to_employee: false,
        status: '1',
    });

    const suggestedNet = (grossValue: string, deductionsValue: string): string => {
        if (grossValue === '') {
            return '';
        }

        const grossNumber = Number(grossValue);
        const deductionsNumber = deductionsValue === '' ? 0 : Number(deductionsValue);

        if (Number.isNaN(grossNumber) || Number.isNaN(deductionsNumber)) {
            return '';
        }

        return Math.max(0, grossNumber - deductionsNumber).toFixed(2);
    };

    const openForm = (salary: Salary | null) => {
        setEditing(salary);
        form.clearErrors();
        const deductionsValue =
            salary && Number(salary.total_deductions) > 0
                ? salary.total_deductions
                : '';
        const computedNet = salary
            ? suggestedNet(salary.gross_salary, deductionsValue)
            : '';
        setNetEdited(
            Boolean(
                salary &&
                    Number(salary.net_salary) !== Number(computedNet),
            ),
        );
        form.setData({
            employee_id: salary?.employee_id ?? '',
            salary_month: salary?.salary_month.slice(0, 7) ?? month,
            gross_salary: salary?.gross_salary ?? '',
            deduction_type: salary?.deduction_type ?? '',
            total_deductions: deductionsValue,
            net_salary: salary?.net_salary ?? '',
            currency: salary?.currency ?? defaultCurrency,
            remark: salary?.remark ?? '',
            remark_visible_to_employee:
                salary?.remark_visible_to_employee ?? false,
            status:
                salary?.status.toString() ??
                (canManageSalaryStatus ? '1' : '0'),
        });
        setOpen(true);
    };

    const save = (event: React.FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        const options = { onSuccess: () => setOpen(false) };

        if (editing) {
            form.put(update.url(editing.id), options);
        } else {
            form.post(store.url(), options);
        }
    };

    return (
        <div className="space-y-6 p-4 md:p-8">
            <Head title="Salary records" />
            <header className="flex flex-wrap items-start justify-between gap-3">
                <div>
                    <h1 className="text-2xl font-semibold">Salary records</h1>
                    <p className="mt-1 text-sm text-muted-foreground">
                        View and manage salaries for a selected month.
                    </p>
                </div>
                <div className="flex flex-wrap gap-2">
                    <Button asChild type="button" variant="outline">
                        <Link href={pending.url()}>Pending drafts</Link>
                    </Button>
                    <Button onClick={() => openForm(null)} type="button">
                        Add salary
                    </Button>
                </div>
            </header>
            <SalaryNavigation current="records" month={month} />
            <section className="space-y-4 rounded-lg border bg-card p-4 sm:p-6">
                <div className="flex flex-wrap items-end gap-3">
                    <div className="grid gap-1 text-sm">
                        <span>Employee</span>
                        <EmployeePicker
                            employees={employees}
                            onChange={(nextEmployee) => {
                                setEmployee(nextEmployee);
                                router.get(
                                    records.url({
                                        query: {
                                            month: filterMonth,
                                            employee: nextEmployee || null,
                                            code: code.trim() || null,
                                        },
                                    }),
                                    {},
                                    { preserveState: true, preserveScroll: true, replace: true },
                                );
                            }}
                            value={employee}
                        />
                    </div>
                    <label className="grid gap-1 text-sm">
                        Employee number
                        <Input
                            maxLength={255}
                            onChange={(event) => {
                                const nextCode = event.target.value;
                                setCode(nextCode);
                                router.get(
                                    records.url({
                                        query: {
                                            month: filterMonth,
                                            employee: employee || null,
                                            code: nextCode.trim() || null,
                                        },
                                    }),
                                    {},
                                    { preserveState: true, preserveScroll: true, replace: true },
                                );
                            }}
                            placeholder="Enter employee number"
                            value={code}
                        />
                    </label>
                    <div className="grid gap-1 text-sm">
                        <label htmlFor="salary-records-filter-month">
                            Salary month
                        </label>
                        <MonthPicker
                            id="salary-records-filter-month"
                            onChange={(nextMonth) => {
                                setFilterMonth(nextMonth);
                                if (nextMonth) {
                                    router.get(
                                        records.url({
                                            query: {
                                                month: nextMonth,
                                                employee: employee || null,
                                                code: code.trim() || null,
                                            },
                                        }),
                                        {},
                                        { preserveState: true, preserveScroll: true, replace: true },
                                    );
                                }
                            }}
                            required
                            value={filterMonth}
                        />
                    </div>
                    {(employee !== '' || code.trim() !== '') && (
                        <Button
                            onClick={() =>
                                router.get(records.url({ query: { month } }))
                            }
                            type="button"
                            variant="outline"
                        >
                            Reset Filters
                        </Button>
                    )}
                </div>
                <SalaryTable
                    list={salaries}
                    onPerPageChange={(per_page) =>
                        router.get(
                            records.url({
                                query: {
                                    month,
                                    employee: filters.employee || undefined,
                                    code: filters.code || undefined,
                                    per_page,
                                },
                            }),
                            {},
                            { preserveScroll: true },
                        )
                    }
                    actions={(salary) => (
                        <div className="flex flex-wrap gap-2">
                            <Button
                                onClick={() => openForm(salary)}
                                size="sm"
                                type="button"
                                variant="outline"
                            >
                                Edit
                            </Button>
                            <Button
                                onClick={() => {
                                    if (
                                        window.confirm(
                                            'Remove this monthly salary record?',
                                        )
                                    ) {
                                        router.delete(destroy.url(salary.id));
                                    }
                                }}
                                size="sm"
                                type="button"
                                variant="destructive"
                            >
                                Remove
                            </Button>
                        </div>
                    )}
                />
            </section>
            <Dialog open={open} onOpenChange={setOpen}>
                <DialogContent className="max-h-[90vh] overflow-y-auto">
                    <DialogHeader>
                        <DialogTitle>
                            {editing ? 'Edit salary' : 'Add monthly salary'}
                        </DialogTitle>
                        <DialogDescription>
                            Net salary is calculated from gross salary minus
                            deductions.
                        </DialogDescription>
                    </DialogHeader>
                    <form className="space-y-4" onSubmit={save}>
                        <div className="grid gap-1 text-sm">
                            <label htmlFor="salary-record-employee">
                                Employee
                            </label>
                            <EmployeeCombobox
                                disabled={Boolean(editing)}
                                id="salary-record-employee"
                                onChange={(value) =>
                                    form.setData('employee_id', value)
                                }
                                options={
                                    editing
                                        ? [
                                              {
                                                  value: editing.employee_id,
                                                  label: `${editing.employee?.user?.name ?? 'Employee'} (${editing.employee_id})`,
                                              },
                                          ]
                                        : employees
                                              .filter(({ active }) => active)
                                              .map(({ code, name }) => ({
                                                  value: code,
                                                  label: `${name ?? 'Employee'} (${code})`,
                                              }))
                                }
                                required
                                value={form.data.employee_id}
                            />
                            {form.errors.employee_id && (
                                <span className="text-destructive">
                                    {form.errors.employee_id}
                                </span>
                            )}
                        </div>
                        <div className="grid gap-1 text-sm">
                            <label htmlFor="salary-record-month">
                                Salary month
                            </label>
                            <MonthPicker
                                className="w-full"
                                disabled={Boolean(editing)}
                                id="salary-record-month"
                                onChange={(nextMonth) =>
                                    form.setData('salary_month', nextMonth)
                                }
                                required
                                value={form.data.salary_month}
                            />
                            {form.errors.salary_month && (
                                <span className="text-destructive">
                                    {form.errors.salary_month}
                                </span>
                            )}
                        </div>
                        {!editing &&
                            (canManageSalaryStatus ? (
                                <label className="grid gap-1 text-sm">
                                    Save salary as
                                    <select
                                        className="w-full rounded-md border bg-background px-3 py-2"
                                        onChange={(event) =>
                                            form.setData(
                                                'status',
                                                event.target.value,
                                            )
                                        }
                                        value={form.data.status}
                                    >
                                        <option value="0">
                                            Draft — requires approval
                                        </option>
                                        <option value="1">Active</option>
                                    </select>
                                    {form.errors.status && (
                                        <span className="text-destructive">
                                            {form.errors.status}
                                        </span>
                                    )}
                                </label>
                            ) : (
                                <p className="rounded-md bg-muted/50 p-3 text-sm text-muted-foreground">
                                    This salary will be saved as a draft and
                                    require Finance/Admin approval.
                                </p>
                            ))}
                        <div className="grid gap-4 sm:grid-cols-2">
                            <label className="grid min-w-0 gap-1 text-sm">
                                Gross salary
                                <Input
                                    min="0.01"
                                    onChange={(event) => {
                                        const nextGross = event.target.value;
                                        form.setData((current) => ({
                                            ...current,
                                            gross_salary: nextGross,
                                            net_salary: netEdited
                                                ? current.net_salary
                                                : suggestedNet(
                                                      nextGross,
                                                      current.total_deductions,
                                                  ),
                                        }));
                                    }}
                                    required
                                    step="0.01"
                                    type="number"
                                    value={form.data.gross_salary}
                                />
                                {form.errors.gross_salary && (
                                    <span className="text-destructive">
                                        {form.errors.gross_salary}
                                    </span>
                                )}
                            </label>
                            <label className="grid min-w-0 gap-1 text-sm">
                                Deduction type
                                <select
                                    className="w-full min-w-0 rounded-md border bg-background px-3 py-2"
                                    onChange={(event) =>
                                        form.setData(
                                            'deduction_type',
                                            event.target.value,
                                        )
                                    }
                                    value={form.data.deduction_type}
                                >
                                    <option value="">Not specified</option>
                                    {deductionTypes.map((type) => (
                                        <option key={type} value={type}>
                                            {type}
                                        </option>
                                    ))}
                                </select>
                                {form.errors.deduction_type && (
                                    <span className="text-destructive">
                                        {form.errors.deduction_type}
                                    </span>
                                )}
                            </label>
                            <label className="grid min-w-0 gap-1 text-sm">
                                Total deductions
                                <Input
                                    min="0"
                                    onChange={(event) => {
                                        const nextDeductions =
                                            event.target.value;
                                        form.setData((current) => ({
                                            ...current,
                                            total_deductions: nextDeductions,
                                            net_salary: netEdited
                                                ? current.net_salary
                                                : suggestedNet(
                                                      current.gross_salary,
                                                      nextDeductions,
                                                  ),
                                        }));
                                    }}
                                    placeholder="0.00"
                                    step="0.01"
                                    type="number"
                                    value={form.data.total_deductions}
                                />
                                {form.errors.total_deductions && (
                                    <span className="text-destructive">
                                        {form.errors.total_deductions}
                                    </span>
                                )}
                            </label>
                            <label className="grid min-w-0 gap-1 text-sm">
                                Net salary
                                <Input
                                    min="0"
                                    onChange={(event) => {
                                        setNetEdited(true);
                                        form.setData(
                                            'net_salary',
                                            event.target.value,
                                        );
                                    }}
                                    required
                                    step="0.01"
                                    type="number"
                                    value={form.data.net_salary}
                                />
                                {form.errors.net_salary && (
                                    <span className="text-destructive">
                                        {form.errors.net_salary}
                                    </span>
                                )}
                            </label>
                        </div>
                        <p className="text-xs text-muted-foreground">
                            Net salary defaults to gross minus deductions. Edit
                            it directly when deductions are left blank (e.g.
                            unpaid leave).
                        </p>
                        <label className="grid w-fit gap-1 text-sm">
                            Currency
                            <select
                                className="w-28 min-w-0 rounded-md border bg-background px-3 py-2"
                                onChange={(event) =>
                                    form.setData('currency', event.target.value)
                                }
                                value={form.data.currency}
                            >
                                {[
                                    ...new Set([
                                        ...currencies,
                                        form.data.currency,
                                    ]),
                                ].map((currency) => (
                                    <option key={currency}>{currency}</option>
                                ))}
                            </select>
                            {form.errors.currency && (
                                <span className="text-destructive">
                                    {form.errors.currency}
                                </span>
                            )}
                        </label>
                        <label className="grid gap-1 text-sm">
                            Remark
                            <textarea
                                className="min-h-20 rounded-md border bg-background px-3 py-2"
                                onChange={(event) =>
                                    form.setData('remark', event.target.value)
                                }
                                value={form.data.remark}
                            />
                            {form.errors.remark && (
                                <span className="text-destructive">
                                    {form.errors.remark}
                                </span>
                            )}
                        </label>
                        <label className="flex items-center gap-2 text-sm">
                            <input
                                checked={form.data.remark_visible_to_employee}
                                onChange={(event) =>
                                    form.setData(
                                        'remark_visible_to_employee',
                                        event.target.checked,
                                    )
                                }
                                type="checkbox"
                            />
                            Show remark to employee
                        </label>
                        <DialogFooter>
                            <Button
                                onClick={() => setOpen(false)}
                                type="button"
                                variant="outline"
                            >
                                Cancel
                            </Button>
                            <Button disabled={form.processing} type="submit">
                                {form.processing ? 'Saving...' : 'Save salary'}
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>
        </div>
    );
}

SalaryRecords.layout = {
    breadcrumbs: [
        { title: 'Dashboard', href: dashboard() },
        { title: 'Salaries', href: salariesIndex.url() },
        { title: 'Salary records', href: records.url() },
    ],
};
