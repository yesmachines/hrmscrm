import { Head, Link } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import LeaveTypeController from '@/actions/App/Http/Controllers/Leave/LeaveTypeController';
import Heading from '@/components/heading';
import RowActionsMenu from '@/components/row-actions-menu';
import StatusToggle from '@/components/status-toggle';
import { Button } from '@/components/ui/button';
import { dashboard } from '@/routes';
import type { LeavePolicyItem } from './types';

type LeaveTypeRow = {
    id: number;
    leave_name: string;
    code: string;
    is_paid: number;
    requires_approval: number;
    status: number;
    religion: string | null;
    policies?: LeavePolicyItem[];
};

type PaginatedLeaveTypes = {
    data: LeaveTypeRow[];
    links: { url: string | null; label: string; active: boolean }[];
};

export default function LeaveTypesIndex({
    leaveTypes,
}: {
    leaveTypes: PaginatedLeaveTypes;
}) {
    return (
        <>
            <Head title="Leave types" />

            <div className="mx-auto flex w-full max-w-full flex-1 flex-col gap-6 p-6 md:p-8 2xl:max-w-[1600px]">
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <Heading
                        title="Leave types & policies"
                        description="Manage leave types and per-organisation leave policies"
                    />
                    <Button asChild>
                        <Link href={LeaveTypeController.create.url()} prefetch>
                            <Plus className="size-4" />
                            Add leave type
                        </Link>
                    </Button>
                </div>

                <div className="overflow-hidden rounded-2xl border border-border bg-white shadow-sm">
                    <table className="w-full text-left text-sm">
                        <thead className="border-b border-border bg-muted/40 text-muted-foreground">
                            <tr>
                                <th className="px-4 py-3 font-medium">Name</th>
                                <th className="px-4 py-3 font-medium">Code</th>
                                <th className="hidden px-4 py-3 font-medium sm:table-cell">
                                    Paid
                                </th>
                                <th className="hidden px-4 py-3 font-medium md:table-cell">
                                    Approval
                                </th>
                                <th className="hidden px-4 py-3 font-medium lg:table-cell">
                                    Religion
                                </th>
                                <th className="hidden px-4 py-3 font-medium lg:table-cell">
                                    Organisation policies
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
                            {leaveTypes.data.length === 0 ? (
                                <tr>
                                    <td
                                        colSpan={8}
                                        className="px-4 py-10 text-center text-muted-foreground"
                                    >
                                        No leave types found.{' '}
                                        <Link
                                            href={LeaveTypeController.create.url()}
                                            className="font-medium text-primary hover:underline"
                                        >
                                            Create one
                                        </Link>
                                    </td>
                                </tr>
                            ) : (
                                leaveTypes.data.map((row) => {
                                    const policies = row.policies ?? [];

                                    return (
                                        <tr
                                            key={row.id}
                                            className="border-b border-border last:border-0"
                                        >
                                            <td className="px-4 py-3 font-medium">
                                                {row.leave_name}
                                            </td>
                                            <td className="px-4 py-3">
                                                {row.code}
                                            </td>
                                            <td className="hidden px-4 py-3 sm:table-cell">
                                                {row.is_paid === 1
                                                    ? 'Yes'
                                                    : 'No'}
                                            </td>
                                            <td className="hidden px-4 py-3 md:table-cell">
                                                {row.requires_approval === 1
                                                    ? 'Required'
                                                    : 'Not required'}
                                            </td>
                                            <td className="hidden px-4 py-3 lg:table-cell">
                                                {row.religion ? (
                                                    <span className="inline-flex items-center rounded-full bg-slate-100 px-2.5 py-0.5 text-xs font-medium text-slate-800">
                                                        {row.religion}
                                                    </span>
                                                ) : (
                                                    <span className="text-xs text-muted-foreground">
                                                        Universal
                                                    </span>
                                                )}
                                            </td>
                                            <td className="hidden px-4 py-3 lg:table-cell">
                                                {policies.length === 0 ? (
                                                    <span className="text-xs text-muted-foreground">
                                                        None
                                                    </span>
                                                ) : (
                                                    <div className="flex flex-wrap gap-1.5">
                                                        {policies.map(
                                                            (policy) => (
                                                                <span
                                                                    key={
                                                                        policy.organisation_id
                                                                    }
                                                                    className="inline-flex items-center rounded-full bg-slate-100 px-2.5 py-0.5 text-xs font-medium text-slate-800"
                                                                >
                                                                    {policy
                                                                        .organisation
                                                                        ?.name ??
                                                                        `Org #${policy.organisation_id}`}
                                                                    {policy.annual_limit !==
                                                                    null
                                                                        ? ` (${policy.annual_limit}d)`
                                                                        : ''}
                                                                </span>
                                                            ),
                                                        )}
                                                    </div>
                                                )}
                                            </td>
                                            <td className="hidden px-4 py-3 sm:table-cell">
                                                <StatusToggle
                                                    status={row.status}
                                                    url={LeaveTypeController.updateStatus.url(
                                                        row.id,
                                                    )}
                                                    label={`${row.leave_name} status`}
                                                />
                                            </td>
                                            <td className="px-4 py-3">
                                                <RowActionsMenu
                                                    viewHref={LeaveTypeController.show.url(
                                                        row.id,
                                                    )}
                                                    editHref={LeaveTypeController.edit.url(
                                                        row.id,
                                                    )}
                                                    destroyForm={LeaveTypeController.destroy.form(
                                                        row.id,
                                                    )}
                                                    deleteTitle="Delete leave type?"
                                                    deleteDescription={`This will delete ${row.leave_name} and its organisation policies.`}
                                                    deleteConfirmLabel="Delete leave type"
                                                />
                                            </td>
                                        </tr>
                                    );
                                })
                            )}
                        </tbody>
                    </table>
                </div>

                {leaveTypes.links.length > 3 && (
                    <div className="flex flex-wrap gap-2">
                        {leaveTypes.links.map((link, index) =>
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

LeaveTypesIndex.layout = {
    breadcrumbs: [
        { title: 'Dashboard', href: dashboard() },
        {
            title: 'Leave types & policies',
            href: LeaveTypeController.index.url(),
        },
    ],
};
