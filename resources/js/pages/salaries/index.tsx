import { Head, Link, router } from '@inertiajs/react';
import {
    ChevronDown,
    Download,
    FileSpreadsheet,
    UploadCloud,
} from 'lucide-react';
import { useState } from 'react';
import { MonthPicker } from '@/components/month-picker';
import {
    money,
    salaryFields,
    SalaryNavigation,
    SalaryTable,
} from '@/components/salary-list';
import type { Amounts, SalaryList } from '@/components/salary-list';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuLabel,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { Input } from '@/components/ui/input';
import {
    copyConfirm,
    copyPreview,
    importConfirm,
    importDiscard,
    importErrors,
    importPreview as importPreviewRoute,
    index,
    records,
    template,
} from '@/routes/salaries';

type PreviewRow = Amounts<number | string> & {
    employee_id: string;
    employee_name: string | null;
    deduction_type: string | null;
    currency: string;
};
type ImportMode = 'upload' | 'copy';

interface Props {
    month: string;
    salaries: SalaryList;
    summary: {
        total_employees: number;
        salary_entered: number;
        salary_pending: number;
        totals: Record<string, Amounts>;
    };
    currencies: string[];
    defaultCurrency: string;
    canManageSalaryStatus: boolean;
    importPreview: {
        total_rows: number;
        valid_rows: PreviewRow[];
        invalid_rows: {
            row: number;
            employee_name?: string | null;
            error: string;
            data?: { employee_name?: string };
        }[];
    } | null;
    importToken: string | null;
    importExpired: boolean;
    errors?: Record<string, string>;
}

const templateUrl = (month: string, format: 'csv' | 'xlsx') =>
    template.url({ query: { month, format } });

const totalCardStyles = {
    gross_salary:
        'border-purple-200/60 from-purple-500/5 to-purple-500/15 text-purple-800 dark:border-purple-900/50 dark:text-purple-300',
    total_deductions:
        'border-rose-200/60 from-rose-500/5 to-rose-500/15 text-rose-800 dark:border-rose-900/50 dark:text-rose-300',
    net_salary:
        'border-teal-200/60 from-teal-500/5 to-teal-500/15 text-teal-800 dark:border-teal-900/50 dark:text-teal-300',
};

