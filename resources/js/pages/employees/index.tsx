import { Head, Link, router, usePage } from '@inertiajs/react';
import {
    ChevronDown,
    Download,
    FileSpreadsheet,
    Plus,
    UploadCloud,
} from 'lucide-react';
import { useRef, useState } from 'react';
import EmployeeController from '@/actions/App/Http/Controllers/Employees/EmployeeController';
import {
    create as importProfiles,
    template as importTemplate,
} from '@/actions/App/Http/Controllers/Employees/EmployeeProfileImportController';
import EmployeeCombobox from '@/components/employee-combobox';
import Heading from '@/components/heading';
import RowActionsMenu from '@/components/row-actions-menu';
import SearchInput from '@/components/search-input';
import StatusToggle from '@/components/status-toggle';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuLabel,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { formatDate } from '@/lib/date-format';
import { dashboard } from '@/routes';

type EmployeeRow = {
    id: number;
    emp_num: string;
    joining_date: string | null;
    designation: string;
    division: string;
    phone: string | null;
    employment_status: string | null;
    status: number;
    user: { id: number; name: string; email: string } | null;
    department: { id: number; name: string } | null;
    organisation_name: string | null;
    profile: { id: number; nationality: string | null } | null;
};

type PaginatedEmployees = {
    data: EmployeeRow[];
    links: { url: string | null; label: string; active: boolean }[];
};

type FilterKey =
    | 'name'
    | 'designation'
    | 'department_id'
    | 'organisation_id'
    | 'status';

type DropdownFilters = Partial<Record<FilterKey, string>>;
type FilterOption = { value: string; label: string };
type FilterOptions = {
    names: string[];
    designations: string[];
    departments: { id: number; name: string }[];
    organisations: { id: number; name: string }[];
};

function textOptions(values: string[]): FilterOption[] {
    return values.map((value) => ({ value, label: value }));
}

