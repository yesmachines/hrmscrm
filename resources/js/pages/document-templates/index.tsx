import { Head, Link, router } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import { useState } from 'react';
import DocumentTemplateController from '@/actions/App/Http/Controllers/Documents/DocumentTemplateController';
import Heading from '@/components/heading';
import RowActionsMenu from '@/components/row-actions-menu';
import SearchInput from '@/components/search-input';
import StatusToggle from '@/components/status-toggle';
import { Button } from '@/components/ui/button';
import { dashboard } from '@/routes';

type TemplateRow = {
    id: number;
    document_type_id: number;
    organisation_id?: number | null;
    template_name: string;
    template_code: string;
    status: number;
    document_type: { id: number; name: string; code: string } | null;
    organisation?: { id: number; name: string; short_name?: string } | null;
};

type PaginatedTemplates = {
    data: TemplateRow[];
    links: { url: string | null; label: string; active: boolean }[];
};

export default function DocumentTemplatesIndex({
    templates,
    filters = {},
}: {
    templates: PaginatedTemplates;
    filters?: { search?: string };
}) {
    const [search, setSearch] = useState(filters.search ?? '');

    return (
        <>
            <Head title="Document templates" />

            <div className="mx-auto flex w-full max-w-full flex-1 flex-col gap-6 p-6 md:p-8 2xl:max-w-[1600px]">
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <Heading
                        title="Document templates"
                        description="Manage document template records"
                    />
                    <div className="flex w-full flex-wrap items-center gap-3 sm:w-auto">
                        <SearchInput
                            value={search}
                            onChange={setSearch}
                            onSearch={(value) => {
                                router.get(
                                    DocumentTemplateController.index.url(),
                                    value ? { search: value } : {},
                                    { preserveState: true, replace: true },
                                );
                            }}
                            placeholder="Search templates..."
                        />
                        <Button asChild>
                            <Link
                                href={DocumentTemplateController.create.url()}
                                prefetch
                            >
                                <Plus className="size-4" />
                                Add template
                            </Link>
                        </Button>
                    </div>
                </div>

                <div className="overflow-hidden rounded-xl border border-border/60 bg-card shadow-sm">
                    <table className="w-full text-left text-sm">
                        <thead className="border-b border-border bg-muted/40 text-muted-foreground">
                            <tr>
                                <th className="px-4 py-3 font-medium">Name</th>
                                <th className="px-4 py-3 font-medium">Code</th>
                                <th className="hidden px-4 py-3 font-medium md:table-cell">
                                    Document type
                                </th>
                                <th className="hidden px-4 py-3 font-medium lg:table-cell">
                                    Organisation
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
                            {templates.data.length === 0 ? (
                                <tr>
                                    <td
                                        colSpan={6}
                                        className="px-4 py-10 text-center text-muted-foreground"
                                    >
                                        No document templates found.{' '}
                                        <Link
                                            href={DocumentTemplateController.create.url()}
                                            className="font-medium text-primary hover:underline"
                                        >
                                            Create one
                                        </Link>
                                    </td>
                                </tr>
                            ) : (
                                templates.data.map((row) => (
                                    <tr
                                        key={row.id}
                                        className="border-b border-border last:border-0"
                                    >
                                        <td className="px-4 py-3 font-medium text-foreground">
                                            <Link
                                                href={DocumentTemplateController.show.url(
                                                    row.id,
                                                )}
                                                className="font-semibold hover:text-primary hover:underline"
                                            >
                                                {row.template_name}
                                            </Link>
                                        </td>
                                        <td className="px-4 py-3">
                                            <div className="flex items-center gap-2">
                                                <span className="inline-flex items-center gap-1 rounded border border-slate-200 bg-slate-100 px-2 py-0.5 font-mono text-xs font-medium text-slate-700">
                                                    HTML Template
                                                </span>
                                                <span className="text-xs text-muted-foreground">
                                                    (
                                                    {row.template_code
                                                        ? `${row.template_code.length} chars`
                                                        : 'empty'}
                                                    )
                                                </span>
                                            </div>
                                        </td>
                                        <td className="hidden px-4 py-3 md:table-cell">
                                            <span className="inline-flex items-center rounded-full bg-primary/10 px-2 py-0.5 text-xs font-medium text-primary">
                                                {row.document_type?.name ?? '—'}
                                            </span>
                                        </td>
                                        <td className="hidden px-4 py-3 lg:table-cell">
                                            {row.organisation ? (
                                                <span className="inline-flex items-center rounded-md border border-blue-200 bg-blue-50 px-2 py-0.5 text-xs font-medium text-blue-700">
                                                    {row.organisation
                                                        .short_name ||
                                                        row.organisation.name}
                                                </span>
                                            ) : (
                                                <span className="inline-flex items-center rounded-md border border-slate-200 bg-slate-100 px-2 py-0.5 text-xs font-medium text-slate-600">
                                                    All Organisations
                                                </span>
                                            )}
                                        </td>
                                        <td className="hidden px-4 py-3 sm:table-cell">
                                            <StatusToggle
                                                status={row.status}
                                                url={DocumentTemplateController.updateStatus.url(
                                                    row.id,
                                                )}
                                                label={`${row.template_name} status`}
                                            />
                                        </td>
                                        <td className="px-4 py-3">
                                            <RowActionsMenu
                                                viewHref={DocumentTemplateController.show.url(
                                                    row.id,
                                                )}
                                                editHref={DocumentTemplateController.edit.url(
                                                    row.id,
                                                )}
                                                destroyForm={DocumentTemplateController.destroy.form(
                                                    row.id,
                                                )}
                                                deleteTitle="Delete document template?"
                                                deleteDescription={`This will permanently delete ${row.template_name}. This cannot be undone.`}
                                                deleteConfirmLabel="Delete template"
                                            />
                                        </td>
                                    </tr>
                                ))
                            )}
                        </tbody>
                    </table>
                </div>

                {templates.links.length > 3 && (
                    <div className="flex flex-wrap gap-2">
                        {templates.links.map((link, index) =>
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

DocumentTemplatesIndex.layout = {
    breadcrumbs: [
        { title: 'Dashboard', href: dashboard() },
        {
            title: 'Document templates',
            href: DocumentTemplateController.index.url(),
        },
    ],
};