export default function SalariesIndex({
    month,
    salaries,
    summary,
    currencies,
    defaultCurrency,
    canManageSalaryStatus,
    importPreview,
    importToken,
    importExpired,
    errors,
}: Props) {
    const [open, setOpen] = useState(false);
    const [targetMonth, setTargetMonth] = useState(month);
    const [mode, setMode] = useState<ImportMode>('upload');
    const [busy, setBusy] = useState(false);
    const [copyRows, setCopyRows] = useState<PreviewRow[] | null>(null);
    const [selected, setSelected] = useState<string[]>([]);
    const [salaryStatus, setSalaryStatus] = useState('1');
    const [error, setError] = useState('');
    const [reviewBusy, setReviewBusy] = useState(false);

    const resetCopy = () => {
        setCopyRows(null);
        setSelected([]);
        setError('');
    };

    const openDialog = () => {
        setTargetMonth(month);
        setMode('upload');
        setSalaryStatus('1');
        resetCopy();
        setOpen(true);
    };

    const loadCopy = async () => {
        resetCopy();
        setBusy(true);

        try {
            const response = await fetch(
                copyPreview.url({ query: { month: targetMonth } }),
                { headers: { Accept: 'application/json' } },
            );

            if (!response.ok) {
                throw new Error(
                    'Could not load previous month salaries. Try again.',
                );
            }

            const { records }: { records: PreviewRow[] } =
                await response.json();
            setCopyRows(records);
            setSelected(records.map(({ employee_id }) => employee_id));
        } catch (failure) {
            setError(
                failure instanceof Error
                    ? failure.message
                    : 'Could not load previous month salaries.',
            );
        } finally {
            setBusy(false);
        }
    };

    const submit = (event: React.FormEvent<HTMLFormElement>) => {
        event.preventDefault();

        if (mode === 'copy' && copyRows === null) {
            void loadCopy();

            return;
        }

        const options = {
            preserveScroll: true,
            onStart: () => {
                setBusy(true);
                setError('');
            },
            onSuccess: () => setOpen(false),
            onError: (issues: Record<string, string>) =>
                setError(Object.values(issues).join(' ')),
            onFinish: () => setBusy(false),
        };

        if (mode === 'upload') {
            const data = new FormData(event.currentTarget);
            data.set('month', targetMonth);
            router.post(importPreviewRoute.url(), data, options);
        } else {
            router.post(
                copyConfirm.url(),
                {
                    month: targetMonth,
                    employee_ids: selected,
                    status: canManageSalaryStatus ? Number(salaryStatus) : 0,
                },
                options,
            );
        }
    };

    const reviewOptions = {
        preserveScroll: true,
        onStart: () => setReviewBusy(true),
        onFinish: () => setReviewBusy(false),
    };

    const cards = [
        {
            label: 'Active employees',
            values: [String(summary.total_employees)],
            style: 'border-blue-200/60 from-blue-500/5 to-blue-500/15 text-blue-800 dark:border-blue-900/50 dark:text-blue-300',
        },
        {
            label: 'Salary entered',
            values: [String(summary.salary_entered)],
            style: 'border-emerald-200/60 from-emerald-500/5 to-emerald-500/15 text-emerald-800 dark:border-emerald-900/50 dark:text-emerald-300',
        },
        {
            label: 'Salary pending',
            values: [String(summary.salary_pending)],
            style: 'border-amber-200/60 from-amber-500/5 to-amber-500/15 text-amber-800 dark:border-amber-900/50 dark:text-amber-300',
        },
        ...salaryFields.map(({ key, label }) => ({
            label: `Total ${label.toLowerCase()}`,
            values: Object.entries(summary.totals).map(([currency, totals]) =>
                money(totals[key], currency),
            ),
            style: totalCardStyles[key],
        })),
    ];

    return (
        <div className="space-y-6 p-4 md:p-8">
            <Head title="Monthly Salaries" />
            <header className="flex flex-wrap items-end justify-between gap-4">
                <div>
                    <h1 className="text-2xl font-semibold">Monthly Salaries</h1>
                    <p className="mt-1 text-sm text-muted-foreground">
                        Salary overview for {month}.
                    </p>
                </div>
                <form
                    className="flex items-end gap-2"
                    key={month}
                    onSubmit={(event) => {
                        event.preventDefault();
                        const selectedMonth = new FormData(
                            event.currentTarget,
                        ).get('month');

                        if (
                            typeof selectedMonth === 'string' &&
                            selectedMonth !== month
                        ) {
                            router.get(
                                index.url({ query: { month: selectedMonth } }),
                            );
                        }
                    }}
                >
                    <div className="grid gap-1 text-sm">
                        <label htmlFor="salary-overview-month">
                            Salary month
                        </label>
                        <MonthPicker
                            defaultValue={month}
                            id="salary-overview-month"
                            name="month"
                            required
                        />
                    </div>
                    <Button type="submit">Apply</Button>
                </form>
            </header>
            <SalaryNavigation current="overview" month={month} />

            <section
                aria-label="Monthly salary summary"
                className="grid auto-rows-fr gap-4 sm:grid-cols-2 lg:grid-cols-3"
            >
                {cards.map(({ label, values, style }) => (
                    <div
                        className={`min-w-0 rounded-xl border bg-linear-to-br p-5 shadow-sm transition-shadow hover:shadow ${style}`}
                        key={label}
                    >
                        <p className="text-sm font-medium">{label}</p>
                        <div className="mt-3 space-y-1 text-2xl font-semibold tabular-nums">
                            {values.map((value) => (
                                <p className="wrap-break-word" key={value}>
                                    {value}
                                </p>
                            ))}
                        </div>
                    </div>
                ))}
            </section>

            <section
                aria-labelledby="salary-import-heading"
                className="space-y-5 rounded-xl border bg-card p-4 shadow-sm sm:p-6"
            >
                <div className="flex flex-wrap items-start justify-between gap-3">
                    <div className="max-w-2xl">
                        <h2
                            className="font-semibold"
                            id="salary-import-heading"
                        >
                            Bulk import
                        </h2>
                        <p className="mt-1 text-sm text-muted-foreground">
                            Choose a salary month, then upload a file or copy
                            eligible salaries from the previous month.
                        </p>
                        <p className="mt-2 text-sm text-muted-foreground">
                            Enter the employee number, salary month, gross
                            salary, and net salary. Deductions and remarks are
                            optional.
                        </p>
                    </div>
                    <DropdownMenu>
                        <DropdownMenuTrigger asChild>
                            <Button
                                className="gap-2 shadow-2xs"
                                type="button"
                                variant="outline"
                            >
                                <FileSpreadsheet className="size-4 text-emerald-600" />
                                Import &amp; Template
                                <ChevronDown className="size-3.5 text-muted-foreground" />
                            </Button>
                        </DropdownMenuTrigger>
                        <DropdownMenuContent align="end" className="w-56">
                            <DropdownMenuItem onSelect={openDialog}>
                                <UploadCloud className="size-4 text-primary" />
                                Upload or copy salaries
                            </DropdownMenuItem>
                            <DropdownMenuSeparator />
                            <DropdownMenuLabel className="text-xs font-normal text-muted-foreground">
                                Templates for {month}
                            </DropdownMenuLabel>
                            <DropdownMenuItem asChild>
                                <a href={templateUrl(month, 'xlsx')}>
                                    <FileSpreadsheet className="size-4 text-emerald-600" />{' '}
                                    Excel template (.xlsx)
                                </a>
                            </DropdownMenuItem>
                            <DropdownMenuItem asChild>
                                <a href={templateUrl(month, 'csv')}>
                                    <Download className="size-4" /> CSV template
                                    (.csv)
                                </a>
                            </DropdownMenuItem>
                        </DropdownMenuContent>
                    </DropdownMenu>
                </div>

                {importPreview && (
                    <div className="space-y-4 rounded-lg border bg-muted/25 p-4 sm:p-5">
                        <div className="flex flex-wrap items-center justify-between gap-3">
                            <div className="flex flex-wrap items-center gap-2">
                                <h3 className="mr-1 font-semibold">
                                    Import preview
                                </h3>
                                <Badge variant="secondary">
                                    {importPreview.total_rows} total
                                </Badge>
                                <Badge variant="outline">
                                    {importPreview.valid_rows.length} valid
                                </Badge>
                                <Badge
                                    variant={
                                        importPreview.invalid_rows.length
                                            ? 'destructive'
                                            : 'outline'
                                    }
                                >
                                    {importPreview.invalid_rows.length} invalid
                                </Badge>
                            </div>
                            {importPreview.invalid_rows.length > 0 &&
                                importToken && (
                                    <Button asChild size="sm" variant="outline">
                                        <a
                                            href={importErrors.url({
                                                query: { token: importToken },
                                            })}
                                        >
                                            <Download className="size-4" />{' '}
                                            Download invalid rows
                                        </a>
                                    </Button>
                                )}
                        </div>
                        {importPreview.valid_rows.length > 0 && (
                            <div className="max-h-60 overflow-auto rounded-md border bg-card">
                                <table className="w-full min-w-[40rem] text-left text-sm">
                                    <thead className="sticky top-0 bg-muted">
                                        <tr>
                                            <th className="p-3">Employee</th>
                                            <th className="p-3">
                                                Deduction type
                                            </th>
                                            {salaryFields.map(
                                                ({ key, label }) => (
                                                    <th
                                                        className="p-3"
                                                        key={key}
                                                    >
                                                        {label}
                                                    </th>
                                                ),
                                            )}
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {importPreview.valid_rows.map((row) => (
                                            <tr
                                                className="border-t"
                                                key={row.employee_id}
                                            >
                                                <td className="p-3">
                                                    {row.employee_name ??
                                                        'Employee'}{' '}
                                                    ({row.employee_id})
                                                </td>
                                                <td className="p-3">
                                                    {row.deduction_type ?? '—'}
                                                </td>
                                                {salaryFields.map(({ key }) => (
                                                    <td
                                                        className="p-3"
                                                        key={key}
                                                    >
                                                        {money(
                                                            row[key],
                                                            row.currency,
                                                        )}
                                                    </td>
                                                ))}
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                        )}
                        {importPreview.valid_rows.length > 0 &&
                            (canManageSalaryStatus ? (
                                <label className="grid w-fit gap-1 text-sm">
                                    Save imported salaries as
                                    <select
                                        className="rounded-md border bg-background px-3 py-2"
                                        onChange={(event) =>
                                            setSalaryStatus(event.target.value)
                                        }
                                        value={salaryStatus}
                                    >
                                        <option value="0">
                                            Draft — requires approval
                                        </option>
                                        <option value="1">Active</option>
                                    </select>
                                </label>
                            ) : (
                                <p className="text-sm text-muted-foreground">
                                    These salaries will be imported as drafts
                                    and require Finance/Admin approval.
                                </p>
                            ))}
                        {importPreview.invalid_rows.length > 0 && (
                            <ul className="max-h-48 divide-y overflow-auto rounded-md border bg-card px-4 text-sm">
                                {importPreview.invalid_rows.map(
                                    ({
                                        row,
                                        employee_name,
                                        error: rowError,
                                        data,
                                    }) => {
                                        const importedName =
                                            (
                                                employee_name ??
                                                data?.employee_name ??
                                                ''
                                            ).trim() || null;

                                        return (
                                            <li
                                                className="flex flex-wrap items-baseline gap-x-3 gap-y-1 py-2.5"
                                                key={row}
                                            >
                                                <span className="font-medium">
                                                    Row {row}
                                                    {importedName
                                                        ? ` — ${importedName}`
                                                        : ''}
                                                </span>
                                                <span className="text-destructive">
                                                    {rowError}
                                                </span>
                                            </li>
                                        );
                                    },
                                )}
                            </ul>
                        )}
                        <div className="flex flex-wrap gap-2 border-t pt-4">
                            {importPreview.valid_rows.length > 0 &&
                                importToken && (
                                    <Button
                                        disabled={reviewBusy}
                                        onClick={() =>
                                            router.post(
                                                importConfirm.url(),
                                                {
                                                    token: importToken,
                                                    status: canManageSalaryStatus
                                                        ? Number(salaryStatus)
                                                        : 0,
                                                },
                                                reviewOptions,
                                            )
                                        }
                                        type="button"
                                    >
                                        Confirm import (
                                        {importPreview.valid_rows.length})
                                    </Button>
                                )}
                            <Button
                                disabled={reviewBusy}
                                onClick={() =>
                                    router.delete(importDiscard.url(), {
                                        ...reviewOptions,
                                        data: { month },
                                    })
                                }
                                type="button"
                                variant="outline"
                            >
                                Discard preview
                            </Button>
                        </div>
                    </div>
                )}
                {importExpired && (
                    <p className="text-sm text-destructive" role="alert">
                        This import preview has expired or was discarded. Upload
                        the file again.
                    </p>
                )}
                {!open && (errors?.file || errors?.token) && (
                    <p className="text-sm text-destructive" role="alert">
                        {errors.file ?? errors.token}
                    </p>
                )}
            </section>

            <section
                aria-labelledby="salary-listing-heading"
                className="space-y-4 rounded-xl border bg-card p-4 shadow-sm sm:p-6"
            >
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <h2
                            className="font-semibold"
                            id="salary-listing-heading"
                        >
                            Salary records ({month})
                        </h2>
                        <p className="mt-1 text-sm text-muted-foreground">
                            Active monthly salary entries for {month}.
                        </p>
                    </div>
                    <Button asChild size="sm" variant="outline">
                        <Link href={records.url({ query: { month } })}>
                            Manage all records
                        </Link>
                    </Button>
                </div>

                <SalaryTable
                    list={salaries}
                    onPerPageChange={(per_page) =>
                        router.get(
                            index.url({ query: { month, per_page } }),
                            {},
                            { preserveScroll: true },
                        )
                    }
                    actions={(salary) => (
                        <Button asChild size="sm" variant="outline">
                            <Link
                                href={records.url({
                                    query: {
                                        month,
                                        employee: salary.employee_id,
                                    },
                                })}
                            >
                                Manage
                            </Link>
                        </Button>
                    )}
                />
            </section>

            <Dialog
                open={open}
                onOpenChange={(nextOpen) => {
                    if (!busy) {
                        setOpen(nextOpen);
                    }
                }}
            >
                <DialogContent className="max-h-[90vh] overflow-y-auto sm:max-w-2xl">
                    <DialogHeader>
                        <DialogTitle>Bulk import salaries</DialogTitle>
                        <DialogDescription>
                            Choose the target month before uploading a file or
                            copying salaries.
                        </DialogDescription>
                    </DialogHeader>
                    <form
                        className="space-y-4"
                        encType="multipart/form-data"
                        onSubmit={submit}
                    >
                        <div className="grid gap-1 text-sm">
                            <label htmlFor="salary-import-target-month">
                                Target salary month
                            </label>
                            <MonthPicker
                                className="w-full"
                                disabled={busy}
                                id="salary-import-target-month"
                                onChange={(nextMonth) => {
                                    setTargetMonth(nextMonth);
                                    resetCopy();
                                }}
                                required
                                value={targetMonth}
                            />
                        </div>
                        {targetMonth && (
                            <fieldset
                                className="flex flex-wrap gap-3"
                                disabled={busy}
                            >
                                <legend className="mb-2 text-sm font-medium">
                                    How do you want to enter salaries?
                                </legend>
                                <label className="flex items-center gap-2 rounded-md border p-3 text-sm">
                                    <input
                                        checked={mode === 'upload'}
                                        name="mode"
                                        onChange={() => {
                                            setMode('upload');
                                            resetCopy();
                                        }}
                                        type="radio"
                                    />{' '}
                                    Upload a file
                                </label>
                                <label className="flex items-center gap-2 rounded-md border p-3 text-sm">
                                    <input
                                        checked={mode === 'copy'}
                                        name="mode"
                                        onChange={() => {
                                            setMode('copy');
                                            resetCopy();
                                        }}
                                        type="radio"
                                    />{' '}
                                    Copy previous month
                                </label>
                            </fieldset>
                        )}
                        {targetMonth && mode === 'upload' && (
                            <div className="space-y-3 rounded-lg border border-dashed bg-muted/20 p-4">
                                <p className="text-sm text-muted-foreground">
                                    Upload the completed CSV or Excel template
                                    (.xlsx) (up to 5 MB). The selected currency
                                    applies to every row. Employee name is for
                                    reference; employee ID is used to match
                                    records.
                                </p>
                                <div className="flex flex-wrap gap-2">
                                    <Button asChild size="sm" variant="outline">
                                        <a
                                            href={templateUrl(
                                                targetMonth,
                                                'xlsx',
                                            )}
                                        >
                                            Excel template
                                        </a>
                                    </Button>
                                    <Button asChild size="sm" variant="outline">
                                        <a
                                            href={templateUrl(
                                                targetMonth,
                                                'csv',
                                            )}
                                        >
                                            CSV template
                                        </a>
                                    </Button>
                                </div>
                                <label className="grid w-fit gap-1 text-sm">
                                    Currency
                                    <select
                                        className="w-28 rounded-md border bg-background px-3 py-2"
                                        defaultValue={defaultCurrency}
                                        name="currency"
                                    >
                                        {currencies.map((currency) => (
                                            <option
                                                key={currency}
                                                value={currency}
                                            >
                                                {currency}
                                            </option>
                                        ))}
                                    </select>
                                </label>
                                <label className="grid gap-1 text-sm">
                                    Salary file
                                    <Input
                                        accept=".csv,.txt,.xls,.xlsx"
                                        name="file"
                                        required
                                        type="file"
                                    />
                                </label>
                            </div>
                        )}
                        {mode === 'copy' &&
                            copyRows &&
                            (copyRows.length === 0 ? (
                                <p className="text-sm text-muted-foreground">
                                    No eligible salaries in the previous month
                                    to copy into {targetMonth}.
                                </p>
                            ) : (
                                <div className="space-y-2 rounded-lg border p-3">
                                    <label className="flex items-center gap-2 pb-1 text-sm font-medium">
                                        <input
                                            checked={
                                                selected.length ===
                                                copyRows.length
                                            }
                                            disabled={busy}
                                            onChange={(event) =>
                                                setSelected(
                                                    event.target.checked
                                                        ? copyRows.map(
                                                              ({
                                                                  employee_id,
                                                              }) => employee_id,
                                                          )
                                                        : [],
                                                )
                                            }
                                            type="checkbox"
                                        />
                                        Select all ({selected.length} selected)
                                    </label>
                                    <div className="max-h-56 divide-y overflow-auto">
                                        {copyRows.map((row) => (
                                            <label
                                                className="flex flex-wrap items-center justify-between gap-2 py-2 text-sm"
                                                key={row.employee_id}
                                            >
                                                <span className="flex items-center gap-2">
                                                    <input
                                                        checked={selected.includes(
                                                            row.employee_id,
                                                        )}
                                                        disabled={busy}
                                                        onChange={(event) =>
                                                            setSelected(
                                                                (codes) =>
                                                                    event.target
                                                                        .checked
                                                                        ? [
                                                                              ...codes,
                                                                              row.employee_id,
                                                                          ]
                                                                        : codes.filter(
                                                                              (
                                                                                  code,
                                                                              ) =>
                                                                                  code !==
                                                                                  row.employee_id,
                                                                          ),
                                                            )
                                                        }
                                                        type="checkbox"
                                                    />
                                                    {row.employee_name ??
                                                        'Employee'}{' '}
                                                    ({row.employee_id})
                                                </span>
                                                <span className="text-right text-xs text-muted-foreground">
                                                    {salaryFields.map(
                                                        ({ key, label }) => (
                                                            <span
                                                                className="block"
                                                                key={key}
                                                            >
                                                                {label}:{' '}
                                                                {money(
                                                                    row[key],
                                                                    row.currency,
                                                                )}
                                                            </span>
                                                        ),
                                                    )}
                                                </span>
                                            </label>
                                        ))}
                                    </div>
                                </div>
                            ))}
                        {mode === 'copy' &&
                            copyRows &&
                            copyRows.length > 0 &&
                            (canManageSalaryStatus ? (
                                <label className="grid w-fit gap-1 text-sm">
                                    Save copied salaries as
                                    <select
                                        className="rounded-md border bg-background px-3 py-2"
                                        disabled={busy}
                                        onChange={(event) =>
                                            setSalaryStatus(event.target.value)
                                        }
                                        value={salaryStatus}
                                    >
                                        <option value="0">
                                            Draft — requires approval
                                        </option>
                                        <option value="1">Active</option>
                                    </select>
                                </label>
                            ) : (
                                <p className="text-sm text-muted-foreground">
                                    Copied salaries will be saved as drafts and
                                    require Finance/Admin approval.
                                </p>
                            ))}
                        {error && (
                            <p
                                className="text-sm text-destructive"
                                role="alert"
                            >
                                {error}
                            </p>
                        )}
                        <DialogFooter>
                            <Button
                                disabled={busy}
                                onClick={() => setOpen(false)}
                                type="button"
                                variant="outline"
                            >
                                Cancel
                            </Button>
                            <Button
                                disabled={
                                    busy ||
                                    !targetMonth ||
                                    (mode === 'copy' &&
                                        copyRows !== null &&
                                        selected.length === 0)
                                }
                                type="submit"
                            >
                                {busy
                                    ? 'Working...'
                                    : mode === 'upload'
                                      ? 'Preview import'
                                      : copyRows === null
                                        ? 'Review previous month'
                                        : `Copy selected (${selected.length})`}
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>
        </div>
    );
}
