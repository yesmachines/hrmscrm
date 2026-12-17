import { Head, Link, router, usePage } from '@inertiajs/react';
import {
    ChevronDown,
    Download,
    FileSpreadsheet,
    Plus,
    UploadCloud,
} from 'lucide-react';
import { useState } from 'react';
import EmployeeController from '@/actions/App/Http/Controllers/Employees/EmployeeController';
import {
    create as importProfiles,
    template as importTemplate,
} from '@/actions/App/Http/Controllers/Employees/EmployeeProfileImportController';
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

export default function EmployeesIndex({
    employees,
}: {
    employees: PaginatedEmployees;
}) {
    const searchParams = new URLSearchParams(
        typeof window !== 'undefined' ? window.location.search : '',
    );
    const [search, setSearch] = useState(searchParams.get('search') || '');
    const { auth } = usePage<{ auth: { roles: string[] } }>().props;
    const canImportProfiles = auth.roles.some((role) =>
        ['hr', 'admin'].includes(role.toLowerCase()),
    );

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
                            onSearch={(value) => {
                                router.get(
                                    EmployeeController.index.url(),
                                    value ? { search: value } : {},
                                    { preserveState: true, replace: true },
                                );
                            }}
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