export default function EmployeesIndex({
    employees,
    filters,
    filterOptions,
}: {
    employees: PaginatedEmployees;
    filters: DropdownFilters & { search?: string };
    filterOptions: FilterOptions;
}) {
    const { search: appliedSearch, ...dropdownFilters } = filters;
    const [search, setSearch] = useState(appliedSearch ?? '');
    const [selectedFilters, setSelectedFilters] = useState(dropdownFilters);
    const requestedFilters = useRef(dropdownFilters);
    const { auth } = usePage<{ auth: { roles: string[] } }>().props;
    const canImportProfiles = auth.roles.some((role) =>
        ['hr', 'admin'].includes(role.toLowerCase()),
    );

    const filterFields: {
        name: FilterKey;
        label: string;
        placeholder: string;
        options: FilterOption[];
    }[] = [
        {
            name: 'name',
            label: 'Name',
            placeholder: 'Employees',
            options: textOptions(filterOptions.names),
        },
        {
            name: 'designation',
            label: 'Designation',
            placeholder: 'Designation',
            options: textOptions(filterOptions.designations),
        },
        {
            name: 'department_id',
            label: 'Department',
            placeholder: 'Department',
            options: filterOptions.departments.map(({ id, name }) => ({
                value: String(id),
                label: name,
            })),
        },
        {
            name: 'organisation_id',
            label: 'Organisation',
            placeholder: 'Organisation',
            options: filterOptions.organisations.map(({ id, name }) => ({
                value: String(id),
                label: name,
            })),
        },
        {
            name: 'status',
            label: 'Status',
            placeholder: 'Status',
            options: [
                { value: '1', label: 'Active' },
                { value: '0', label: 'Inactive' },
            ],
        },
    ];

    const applyFilters = (searchValue: string, values: DropdownFilters) => {
        const activeFilters = Object.fromEntries(
            Object.entries(values).filter(([, value]) => value !== ''),
        );
        requestedFilters.current = activeFilters;
        router.get(
            EmployeeController.index.url(),
            { ...activeFilters, ...(searchValue ? { search: searchValue } : {}) },
            {
                only: ['employees', 'filters'],
                preserveScroll: true,
                preserveState: true,
                replace: true,
            },
        );
    };

    return (
        <>
            <Head title="Employees" />

            <div className="mx-auto flex w-full max-w-full flex-1 flex-col gap-6 p-6 md:p-8 2xl:max-w-[1600px]">
                <div className="flex flex-col items-start justify-between gap-4 sm:flex-row sm:items-center">
                    <Heading
                        title="Employees"
                        description="Manage employees and their profiles"
                    />
                    <div className="flex w-full flex-wrap items-center gap-3 sm:w-auto">
                        <SearchInput
                            value={search}
                            onChange={setSearch}
                            onSearch={(value) =>
                                applyFilters(value, requestedFilters.current)
                            }
                            placeholder="Search employees..."
                        />
                        {canImportProfiles && (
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
                                <DropdownMenuContent
                                    align="end"
                                    className="w-56"
                                >
                                    <DropdownMenuItem asChild>
                                        <Link href={importProfiles.url()}>
                                            <UploadCloud className="size-4 text-primary" />
                                            Upload employee profiles
                                        </Link>
                                    </DropdownMenuItem>
                                    <DropdownMenuSeparator />
                                    <DropdownMenuLabel className="text-xs font-normal text-muted-foreground">
                                        Download formats
                                    </DropdownMenuLabel>
                                    <DropdownMenuItem asChild>
                                        <a
                                            href={importTemplate.url({
                                                query: { format: 'xls' },
                                            })}
                                        >
                                            <FileSpreadsheet className="size-4 text-emerald-600" />
                                            Excel template (.xls)
                                        </a>
                                    </DropdownMenuItem>
                                    <DropdownMenuItem asChild>
                                        <a href={importTemplate.url()}>
                                            <Download className="size-4 text-muted-foreground" />
                                            CSV template (.csv)
                                        </a>
                                    </DropdownMenuItem>
                                </DropdownMenuContent>
                            </DropdownMenu>
                        )}
                        <Button asChild>
                            <Link
                                href={EmployeeController.create.url()}
                                prefetch
                            >
                                <Plus className="size-4" />
                                Add employee
                            </Link>
                        </Button>
                    </div>
                </div>

                <form
                    aria-label="Employee filters"
                    className="grid gap-3 rounded-2xl border border-border bg-white p-4 shadow-sm sm:grid-cols-2 lg:grid-cols-3 2xl:grid-cols-6"
                    onSubmit={(event) => {
                        event.preventDefault();
                        applyFilters(search, selectedFilters);
                    }}
                >
                    {filterFields.map(({ name, label, placeholder, options }) => (
                        <EmployeeCombobox
                            key={name}
                            label={label}
                            placeholder={placeholder}
                            noMatchesMessage="No matching options."
                            options={options}
                            value={selectedFilters[name] ?? ''}
                            onChange={(value) =>
                                setSelectedFilters((current) => ({
                                    ...current,
                                    [name]: value,
                                }))
                            }
                        />
                    ))}
                    <div className="flex gap-2">
                        <Button type="submit">Filter</Button>
                        <Button
                            type="button"
                            variant="outline"
                            onClick={() => {
                                setSelectedFilters({});
                                applyFilters(search, {});
                            }}
                        >
                            Clear
                        </Button>
                    </div>
                </form>

                <div className="overflow-x-auto rounded-2xl border border-border bg-white shadow-sm">
                    <table className="w-full text-left text-sm">
                        <thead className="border-b border-border bg-muted/40 text-muted-foreground">
                            <tr>
                                <th className="px-4 py-3 font-medium">Name</th>
                                <th className="px-4 py-3 font-medium">
                                    Reference number
                                </th>
                                <th className="hidden px-4 py-3 font-medium md:table-cell">
                                    Designation
                                </th>
                                <th className="hidden px-4 py-3 font-medium lg:table-cell">
                                    Department
                                </th>
                                <th className="hidden px-4 py-3 font-medium lg:table-cell">
                                    Organisation
                                </th>
                                <th className="hidden px-4 py-3 font-medium lg:table-cell">
                                    Joining date
                                </th>
                                <th className="hidden px-4 py-3 font-medium sm:table-cell">
                                    Status
                                </th>
                                <th className="px-4 py-3 text-right font-medium">
                                    Actions
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            {employees.data.length === 0 ? (
                                <tr>
                                    <td
                                        colSpan={8}
                                        className="px-4 py-10 text-center text-muted-foreground"
                                    >
                                        No employees found.{' '}
                                        <Link
                                            href={EmployeeController.create.url()}
                                            className="font-medium text-primary hover:underline"
                                        >
                                            Create one
                                        </Link>
                                    </td>
                                </tr>
                            ) : (
                                employees.data.map((row) => (
                                    <tr
                                        key={row.id}
                                        className="border-b border-border last:border-0"
                                    >
                                        <td className="px-4 py-3">
                                            <div className="font-medium">
                                                {row.user?.name ?? '—'}
                                            </div>
                                            <div className="text-xs text-muted-foreground">
                                                {row.user?.email}
                                            </div>
                                        </td>
                                        <td className="px-4 py-3">
                                            {row.emp_num}
                                        </td>
                                        <td className="hidden px-4 py-3 md:table-cell">
                                            {row.designation}
                                        </td>
                                        <td className="hidden px-4 py-3 lg:table-cell">
                                            {row.department?.name ?? '—'}
                                        </td>
                                        <td className="hidden px-4 py-3 lg:table-cell">
                                            {row.organisation_name ?? '—'}
                                        </td>
                                        <td className="hidden px-4 py-3 lg:table-cell">
                                            {row.joining_date
                                                ? formatDate(row.joining_date)
                                                : '—'}
                                        </td>
                                        <td className="hidden px-4 py-3 sm:table-cell">
                                            <StatusToggle
                                                status={row.status}
                                                url={EmployeeController.updateStatus.url(
                                                    row.id,
                                                )}
                                                label={`${row.user?.name ?? 'Employee'} status`}
                                            />
                                        </td>
                                        <td className="px-4 py-3">
                                            <RowActionsMenu
                                                viewHref={EmployeeController.show.url(
                                                    row.id,
                                                )}
                                                editHref={EmployeeController.edit.url(
                                                    row.id,
                                                )}
                                                canDelete={false}
                                                destroyForm={EmployeeController.destroy.form(
                                                    row.id,
                                                )}
                                                deleteTitle="Delete employee?"
                                                deleteDescription={`This will permanently delete ${row.user?.name ?? 'this employee'}. This cannot be undone.`}
                                                deleteConfirmLabel="Delete employee"
                                            />
                                        </td>
                                    </tr>
                                ))
                            )}
                        </tbody>
                    </table>
                </div>

                {employees.links.length > 3 && (
                    <div className="flex flex-wrap gap-2">
                        {employees.links.map((link, index) =>
                            link.url ? (
                                <Link
                                    key={index}
                                    href={link.url}
                                    className={`rounded-md border px-3 py-1.5 text-sm ${
                                        link.active
                                            ? 'border-primary bg-primary text-primary-foreground'
                                            : 'border-border bg-white text-foreground hover:bg-muted'
                                    }`}
                                    dangerouslySetInnerHTML={{
                                        __html: link.label,
                                    }}
                                />
                            ) : (
                                <span
                                    key={index}
                                    className="rounded-md border border-border px-3 py-1.5 text-sm text-muted-foreground opacity-50"
                                    dangerouslySetInnerHTML={{
                                        __html: link.label,
                                    }}
                                />
                            ),
                        )}
                    </div>
                )}
            </div>
        </>
    );
}

EmployeesIndex.layout = {
    breadcrumbs: [
        { title: 'Dashboard', href: dashboard() },
        { title: 'Employees', href: EmployeeController.index.url() },
    ],
};
