import { Head, Link, router } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import { useState } from 'react';
import LeavePolicyController from '@/actions/App/Http/Controllers/Leave/LeavePolicyController';
import Heading from '@/components/heading';
import RowActionsMenu from '@/components/row-actions-menu';
import SearchInput from '@/components/search-input';
import { Button } from '@/components/ui/button';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { dashboard } from '@/routes';

type LeavePolicyRow = {
    id: number;
    carry_forward_weeks: number | null;
    encashment: number;
    requires_attachment: number;
    requires_handover: number;
    tiers: {
        id: number;
        from_day: number;
        to_day: number;
        pay_percentage: string;
    }[];
    leave_type: { id: number; name: string; code: string } | null;
    organisation: { id: number; name: string } | null;
};

type PaginatedLeavePolicies = {
    data: LeavePolicyRow[];
    links: { url: string | null; label: string; active: boolean }[];
};

type Filters = {
    search?: string;
    status?: string;
};

export default function LeavePoliciesIndex({
    leavePolicies,
    filters = {},
}: {
    leavePolicies: PaginatedLeavePolicies;
    filters?: Filters;
}) {
    const [search, setSearch] = useState(filters?.search ?? '');
    const [status, setStatus] = useState(filters?.status ?? '');
    const hasActiveFilters = Boolean(search.trim() || status !== '');

    const applyFilters = (overrides: Filters = {}) => {
        router.get(
            LeavePolicyController.index.url(),
            {
                search: overrides.search ?? search,
                status: overrides.status ?? status,
            },
            { preserveState: true, preserveScroll: true, replace: true },
        );
    };

    return (
        <>
            <Head title="Leave policies" />

            <div className="mx-auto flex w-full max-w-full 2xl:max-w-[1600px] flex-1 flex-col gap-6 p-6 md:p-8">
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <Heading
                        title="Leave policies"
                        description="Manage organisation leave policies"
                    />
                    <Button asChild>
                        <Link
                            href={LeavePolicyController.create.url()}
                            prefetch
                        >
                            <Plus className="size-4" />
                            Add leave policy
                        </Link>
                    </Button>
                </div>

                <div className="flex flex-wrap items-center gap-3 rounded-xl border border-border/60 bg-card p-4 shadow-sm">
                    <SearchInput
                        value={search}
                        onChange={setSearch}
                        onSearch={(val) => applyFilters({ search: val })}
                        placeholder="Search by leave type or organisation..."
                        className="relative flex-1 min-w-[220px] max-w-md"
                    />
                    <Select
                        value={status === '' ? 'all' : status}
                        onValueChange={(val) => {
                            const next = val === 'all' ? '' : val;
                            setStatus(next);
                            applyFilters({ status: next });
                        }}
                    >
                        <SelectTrigger aria-label="Status" className="w-40">
                            <SelectValue placeholder="All statuses" />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value="all">All statuses</SelectItem>
                            <SelectItem value="1">Active</SelectItem>
                            <SelectItem value="0">Inactive</SelectItem>
                        </SelectContent>
                    </Select>
                    {hasActiveFilters && (
                        <Button
                            type="button"
                            variant="outline"
                            className="ml-auto"
                            onClick={() => {
                                setSearch('');
                                setStatus('');
                                router.get(LeavePolicyController.index.url(), {}, { preserveScroll: true });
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
                                <th className="px-4 py-3 font-medium">
                                    Leave type
                                </th>
                                <th className="px-4 py-3 font-medium">
                                    Organisation
                                </th>
                                <th className="hidden px-4 py-3 font-medium md:table-cell">
                                    Carry-forward weeks
                                </th>
                                <th className="hidden px-4 py-3 font-medium lg:table-cell">
                                    Handover
                                </th>
                                <th className="hidden px-4 py-3 font-medium lg:table-cell">
                                    Attachment
                                </th>
                                <th className="hidden px-4 py-3 font-medium lg:table-cell">
                                    Pay tiers
                                </th>
                                <th className="px-4 py-3 text-right font-medium">
                                    Actions
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            {leavePolicies.data.length === 0 ? (
                                <tr>
                                    <td
                                        colSpan={7}
                                        className="px-4 py-10 text-center text-muted-foreground"
                                    >
                                        No leave policies found.{' '}
                                        <Link
                                            href={LeavePolicyController.create.url()}
                                            className="font-medium text-primary hover:underline"
                                        >
                                            Create one
                                        </Link>
                                    </td>
                                </tr>
                            ) : (
                                leavePolicies.data.map((row) => (
                                    <tr
                                        key={row.id}
                                        className="border-b border-border last:border-0"
                                    >
                                        <td className="px-4 py-3 font-medium">
                                            {row.leave_type
                                                ? `${row.leave_type.name} (${row.leave_type.code})`
                                                : '—'}
                                        </td>
                                        <td className="px-4 py-3">
                                            {row.organisation?.name ?? '—'}
                                        </td>
                                        <td className="hidden px-4 py-3 md:table-cell">
                                            {row.carry_forward_weeks ?? '—'}
                                        </td>
                                        <td className="hidden px-4 py-3 lg:table-cell">
                                            {row.requires_handover === 1
                                                ? 'Yes'
                                                : 'No'}
                                        </td>
                                        <td className="hidden px-4 py-3 lg:table-cell">
                                            {row.requires_attachment === 1
                                                ? 'Yes'
                                                : 'No'}
                                        </td>
                                        <td className="hidden px-4 py-3 lg:table-cell">
                                            {row.tiers.length > 0
                                                ? `${row.tiers.length} configured`
                                                : '—'}
                                        </td>
                                        <td className="px-4 py-3">
                                            <RowActionsMenu
                                                viewHref={LeavePolicyController.show.url(
                                                    row.id,
                                                )}
                                                editHref={LeavePolicyController.edit.url(
                                                    row.id,
                                                )}
                                                destroyForm={LeavePolicyController.destroy.form(
                                                    row.id,
                                                )}
                                                deleteTitle="Delete leave policy?"
                                                deleteDescription="This will permanently delete this leave policy. This cannot be undone."
                                                deleteConfirmLabel="Delete leave policy"
                                            />
                                        </td>
                                    </tr>
                                ))
                            )}
                        </tbody>
                    </table>
                </div>

                {leavePolicies.links.length > 3 && (
                    <div className="flex flex-wrap gap-2">
                        {leavePolicies.links.map((link, index) =>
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

LeavePoliciesIndex.layout = {
    breadcrumbs: [
        { title: 'Dashboard', href: dashboard() },
        {
            title: 'Leave policies',
            href: LeavePolicyController.index.url(),
        },
    ],
};
