import { Link, router } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { useMemo, useState } from 'react';
import LeaveTypeController from '@/actions/App/Http/Controllers/Leave/LeaveTypeController';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import LeaveTypeFormFields from './form-fields';
import type { LeaveTypeFieldValues } from './form-fields';
import OrganisationPoliciesSection, {
    createEmptyOrgPolicyState,
    orgPolicyStateFromItem,
} from './organisation-policies-section';
import type { OrgPolicyFormState } from './organisation-policies-section';
import type {
    ExclusionRuleOptions,
    LeaveTypeRecord,
    Option,
    OrganisationOption,
} from './types';

type Props = {
    mode: 'create' | 'edit';
    leaveType?: LeaveTypeRecord;
    genderOptions: Option[];
    religionOptions: Option[];
    organisations: OrganisationOption[];
    exclusionRuleOptions: ExclusionRuleOptions;
    cancelHref: string;
    submitLabel: string;
};

export default function LeaveTypeForm({
    mode,
    leaveType,
    genderOptions,
    religionOptions,
    organisations,
    exclusionRuleOptions,
    cancelHref,
    submitLabel,
}: Props) {
    const [values, setValues] = useState<LeaveTypeFieldValues>(() => ({
        leave_name: leaveType?.leave_name ?? '',
        code: (leaveType?.code ?? '').toUpperCase(),
        is_paid:
            leaveType?.is_paid !== undefined && leaveType?.is_paid !== null
                ? String(leaveType.is_paid)
                : '1',
        requires_approval:
            leaveType?.requires_approval !== undefined &&
            leaveType?.requires_approval !== null
                ? String(leaveType.requires_approval)
                : '1',
        gender: leaveType?.gender ?? '',
        religion: leaveType?.religion ?? '',
        status:
            leaveType?.status !== undefined && leaveType?.status !== null
                ? String(leaveType.status)
                : '1',
    }));

    const [policiesByOrgId, setPoliciesByOrgId] = useState<
        Record<number, OrgPolicyFormState>
    >(() => {
        const existingByOrg = new Map(
            (leaveType?.policies ?? []).map((p) => [p.organisation_id, p]),
        );
        const initial: Record<number, OrgPolicyFormState> = {};

        for (const org of organisations) {
            const existing = existingByOrg.get(org.id);
            initial[org.id] = existing
                ? orgPolicyStateFromItem(existing, exclusionRuleOptions)
                : createEmptyOrgPolicyState(org.id, false);
        }

        return initial;
    });

    const [errors, setErrors] = useState<Record<string, string>>({});
    const [processing, setProcessing] = useState(false);

    const { enabledPolicies, submissionIndexByOrgId } = useMemo(() => {
        const enabled: OrgPolicyFormState[] = [];
        const indexMap: Record<number, number> = {};

        for (const org of organisations) {
            const policy = policiesByOrgId[org.id];

            if (policy?.enabled) {
                indexMap[org.id] = enabled.length;
                enabled.push(policy);
            }
        }

        return { enabledPolicies: enabled, submissionIndexByOrgId: indexMap };
    }, [organisations, policiesByOrgId]);

    const handleCopyToActiveOrganisations = (sourceOrgId: number) => {
        const source = policiesByOrgId[sourceOrgId];

        if (!source) {
            return;
        }

        setPoliciesByOrgId((current) => {
            const next = { ...current };

            for (const org of organisations) {
                if (org.status !== 1 || org.id === sourceOrgId) {
                    continue;
                }

                next[org.id] = {
                    ...source,
                    organisation_id: org.id,
                    enabled: true,
                    exclude_rules: { ...source.exclude_rules },
                    tiers: source.tiers.map((tier) => ({ ...tier })),
                };
            }

            return next;
        });
    };

    const handleSubmit = (event: FormEvent) => {
        event.preventDefault();

        const payload = {
            ...values,
            policies_present: true,
            policies: enabledPolicies.map((policy) => ({
                organisation_id: policy.organisation_id,
                annual_limit:
                    policy.annual_limit === '' ? null : policy.annual_limit,
                allow_once: policy.allow_once,
                allow_balance: policy.allow_balance,
                requires_document_after_days:
                    policy.requires_document_after_days === ''
                        ? null
                        : policy.requires_document_after_days,
                requires_weekend_document: policy.requires_weekend_document,
                requires_handover: policy.requires_handover,
                carry_forward_weeks:
                    policy.carry_forward_weeks === ''
                        ? null
                        : policy.carry_forward_weeks,
                encashment: policy.encashment,
                remarks: policy.remarks === '' ? null : policy.remarks,
                requires_attachment: policy.requires_attachment,
                probation_applicable: policy.probation_applicable,
                minimum_service_months:
                    policy.minimum_service_months === ''
                        ? null
                        : policy.minimum_service_months,
                exclude_rules_present: true,
                exclude_rules: Object.fromEntries(
                    Object.entries(policy.exclude_rules).filter(
                        ([, checked]) => checked,
                    ),
                ),
                tiers: policy.tiers,
            })),
        };

        const options = {
            preserveScroll: true,
            onStart: () => setProcessing(true),
            onFinish: () => setProcessing(false),
            onError: (validationErrors: Record<string, string>) => {
                setErrors(validationErrors);
            },
        };

        if (mode === 'edit' && leaveType) {
            router.put(
                LeaveTypeController.update.url(leaveType.id),
                payload,
                options,
            );
        } else {
            router.post(LeaveTypeController.store.url(), payload, options);
        }
    };

    return (
        <form onSubmit={handleSubmit} className="space-y-6">
            <LeaveTypeFormFields
                values={values}
                errors={errors}
                genderOptions={genderOptions}
                religionOptions={religionOptions}
                onChange={(field, value) =>
                    setValues((current) => ({ ...current, [field]: value }))
                }
            />

            <OrganisationPoliciesSection
                organisations={organisations}
                policiesByOrgId={policiesByOrgId}
                submissionIndexByOrgId={submissionIndexByOrgId}
                exclusionRuleOptions={exclusionRuleOptions}
                errors={errors}
                onChangePolicy={(organisationId, nextPolicy) =>
                    setPoliciesByOrgId((current) => ({
                        ...current,
                        [organisationId]: nextPolicy,
                    }))
                }
                onCopyToActiveOrganisations={handleCopyToActiveOrganisations}
            />

            <div className="flex items-center justify-end gap-3">
                <Button type="submit" disabled={processing}>
                    {processing && <Spinner />}
                    {submitLabel}
                </Button>
                <Button variant="outline" asChild>
                    <Link href={cancelHref}>Cancel</Link>
                </Button>
            </div>
        </form>
    );
}
