import { Head, Link, setLayoutProps } from '@inertiajs/react';
import type { ReactNode } from 'react';
import LeaveTypeController from '@/actions/App/Http/Controllers/Leave/LeaveTypeController';
import DeleteConfirmDialog from '@/components/delete-confirm-dialog';
import Heading from '@/components/heading';
import { Button } from '@/components/ui/button';
import { dashboard } from '@/routes';
import type { ExclusionRuleOptions, LeaveTypeRecord } from './types';

function Detail({
    label,
    value,
}: {
    label: string;
    value: string | number | null | undefined;
}) {
    const display =
        value !== null && value !== undefined && value !== '' ? value : '—';

    return (
        <div className="space-y-1">
            <dt className="text-xs font-medium tracking-wide text-muted-foreground uppercase">
                {label}
            </dt>
            <dd className="text-sm text-foreground">{display}</dd>
        </div>
    );
}

function Section({ title, children }: { title: string; children: ReactNode }) {
    return (
        <section className="space-y-4 rounded-2xl border border-border bg-white p-5 shadow-sm">
            <h3 className="text-sm font-semibold tracking-tight">{title}</h3>
            <dl className="grid gap-4 sm:grid-cols-2">{children}</dl>
        </section>
    );
}

function yesNo(value: number): string {
    return value === 1 ? 'Yes' : 'No';
}

function formatRuleValue(value: unknown): string {
    if (typeof value === 'boolean') {
        return value ? 'Enabled' : 'Disabled';
    }

    if (typeof value === 'string' || typeof value === 'number') {
        return String(value);
    }

    return JSON.stringify(value) ?? '—';
}

