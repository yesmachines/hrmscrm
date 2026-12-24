import { Head, Link, router } from '@inertiajs/react';
import { Check, Plus, X, Edit2, Ban } from 'lucide-react';
import { useState } from 'react';
import { index, update, show } from '@/actions/App/Http/Controllers/Leave/LeaveRequestController';
import EmployeeCombobox from '@/components/employee-combobox';
import Heading from '@/components/heading';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { formatDate } from '@/lib/date-format';
import { dashboard } from '@/routes';

type LeaveRequestRow = {
    id: number;
    start_date: string;
    end_date: string;
    total_days: number;
    status: string;
    created_at: string;
    leave_type: {
        id: number;
        leave_name: string;
        is_paid: boolean;
        code: string;
    };
    employee: {
        id: number;
        user: { name: string } | null;
        employee_code: string | null;
        image_url: string | null;
    } | null;
};

type PaginatedRequests = {
    data: LeaveRequestRow[];
    links: { url: string | null; label: string; active: boolean }[];
};

type EmployeeOption = {
    id: number;
    employee_code: string | null;
    user: { name: string } | null;
};

type Filters = {
    employee_id?: string;
    status?: string;
    start_date?: string;
    end_date?: string;
};

export default function LeaveRequestsIndex({
    requests,
    employees = [],
    filters = {},
}: {
    requests: PaginatedRequests;
    employees?: EmployeeOption[];
    filters?: Filters;
}) {
    const [employeeId, setEmployeeId] = useState(String(filters?.employee_id ?? ''));
    const [statusFilter, setStatusFilter] = useState(filters?.status ?? '');
    const [startDate, setStartDate] = useState(filters?.start_date ?? '');
    const [endDate, setEndDate] = useState(filters?.end_date ?? '');
    const hasActiveFilters = Boolean(employeeId || statusFilter || startDate || endDate);

    const applyFilters = (overrides: {
        employee_id?: string;
        status?: string;
        start_date?: string;
        end_date?: string;
    } = {}) => {
        router.get('/leave-requests', {
            employee_id: overrides.employee_id ?? employeeId,
            status: overrides.status ?? statusFilter,
            start_date: overrides.start_date ?? startDate,
            end_date: overrides.end_date ?? endDate,
        }, {
            preserveState: true,
            preserveScroll: true,
            replace: true,
        });
    };

    const handleStatusUpdate = (id: number, status: string) => {
        router.put(update.url(id), { status }, {
            preserveScroll: true,
        });
    };

    const handleCancel = (id: number) => {
        if (confirm('Are you sure you want to cancel this leave request? Any deducted balance will be refunded.')) {
            router.post(`/leave-requests/${id}/cancel`, {}, {
                preserveScroll: true,
            });
        }
    };

    return (
        <>
            <Head title="Leave Requests" />

            <div className="mx-auto flex w-full max-w-full 2xl:max-w-[1600px] flex-1 flex-col gap-6 p-6 md:p-8">
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <Heading
                        title="Leave Requests"
                        description="Track and manage employee leave requests"
                    />
                    <Button asChild>
                        <Link href="/leave-requests/create">
                            <Plus className="mr-2 size-4" />
                            Apply Leave
                        </Link>
                    </Button>
                </div>

                <div className="grid gap-3 rounded-xl border border-border/60 bg-card p-4 shadow-sm md:grid-cols-[minmax(0,1.5fr)_minmax(0,1fr)_minmax(0,1fr)_minmax(0,1fr)_auto]">
                    <EmployeeCombobox
                        value={employeeId}
                        onChange={(next) => {
                            setEmployeeId(next);
                            applyFilters({ employee_id: next });
                        }}
                        options={employees.map((employee) => ({
                            value: String(employee.id),
                            label: `${employee.user?.name ?? 'Employee'} (${employee.employee_code ?? employee.id})`,
                        }))}
                        placeholder="All employees"
                    />
                    <Select
                        value={statusFilter || 'all'}
                        onValueChange={(val) => {
                            const next = val === 'all' ? '' : val;
                            setStatusFilter(next);
                            applyFilters({ status: next });
                        }}
                    >
                        <SelectTrigger aria-label="Status" className="w-full">
                            <SelectValue placeholder="All statuses" />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value="all">All statuses</SelectItem>
                            <SelectItem value="applied">Pending</SelectItem>
                            <SelectItem value="approved">Approved</SelectItem>
                            <SelectItem value="rejected">Rejected</SelectItem>
                            <SelectItem value="cancelled">Cancelled</SelectItem>
                        </SelectContent>
                    </Select>
                    <Input
                        type="date"
                        aria-label="Requests from date"
                        value={startDate}
                        onChange={(event) => {
                            setStartDate(event.target.value);
                            applyFilters({ start_date: event.target.value });
                        }}
                    />
                    <Input
                        type="date"
                        aria-label="Requests to date"
                        value={endDate}
                        onChange={(event) => {
                            setEndDate(event.target.value);
                            applyFilters({ end_date: event.target.value });
                        }}
                    />
                    {hasActiveFilters && (
                        <Button
                            type="button"
                            variant="outline"
                            onClick={() => {
                                setEmployeeId('');
                                setStatusFilter('');
                                setStartDate('');
                                setEndDate('');
                                router.get('/leave-requests', {}, { preserveScroll: true });
                            }}
                        >
                            Reset Filters
                        </Button>
                    )}
                </div>

                <div className="overflow-hidden rounded-xl border border-border/60 bg-card shadow-sm">
                    <table className="w-full text-left text-sm">
                        <thead className="border-b border-border bg-muted/40 text-muted-foreground">
                            <tr>
                                <th className="px-4 py-3 font-medium">Employee</th>
                                <th className="px-4 py-3 font-medium">Leave Type</th>
                                <th className="px-4 py-3 font-medium">Duration</th>
                                <th className="px-4 py-3 font-medium">Total Days</th>
                                <th className="px-4 py-3 font-medium">Status</th>
                                <th className="px-4 py-3 text-right font-medium">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            {requests.data.length === 0 ? (
                                <tr>
                                    <td
                                        colSpan={6}
                                        className="px-4 py-10 text-center text-muted-foreground"
                                    >
                                        No leave requests submitted yet.
                                    </td>
                                </tr>
                            ) : (
                                requests.data.map((row) => (
                                    <tr
                                        key={row.id}
                                        className="border-b border-border last:border-0"
                                    >
                                        <td className="px-4 py-3">
                                            <div>
                                                <div className="font-medium">
                                                    {row.employee?.user?.name ?? 'Unknown'}
                                                </div>
                                                <div className="text-xs text-muted-foreground">
                                                    {row.employee?.employee_code}
                                                </div>
                                            </div>
                                        </td>
                                        <td className="px-4 py-3 font-medium text-foreground">
                                            {row.leave_type?.leave_name}
                                        </td>
                                        <td className="px-4 py-3 text-muted-foreground">
                                            {formatDate(row.start_date)} - {formatDate(row.end_date)}
                                        </td>
                                        <td className="px-4 py-3 font-medium text-foreground">
                                            {row.total_days} {row.total_days === 1 ? 'Day' : 'Days'}
                                        </td>
                                        <td className="px-4 py-3">
                                            <span className={`inline-flex items-center rounded-full px-2 py-0.5 text-xs font-medium ${
                                                row.status === 'approved' ? 'bg-green-100 text-green-700' :
                                                row.status === 'rejected' ? 'bg-red-100 text-red-700' :
                                                row.status === 'cancelled' ? 'bg-gray-100 text-gray-700' :
                                                'bg-blue-100 text-blue-700'
                                            }`}>
                                                {row.status.charAt(0).toUpperCase() + row.status.slice(1)}
                                            </span>
                                        </td>
                                        <td className="px-4 py-3 text-right">
                                            <div className="flex justify-end gap-1.5">
                                                <Button variant="ghost" size="sm" asChild>
                                                    <Link href={show.url(row.id)}>
                                                        View
                                                    </Link>
                                                </Button>
                                                <Button variant="outline" size="sm" asChild>
                                                    <Link href={`/leave-requests/${row.id}/edit`}>
                                                        <Edit2 className="mr-1 size-3" />
                                                        Edit
                                                    </Link>
                                                </Button>
                                                {row.status === 'applied' && (
                                                    <>
                                                        <Button variant="outline" size="sm" onClick={() => handleStatusUpdate(row.id, 'rejected')}>
                                                            <X className="mr-1 size-3" />
                                                            Reject
                                                        </Button>
                                                        <Button variant="default" size="sm" onClick={() => handleStatusUpdate(row.id, 'approved')}>
                                                            <Check className="mr-1 size-3" />
                                                            Approve
                                                        </Button>
                                                    </>
                                                )}
                                                {(row.status === 'approved' || row.status === 'applied') && (
                                                    <Button variant="destructive" size="sm" onClick={() => handleCancel(row.id)}>
                                                        <Ban className="mr-1 size-3" />
                                                        Cancel
                                                    </Button>
                                                )}
                                            </div>
                                        </td>
                                    </tr>
                                ))
                            )}
                        </tbody>
                    </table>
                </div>

                {requests.links.length > 3 && (
                    <div className="flex flex-wrap gap-2">
                        {requests.links.map((link, i) =>
                            link.url ? (
                                <Link
                                    key={i}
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
                                    key={i}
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

LeaveRequestsIndex.layout = {
    breadcrumbs: [
        { title: 'Dashboard', href: dashboard() },
        { title: 'Leave Requests', href: index.url() },
    ],
};
