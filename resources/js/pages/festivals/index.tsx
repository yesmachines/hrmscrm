import { Head, Link, router } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import { useState } from 'react';
import FestivalController from '@/actions/App/Http/Controllers/Leave/FestivalController';
import Heading from '@/components/heading';
import RowActionsMenu from '@/components/row-actions-menu';
import SearchInput from '@/components/search-input';
import StatusToggle from '@/components/status-toggle';
import { Button } from '@/components/ui/button';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { formatDate } from '@/lib/date-format';
import { dashboard } from '@/routes';

type FestivalRow = {
    id: number;
    name: string;
    is_active: number;
    type: string;
    religion: string | null;
    shortcode: string;
    start_date: string | null;
    end_date: string | null;
};

type PaginatedFestivals = {
    data: FestivalRow[];
    links: { url: string | null; label: string; active: boolean }[];
};

type Filters = {
    search?: string;
    status?: string;
};

export default function FestivalsIndex({
    festivals,
    filters = {},
}: {
    festivals: PaginatedFestivals;
    filters?: Filters;
}) {
    const [search, setSearch] = useState(filters?.search ?? '');
    const [status, setStatus] = useState(filters?.status ?? '');
    const hasActiveFilters = Boolean(search.trim() || status !== '');

    const applyFilters = (overrides: Filters = {}) => {
        router.get(
            FestivalController.index.url(),
            {
                search: overrides.search ?? search,
                status: overrides.status ?? status,
            },
            { preserveState: true, preserveScroll: true, replace: true },
        );
    };

    return (
        <>
            <Head title="Festivals & Holidays" />

            <div className="mx-auto flex w-full max-w-full 2xl:max-w-[1600px] flex-1 flex-col gap-6 p-6 md:p-8">
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <Heading
                        title="Festivals & Holidays"
                        description="Manage festivals, holidays, and their dates"
                    />
                    <Button asChild>
                        <Link href={FestivalController.create.url()} prefetch>
                            <Plus className="size-4" />
                            Add festival or holiday
                        </Link>
                    </Button>
                </div>

                <div className="flex flex-wrap items-center gap-3 rounded-xl border border-border/60 bg-card p-4 shadow-sm">
                    <SearchInput
                        value={search}
                        onChange={setSearch}
                        onSearch={(val) => applyFilters({ search: val })}
                        placeholder="Search by festival name or religion..."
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
                                router.get(FestivalController.index.url(), {}, { preserveScroll: true });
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
                                <th className="px-4 py-3 font-medium">Name</th>
                                <th className="px-4 py-3 font-medium">Type</th>
                                <th className="hidden px-4 py-3 font-medium md:table-cell">
                                    Religion
                                </th>
                                <th className="hidden px-4 py-3 font-medium sm:table-cell">
                                    Shortcode
                                </th>
                                <th className="hidden px-4 py-3 font-medium sm:table-cell">
                                    Dates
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
                            {festivals.data.length === 0 ? (
                                <tr>
                                    <td
                                        colSpan={7}
                                        className="px-4 py-10 text-center text-muted-foreground"
                                    >
                                        No festivals or holidays found.{' '}
                                        <Link
                                            href={FestivalController.create.url()}
                                            className="underline hover:text-foreground"
                                        >
                                            Add one now
                                        </Link>
                                    </td>
                                </tr>
                            ) : (
                                festivals.data.map((row) => (
                                    <tr
                                        key={row.id}
                                        className="border-b border-border/60 transition-colors hover:bg-muted/50"
                                    >
                                        <td className="px-4 py-3 font-medium text-foreground">
                                            {row.name}
                                        </td>
                                        <td className="px-4 py-3">
                                            <span
                                                className={`inline-flex rounded-full px-2 py-0.5 text-xs font-semibold capitalize ${
                                                    row.type === 'festival'
                                                        ? 'bg-purple-100 text-purple-700'
                                                        : 'bg-blue-100 text-blue-700'
                                                }`}
                                            >
                                                {row.type}
                                            </span>
                                        </td>
                                        <td className="hidden px-4 py-3 md:table-cell">
                                            {row.religion ? (
                                                <span className="inline-flex rounded-full bg-slate-100 px-2 py-0.5 text-xs font-medium text-slate-700">
                                                    {row.religion}
                                                </span>
                                            ) : (
                                                <span className="text-xs text-muted-foreground">All</span>
                                            )}
                                        </td>
                                        <td className="hidden px-4 py-3 text-muted-foreground sm:table-cell">
                                            {row.shortcode}
                                        </td>
                                        <td className="px-4 py-3 text-muted-foreground">
                                            {row.type === 'festival' || row.start_date === row.end_date
                                                ? row.start_date
                                                : `${formatDate(row.start_date)} to ${formatDate(row.end_date)}`}
                                        </td>
                                        <td className="px-4 py-3">
                                            <StatusToggle
                                                status={row.is_active}
                                                url={FestivalController.updateStatus.url(row.id)}
                                                label={`${row.name} status`}
                                            />
                                        </td>
                                        <td className="px-4 py-3">
                                            <RowActionsMenu
                                                editHref={FestivalController.edit.url(
                                                    row.id,
                                                )}
                                                destroyForm={FestivalController.destroy.form(
                                                    row.id,
                                                )}
                                                deleteTitle="Delete festival or holiday?"
                                                deleteDescription={`Are you sure you want to delete ${row.name}?`}
                                                deleteConfirmLabel="Delete"
                                            />
                                        </td>
                                    </tr>
                                ))
                            )}
                        </tbody>
                    </table>
                </div>

                {festivals.links.length > 3 && (
                    <div className="flex flex-wrap items-center justify-center gap-1.5 pt-2">
                        {festivals.links.map((link, index) =>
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

FestivalsIndex.layout = {
    breadcrumbs: [
        { title: 'Dashboard', href: dashboard() },
        {
            title: 'Festivals & Holidays',
            href: FestivalController.index.url(),
        },
    ],
};