export default function LeaveTypesShow({
    leaveType,
    exclusionRuleOptions,
}: {
    leaveType: LeaveTypeRecord;
    exclusionRuleOptions: ExclusionRuleOptions;
}) {
    setLayoutProps({
        breadcrumbs: [
            { title: 'Dashboard', href: dashboard() },
            {
                title: 'Leave types & policies',
                href: LeaveTypeController.index.url(),
            },
            {
                title: leaveType.leave_name,
                href: LeaveTypeController.show.url(leaveType.id),
            },
        ],
    });

    const policies = leaveType.policies ?? [];

    return (
        <>
            <Head title={leaveType.leave_name} />

            <div className="mx-auto flex w-full max-w-full flex-1 flex-col gap-6 p-6 md:p-8 2xl:max-w-[1600px]">
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <Heading
                        title={leaveType.leave_name}
                        description={leaveType.code}
                    />
                    <div className="flex gap-2">
                        <Button variant="outline" asChild>
                            <Link
                                href={LeaveTypeController.edit.url(
                                    leaveType.id,
                                )}
                                prefetch
                            >
                                Edit
                            </Link>
                        </Button>
                        <DeleteConfirmDialog
                            form={LeaveTypeController.destroy.form(
                                leaveType.id,
                            )}
                            title="Delete leave type?"
                            description={`This will delete ${leaveType.leave_name} and its organisation policies.`}
                            confirmLabel="Delete leave type"
                        />
                    </div>
                </div>

                <Section title="Details">
                    <Detail label="Leave name" value={leaveType.leave_name} />
                    <Detail label="Code" value={leaveType.code} />
                    <Detail
                        label="Status"
                        value={leaveType.status === 1 ? 'Active' : 'Inactive'}
                    />
                    <Detail label="Gender" value={leaveType.gender} />
                    <Detail
                        label="Religion"
                        value={leaveType.religion || 'Any / Universal'}
                    />
                    <Detail label="Is paid" value={yesNo(leaveType.is_paid)} />
                    <Detail
                        label="Requires approval"
                        value={yesNo(leaveType.requires_approval)}
                    />
                </Section>

                <div className="space-y-4">
                    <h3 className="text-sm font-semibold tracking-tight text-foreground">
                        Organisation policies ({policies.length})
                    </h3>

                    {policies.length === 0 ? (
                        <section className="rounded-2xl border border-dashed border-border bg-white p-6 text-center text-sm text-muted-foreground">
                            No organisation policies configured yet.{' '}
                            <Link
                                href={LeaveTypeController.edit.url(
                                    leaveType.id,
                                )}
                                className="font-medium text-primary hover:underline"
                            >
                                Configure policies
                            </Link>
                        </section>
                    ) : (
                        policies.map((policy) => {
                            const excludeEntries =
                                policy.exclude_rules &&
                                !Array.isArray(policy.exclude_rules)
                                    ? Object.entries(policy.exclude_rules)
                                    : [];

                            return (
                                <section
                                    key={policy.organisation_id}
                                    className="space-y-4 rounded-2xl border border-border bg-white p-5 shadow-sm"
                                >
                                    <h4 className="text-sm font-semibold tracking-tight text-foreground">
                                        {policy.organisation?.name ??
                                            `Organisation #${policy.organisation_id}`}
                                    </h4>

                                    <dl className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                                        <Detail
                                            label="Annual limit"
                                            value={policy.annual_limit}
                                        />
                                        <Detail
                                            label="Allow once"
                                            value={yesNo(policy.allow_once)}
                                        />
                                        <Detail
                                            label="Allow balance"
                                            value={yesNo(policy.allow_balance)}
                                        />
                                        <Detail
                                            label="Requires document after days"
                                            value={
                                                policy.requires_document_after_days
                                            }
                                        />
                                        <Detail
                                            label="Minimum service months"
                                            value={
                                                policy.minimum_service_months
                                            }
                                        />
                                        <Detail
                                            label="Requires weekend document"
                                            value={yesNo(
                                                policy.requires_weekend_document,
                                            )}
                                        />
                                        <Detail
                                            label="Requires handover"
                                            value={yesNo(
                                                policy.requires_handover,
                                            )}
                                        />
                                        <Detail
                                            label="Carry forward weeks"
                                            value={policy.carry_forward_weeks}
                                        />
                                        <Detail
                                            label="Encashment"
                                            value={yesNo(policy.encashment)}
                                        />
                                        <Detail
                                            label="Requires attachment"
                                            value={yesNo(
                                                policy.requires_attachment,
                                            )}
                                        />
                                        <Detail
                                            label="Probation applicable"
                                            value={yesNo(
                                                policy.probation_applicable,
                                            )}
                                        />
                                        <Detail
                                            label="Remarks"
                                            value={policy.remarks}
                                        />
                                    </dl>

                                    {excludeEntries.length > 0 && (
                                        <div className="space-y-2 border-t border-border pt-3">
                                            <p className="text-xs font-medium tracking-wide text-muted-foreground uppercase">
                                                Exclusion rules
                                            </p>
                                            <div className="flex flex-wrap gap-2">
                                                {excludeEntries.map(
                                                    ([key, val]) => (
                                                        <span
                                                            key={key}
                                                            className="inline-flex items-center rounded-full bg-slate-100 px-2.5 py-0.5 text-xs font-medium text-slate-800"
                                                        >
                                                            {exclusionRuleOptions[
                                                                key
                                                            ]?.label ?? key}
                                                            :{' '}
                                                            {formatRuleValue(
                                                                val,
                                                            )}
                                                        </span>
                                                    ),
                                                )}
                                            </div>
                                        </div>
                                    )}

                                    {(policy.tiers ?? []).length > 0 && (
                                        <div className="space-y-2 border-t border-border pt-3">
                                            <p className="text-xs font-medium tracking-wide text-muted-foreground uppercase">
                                                Pay tiers
                                            </p>
                                            <div className="overflow-hidden rounded-lg border border-border">
                                                <table className="w-full text-left text-xs">
                                                    <thead className="border-b border-border bg-muted/40 text-muted-foreground">
                                                        <tr>
                                                            <th className="px-3 py-2 font-medium">
                                                                From day
                                                            </th>
                                                            <th className="px-3 py-2 font-medium">
                                                                To day
                                                            </th>
                                                            <th className="px-3 py-2 font-medium">
                                                                Pay %
                                                            </th>
                                                        </tr>
                                                    </thead>
                                                    <tbody>
                                                        {policy.tiers.map(
                                                            (tier, idx) => (
                                                                <tr
                                                                    key={
                                                                        tier.id ??
                                                                        idx
                                                                    }
                                                                    className="border-b border-border last:border-0"
                                                                >
                                                                    <td className="px-3 py-2">
                                                                        {
                                                                            tier.from_day
                                                                        }
                                                                    </td>
                                                                    <td className="px-3 py-2">
                                                                        {
                                                                            tier.to_day
                                                                        }
                                                                    </td>
                                                                    <td className="px-3 py-2">
                                                                        {
                                                                            tier.pay_percentage
                                                                        }
                                                                        %
                                                                    </td>
                                                                </tr>
                                                            ),
                                                        )}
                                                    </tbody>
                                                </table>
                                            </div>
                                        </div>
                                    )}
                                </section>
                            );
                        })
                    )}
                </div>
            </div>
        </>
    );
}
