import { Head, Link, router } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import { useState } from 'react';
import OrganisationController from '@/actions/App/Http/Controllers/Organisation/OrganisationController';
import Heading from '@/components/heading';
import RowActionsMenu from '@/components/row-actions-menu';
import SearchInput from '@/components/search-input';
import StatusToggle from '@/components/status-toggle';
import { Button } from '@/components/ui/button';
import { dashboard } from '@/routes';

type OrganisationRow = {
    id: number;
    org_name: string;
    short_name: string;
    logo: string | null;
    status: number;
};

type PaginatedOrganisations = {
    data: OrganisationRow[];
    links: { url: string | null; label: string; active: boolean }[];
};

export default function OrganisationsIndex({
    organisations,
    canDelete,
    filters = {},
}: {
    organisations: PaginatedOrganisations;
    canDelete: boolean;
    filters?: { search?: string };
}) {
    const [search, setSearch] = useState(filters.search ?? '');

    return (
        <>
            <Head title="Organisations" />

            <div className="mx-auto flex w-full max-w-full flex-1 flex-col gap-6 p-6 md:p-8 2xl:max-w-[1600px]">
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <Heading
                        title="Organisations"
                        description="Manage companies and organisation records"
                    />
                    <div className="flex w-full flex-wrap items-center gap-3 sm:w-auto">
                        <SearchInput
                            value={search}
                            onChange={setSearch}
                            onSearch={(value) => {
                                router.get(
                                    OrganisationController.index.url(),
                                    value ? { search: value } : {},
                                    { preserveState: true, replace: true },
                                );
                            }}
                            placeholder="Search organisations..."
                        />
                        <Button asChild>
                            <Link
                                href={OrganisationController.create.url()}
                                prefetch
                            >
                                <Plus className="size-4" />
                                Add organisation
                            </Link>
                        </Button>
                    </div>
                </div>

                <div className="overflow-hidden rounded-xl border border-border/60 bg-card shadow-sm">
                    <table className="w-full text-left text-sm">
                        <thead className="border-b border-border bg-muted/40 text-muted-foreground">
                            <tr>
                                <th className="px-4 py-3 font-medium">Logo</th>
                                <th className="px-4 py-3 font-medium">Name</th>
                                <th className="px-4 py-3 font-medium">
                                    Short name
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
                            {organisations.data.length === 0 ? (
                                <tr>
                                    <td
                                        colSpan={5}
                                        className="px-4 py-10 text-center text-muted-foreground"
                                    >
                                        No organisations found.{' '}
                                        <Link
                                            href={OrganisationController.create.url()}
                                            className="font-medium text-primary hover:underline"
                                        >
                                            Create one
                                        </Link>
                                    </td>
                                </tr>
                            ) : (
                                organisations.data.map((row) => (
                                    <tr
                                        key={row.id}
                                        className="border-b border-border last:border-0"
                                    >
                                        <td className="px-4 py-3">
                                            {row.logo ? (
                                                <img
                                                    src={row.logo}
                                                    alt=""
                                                    className="h-10 w-10 rounded-md border border-border bg-muted/30 object-contain"
                                                />
                                            ) : (
                                                <span className="text-muted-foreground">
                                                    —
                                                </span>
                                            )}
                                        </td>
                                        <td className="px-4 py-3 font-medium">
                                            {row.org_name}
                                        </td>
                                        <td className="px-4 py-3">
                                            {row.short_name}
                                        </td>
                                        <td className="hidden px-4 py-3 sm:table-cell">
                                            <StatusToggle
                                                status={row.status}
                                                url={OrganisationController.updateStatus.url(
                                                    row.id,
                                                )}
                                                label={`${row.org_name} status`}
                                            />
                                        </td>
                                        <td className="px-4 py-3">
                                            <RowActionsMenu
                                                viewHref={OrganisationController.show.url(
                                                    row.id,
                                                )}
                                                editHref={OrganisationController.edit.url(
                                                    row.id,
                                                )}
                                                canDelete={canDelete}
                                                destroyForm={OrganisationController.destroy.form(
                                                    row.id,
                                                )}
                                                deleteTitle="Delete organisation?"
                                                deleteDescription={`This will archive ${row.org_name}. Its record and logo will be retained.`}
                                                deleteConfirmLabel="Delete organisation"
                                            />
                                        </td>
                                    </tr>
                                ))
                            )}
                        </tbody>
                    </table>
                </div>

                {organisations.links.length > 3 && (
                    <div className="flex flex-wrap gap-2">
                        {organisations.links.map((link, index) =>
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

OrganisationsIndex.layout = {
    breadcrumbs: [
        { title: 'Dashboard', href: dashboard() },
        { title: 'Organisations', href: OrganisationController.index.url() },
    ],
};
