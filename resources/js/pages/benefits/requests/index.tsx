import { useState } from 'react';
import { Head, Link, router } from '@inertiajs/react';
import { Eye, Upload, UserPlus } from 'lucide-react';
import Heading from '@/components/heading';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { dashboard } from '@/routes';

type BenefitRequestRow = {
    id: number;
    request_no: string;
    request_date: string;
    status: string;
    amount: string | null;
    currency: string | null;
    is_imported: boolean;
    benefit_type: { name: string | null; code: string | null };
    employee: { name: string; code: string | null };
};

type PaginatedRequests = {
    data: BenefitRequestRow[];
    links: { url: string | null; label: string; active: boolean }[];
};

type Filters = {
    status: string;
    search: string;
};

const statusClass: Record<string, string> = {
    submitted: 'bg-amber-100 text-amber-800',
    approved: 'bg-emerald-100 text-emerald-800',
    rejected: 'bg-rose-100 text-rose-800',
    completed: 'bg-slate-100 text-slate-800',
    cancelled: 'bg-gray-100 text-gray-700',
};

export default function BenefitRequestsIndex({
    requests,
    filters,
}: {
    requests: PaginatedRequests;
    filters: Filters;
}) {
    const [search, setSearch] = useState(filters.search);
    const [status, setStatus] = useState(filters.status);

    const applyFilters = (event: React.FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        router.get(
            '/benefit-requests',
            { search, status },
            { preserveState: true, replace: true },
        );
    };

    return (
        <>
            <Head title="Benefit requests" />

            <div className="mx-auto flex w-full max-w-full 2xl:max-w-[1600px] flex-1 flex-col gap-6 p-6 md:p-8">
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <Heading
                        title="Benefit requests"
                        description="Review employee claims, documents, and payment status"
                    />
                    <div className="flex flex-wrap gap-2">
                        <Button asChild>
                            <Link href="/benefit-requests/create">
                                <UserPlus className="mr-2 size-4" />
                                Apply on behalf
                            </Link>
                        </Button>
                        <Button variant="outline" asChild>
                            <Link href="/benefit-requests/import">
                                <Upload className="mr-2 size-4" />
                                Import current-year history
                            </Link>
                        </Button>
                    </div>
                </div>

                <form
                    onSubmit={applyFilters}
                    className="flex flex-wrap items-center gap-3 rounded-2xl border border-border bg-white p-4 shadow-sm"
                >
                    <Input
                        value={search}
                        onChange={(event) => setSearch(event.target.value)}
                        placeholder="Search request, employee, or benefit"
                        className="max-w-sm"
                    />
                    <select
                        value={status}
                        onChange={(event) => setStatus(event.target.value)}
                        className="h-9 rounded-md border border-input bg-background px-3 text-sm"
                    >
                        <option value="">All statuses</option>
                        <option value="submitted">Submitted</option>
                        <option value="approved">Approved</option>
                        <option value="rejected">Rejected</option>
                        <option value="completed">Completed</option>
                        <option value="cancelled">Cancelled</option>
                    </select>
                    <Button type="submit" variant="secondary" size="sm">
                        Filter
                    </Button>
                </form>

                <div className="overflow-hidden rounded-2xl border border-border bg-white shadow-sm">
                    <div className="overflow-x-auto">
                        <table className="w-full text-left text-sm">
                            <thead className="border-b border-border bg-muted/40 text-muted-foreground">
                                <tr>
                                    <th className="px-4 py-3 font-medium">Request</th>
                                    <th className="px-4 py-3 font-medium">Employee</th>
                                    <th className="px-4 py-3 font-medium">Benefit</th>
                                    <th className="px-4 py-3 font-medium">Date</th>
                                    <th className="px-4 py-3 font-medium">Status</th>
                                    <th className="px-4 py-3 font-medium">Approved amount</th>
                                    <th className="px-4 py-3 text-right font-medium">Action</th>
                                </tr>
                            </thead>
                            <tbody>
                                {requests.data.length === 0 ? (
                                    <tr>
                                        <td
                                            colSpan={7}
                                            className="px-4 py-10 text-center text-muted-foreground"
                                        >
                                            No benefit requests found.
                                        </td>
                                    </tr>
                                ) : (
                                    requests.data.map((benefitRequest) => (
                                        <tr
                                            key={benefitRequest.id}
                                            className="border-b border-border last:border-0"
                                        >
                                            <td className="px-4 py-3 font-mono font-medium">
                                                {benefitRequest.request_no}
                                                {benefitRequest.is_imported && (
                                                    <div className="font-sans text-xs font-normal text-muted-foreground">
                                                        Imported history
                                                    </div>
                                                )}
                                            </td>
                                            <td className="px-4 py-3">
                                                <div className="font-medium">
                                                    {benefitRequest.employee.name}
                                                </div>
                                                <div className="text-xs text-muted-foreground">
                                                    {benefitRequest.employee.code ?? '—'}
                                                </div>
                                            </td>
                                            <td className="px-4 py-3">
                                                <div className="font-medium">
                                                    {benefitRequest.benefit_type.name ?? 'Benefit'}
                                                </div>
                                                <div className="text-xs text-muted-foreground">
                                                    {benefitRequest.benefit_type.code}
                                                </div>
                                            </td>
                                            <td className="px-4 py-3 whitespace-nowrap">
                                                {benefitRequest.request_date}
                                            </td>
                                            <td className="px-4 py-3">
                                                <span
                                                    className={`inline-flex rounded-full px-2.5 py-0.5 text-xs font-semibold capitalize ${statusClass[benefitRequest.status] ?? statusClass.cancelled}`}
                                                >
                                                    {benefitRequest.status}
                                                </span>
                                            </td>
                                            <td className="px-4 py-3">
                                                {benefitRequest.amount
                                                    ? `${benefitRequest.currency ?? ''} ${benefitRequest.amount}`
                                                    : '—'}
                                            </td>
                                            <td className="px-4 py-3 text-right">
                                                <Button variant="outline" size="sm" asChild>
                                                    <Link href={`/benefit-requests/${benefitRequest.id}`}>
                                                        <Eye className="mr-1.5 size-3.5" />
                                                        Review
                                                    </Link>
                                                </Button>
                                            </td>
                                        </tr>
                                    ))
                                )}
                            </tbody>
                        </table>
                    </div>
                </div>

                {requests.links.length > 3 && (
                    <div className="flex flex-wrap gap-2">
                        {requests.links.map((link, index) =>
                            link.url ? (
                                <Link
                                    key={index}
                                    href={link.url}
                                    className={`rounded-md border px-3 py-1.5 text-sm ${
                                        link.active
                                            ? 'border-primary bg-primary text-primary-foreground'
                                            : 'border-border bg-white text-foreground hover:bg-muted'
                                    }`}
                                    dangerouslySetInnerHTML={{ __html: link.label }}
                                />
                            ) : (
                                <span
                                    key={index}
                                    className="rounded-md border border-border px-3 py-1.5 text-sm text-muted-foreground opacity-50"
                                    dangerouslySetInnerHTML={{ __html: link.label }}
                                />
                            ),
                        )}
                    </div>
                )}
            </div>
        </>
    );
}

BenefitRequestsIndex.layout = {
    breadcrumbs: [
        { title: 'Dashboard', href: dashboard() },
        { title: 'Benefit requests', href: '/benefit-requests' },
    ],
};
