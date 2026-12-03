import { useState } from 'react';
import { Head, Link, router } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import Heading from '@/components/heading';
import StatusToggle from '@/components/status-toggle';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { dashboard } from '@/routes';

type BenefitTypeRow = {
    id: number;
    organisation: string | null;
    name: string;
    code: string;
    applies_to: string;
    claim_count: number;
    minimum_service_year: number;
    marital_status: string;
    status: number;
    claim_form_url: string | null;
    requests_count: number | null;
};

type PaginatedBenefitTypes = {
    data: BenefitTypeRow[];
    links: { url: string | null; label: string; active: boolean }[];
};

type Filters = {
    search: string;
    status: string;
};

export default function BenefitTypesIndex({
    benefitTypes,
    filters,
}: {
    benefitTypes: PaginatedBenefitTypes;
    filters: Filters;
}) {
    const [search, setSearch] = useState(filters.search);
    const [status, setStatus] = useState(filters.status);

    const applyFilters = (event: React.FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        router.get(
            '/benefit-types',
            { search, status },
            { preserveState: true, replace: true },
        );
    };

    return (
        <>
            <Head title="Benefit types" />

            <div className="mx-auto flex w-full max-w-full 2xl:max-w-[1600px] flex-1 flex-col gap-6 p-6 md:p-8">
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <Heading
                        title="Benefit types"
                        description="Configure employee and dependent benefit eligibility"
                    />
                    <Button asChild>
                        <Link href="/benefit-types/create">
                            <Plus className="size-4" />
                            Add benefit type
                        </Link>
                    </Button>
                </div>

                <form
                    onSubmit={applyFilters}
                    className="flex flex-wrap items-center gap-3 rounded-2xl border border-border bg-white p-4 shadow-sm"
                >
                    <Input
                        value={search}
                        onChange={(event) => setSearch(event.target.value)}
                        placeholder="Search benefit name or code"
                        className="max-w-sm"
                    />
                    <select
                        value={status}
                        onChange={(event) => setStatus(event.target.value)}
                        className="h-9 rounded-md border border-input bg-background px-3 text-sm"
                    >
                        <option value="">All statuses</option>
                        <option value="1">Active</option>
                        <option value="0">Inactive</option>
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
                                    <th className="px-4 py-3 font-medium">Benefit</th>
                                    <th className="px-4 py-3 font-medium">Organisation</th>
                                    <th className="px-4 py-3 font-medium">Eligibility</th>
                                    <th className="px-4 py-3 font-medium">Annual limit</th>
                                    <th className="px-4 py-3 font-medium">Status</th>
                                    <th className="px-4 py-3 text-right font-medium">Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                {benefitTypes.data.length === 0 ? (
                                    <tr>
                                        <td
                                            colSpan={6}
                                            className="px-4 py-10 text-center text-muted-foreground"
                                        >
                                            No benefit types found.
                                        </td>
                                    </tr>
                                ) : (
                                    benefitTypes.data.map((benefitType) => (
                                        <tr
                                            key={benefitType.id}
                                            className="border-b border-border last:border-0"
                                        >
                                            <td className="px-4 py-3">
                                                <div className="font-medium">
                                                    {benefitType.name}
                                                </div>
                                                <div className="text-xs text-muted-foreground">
                                                    {benefitType.code}
                                                </div>
                                            </td>
                                            <td className="px-4 py-3">
                                                {benefitType.organisation ?? '—'}
                                            </td>
                                            <td className="px-4 py-3 capitalize">
                                                {benefitType.applies_to}
                                                <div className="text-xs text-muted-foreground">
                                                    {benefitType.marital_status} ·{' '}
                                                    {benefitType.minimum_service_year}{' '}
                                                    service years
                                                </div>
                                            </td>
                                            <td className="px-4 py-3">
                                                {benefitType.claim_count} per year
                                            </td>
                                            <td className="px-4 py-3">
                                                <StatusToggle
                                                    status={benefitType.status}
                                                    url={`/benefit-types/${benefitType.id}/status`}
                                                    label={`${benefitType.name} status`}
                                                />
                                            </td>
                                            <td className="px-4 py-3 text-right">
                                                <div className="inline-flex items-center gap-3">
                                                    {benefitType.claim_form_url && (
                                                        <a
                                                            href={benefitType.claim_form_url}
                                                            className="text-sm font-medium text-primary hover:underline"
                                                        >
                                                            Claim form
                                                        </a>
                                                    )}
                                                    <Link
                                                        href={`/benefit-types/${benefitType.id}/edit`}
                                                        className="text-sm font-medium text-primary hover:underline"
                                                    >
                                                        Edit
                                                    </Link>
                                                </div>
                                            </td>
                                        </tr>
                                    ))
                                )}
                            </tbody>
                        </table>
                    </div>
                </div>

                {benefitTypes.links.length > 3 && (
                    <div className="flex flex-wrap gap-2">
                        {benefitTypes.links.map((link, index) =>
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

BenefitTypesIndex.layout = {
    breadcrumbs: [
        { title: 'Dashboard', href: dashboard() },
        { title: 'Benefit types', href: '/benefit-types' },
    ],
};
