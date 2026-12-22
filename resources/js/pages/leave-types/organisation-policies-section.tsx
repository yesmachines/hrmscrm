import { Copy, Plus, Trash2 } from 'lucide-react';
import type { ReactNode } from 'react';
import { useState } from 'react';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import type {
    ExclusionRuleOptions,
    LeavePolicyItem,
    OrganisationOption,
} from './types';

export type TierFormValue = {
    from_day: string;
    to_day: string;
    pay_percentage: string;
};

export type OrgPolicyFormState = {
    enabled: boolean;
    organisation_id: number;
    annual_limit: string;
    allow_once: string;
    allow_balance: string;
    requires_document_after_days: string;
    minimum_service_months: string;
    requires_weekend_document: string;
    requires_handover: string;
    carry_forward_weeks: string;
    encashment: string;
    requires_attachment: string;
    probation_applicable: string;
    exclude_rules: Record<string, boolean>;
    tiers: TierFormValue[];
    remarks: string;
};

const fieldClass =
    'h-10 w-full rounded-lg border border-input bg-white px-3 text-sm shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/30';

function Field({
    label,
    name,
    error,
    children,
}: {
    label: string;
    name: string;
    error?: string;
    children: ReactNode;
}) {
    return (
        <div className="grid gap-2">
            <Label htmlFor={name}>{label}</Label>
            {children}
            <InputError message={error} />
        </div>
    );
}

function YesNoSelect({
    name,
    value,
    onChange,
}: {
    name: string;
    value: string;
    onChange: (value: string) => void;
}) {
    return (
        <select
            id={name}
            name={name}
            value={value}
            onChange={(event) => onChange(event.target.value)}
            className={fieldClass}
        >
            <option value="1">Yes</option>
            <option value="0">No</option>
        </select>
    );
}

export function createEmptyOrgPolicyState(
    organisationId: number,
    enabled = false,
): OrgPolicyFormState {
    return {
        enabled,
        organisation_id: organisationId,
        annual_limit: '',
        allow_once: '0',
        allow_balance: '1',
        requires_document_after_days: '',
        minimum_service_months: '',
        requires_weekend_document: '0',
        requires_handover: '0',
        carry_forward_weeks: '',
        encashment: '0',
        requires_attachment: '0',
        probation_applicable: '0',
        exclude_rules: {},
        tiers: [],
        remarks: '',
    };
}

export function orgPolicyStateFromItem(
    item: LeavePolicyItem,
    exclusionRuleOptions: ExclusionRuleOptions,
): OrgPolicyFormState {
    const savedRules =
        item.exclude_rules && !Array.isArray(item.exclude_rules)
            ? item.exclude_rules
            : {};
    const excludeRules: Record<string, boolean> = {};

    for (const key of Object.keys(exclusionRuleOptions)) {
        const raw = savedRules[key];

        if (raw === true || raw === 1 || raw === '1') {
            excludeRules[key] = true;
        }
    }

    return {
        enabled: true,
        organisation_id: item.organisation_id,
        annual_limit:
            item.annual_limit !== null && item.annual_limit !== undefined
                ? String(item.annual_limit)
                : '',
        allow_once: String(item.allow_once ?? 0),
        allow_balance: String(item.allow_balance ?? 1),
        requires_document_after_days:
            item.requires_document_after_days !== null &&
            item.requires_document_after_days !== undefined
                ? String(item.requires_document_after_days)
                : '',
        minimum_service_months:
            item.minimum_service_months !== null &&
            item.minimum_service_months !== undefined
                ? String(item.minimum_service_months)
                : '',
        requires_weekend_document: String(item.requires_weekend_document ?? 0),
        requires_handover: String(item.requires_handover ?? 0),
        carry_forward_weeks:
            item.carry_forward_weeks !== null &&
            item.carry_forward_weeks !== undefined
                ? String(item.carry_forward_weeks)
                : '',
        encashment: String(item.encashment ?? 0),
        requires_attachment: String(item.requires_attachment ?? 0),
        probation_applicable: String(item.probation_applicable ?? 0),
        exclude_rules: excludeRules,
        tiers: (item.tiers ?? []).map((tier) => ({
            from_day: String(tier.from_day),
            to_day: String(tier.to_day),
            pay_percentage: String(tier.pay_percentage),
        })),
        remarks: item.remarks ?? '',
    };
}

type Props = {
    organisations: OrganisationOption[];
    policiesByOrgId: Record<number, OrgPolicyFormState>;
    submissionIndexByOrgId: Record<number, number>;
    exclusionRuleOptions: ExclusionRuleOptions;
    errors: Record<string, string>;
    onChangePolicy: (organisationId: number, next: OrgPolicyFormState) => void;
    onCopyToActiveOrganisations: (sourceOrganisationId: number) => void;
};

export default function OrganisationPoliciesSection({
    organisations,
    policiesByOrgId,
    submissionIndexByOrgId,
    exclusionRuleOptions,
    errors,
    onChangePolicy,
    onCopyToActiveOrganisations,
}: Props) {
    const [selectedOrgId, setSelectedOrgId] = useState<number>(() => {
        const firstEnabled = organisations.find(
            (org) => policiesByOrgId[org.id]?.enabled,
        );

        return firstEnabled?.id ?? organisations[0]?.id ?? 0;
    });

    const activeOrg =
        organisations.find((org) => org.id === selectedOrgId) ??
        organisations[0];

    if (!activeOrg) {
        return (
            <section className="rounded-2xl border border-border bg-white p-5 shadow-sm">
                <h3 className="text-sm font-semibold tracking-tight text-foreground">
                    Organisation policies
                </h3>
                <p className="mt-1 text-sm text-muted-foreground">
                    No organisations found. Create an organisation first to
                    configure leave policies.
                </p>
            </section>
        );
    }

    const policy =
        policiesByOrgId[activeOrg.id] ??
        createEmptyOrgPolicyState(activeOrg.id);
    const submissionIndex = submissionIndexByOrgId[activeOrg.id];
    const errorPrefix =
        submissionIndex !== undefined ? `policies.${submissionIndex}.` : '';

    const fieldError = (suffix: string): string | undefined =>
        errorPrefix ? errors[`${errorPrefix}${suffix}`] : undefined;

    const orgHasError = (organisationId: number): boolean => {
        const index = submissionIndexByOrgId[organisationId];

        if (index === undefined) {
            return false;
        }

        const prefix = `policies.${index}.`;

        return Object.keys(errors).some((key) => key.startsWith(prefix));
    };

    const updateField = <K extends keyof OrgPolicyFormState>(
        field: K,
        value: OrgPolicyFormState[K],
    ) => {
        onChangePolicy(activeOrg.id, {
            ...policy,
            [field]: value,
        });
    };

    const updateTier = (
        index: number,
        field: keyof TierFormValue,
        value: string,
    ) => {
        const nextTiers = policy.tiers.map((tier, tierIndex) =>
            tierIndex === index ? { ...tier, [field]: value } : tier,
        );
        updateField('tiers', nextTiers);
    };

    const activeOrgCount = organisations.filter((o) => o.status === 1).length;
    const enabledCount = organisations.filter(
        (o) => policiesByOrgId[o.id]?.enabled,
    ).length;

    return (
        <section className="space-y-5 rounded-2xl border border-border bg-white p-5 shadow-sm">
            <div className="flex flex-wrap items-start justify-between gap-3">
                <div>
                    <h3 className="text-sm font-semibold tracking-tight text-foreground">
                        Organisation policies
                    </h3>
                    <p className="mt-0.5 text-xs text-muted-foreground">
                        One policy per organisation ({enabledCount} of{' '}
                        {organisations.length} configured)
                    </p>
                </div>
                {errors.policies && <InputError message={errors.policies} />}
            </div>

            <div className="flex flex-wrap gap-2 border-b border-border pb-3">
                {organisations.map((org) => {
                    const orgPolicy = policiesByOrgId[org.id];
                    const isSelected = org.id === activeOrg.id;
                    const isEnabled = Boolean(orgPolicy?.enabled);
                    const hasError = orgHasError(org.id);

                    return (
                        <button
                            key={org.id}
                            type="button"
                            onClick={() => setSelectedOrgId(org.id)}
                            className={`inline-flex items-center gap-2 rounded-lg border px-3 py-2 text-xs font-medium transition-colors ${
                                isSelected
                                    ? 'border-primary bg-primary text-primary-foreground'
                                    : hasError
                                      ? 'border-destructive/60 bg-destructive/5 text-destructive hover:bg-destructive/10'
                                      : 'border-border bg-muted/30 text-foreground hover:bg-muted'
                            }`}
                        >
                            <span>{org.name}</span>
                            <span
                                className={`rounded-full px-1.5 py-0.5 text-[10px] font-semibold ${
                                    isSelected
                                        ? 'bg-white/20 text-primary-foreground'
                                        : isEnabled
                                          ? 'bg-emerald-100 text-emerald-800'
                                          : 'bg-slate-200 text-slate-600'
                                }`}
                            >
                                {isEnabled ? 'Active' : 'None'}
                            </span>
                        </button>
                    );
                })}
            </div>

            <div className="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-border bg-muted/20 p-3.5">
                <label
                    htmlFor={`org_policy_enabled_${activeOrg.id}`}
                    className="flex cursor-pointer items-center gap-2.5 text-sm font-medium text-foreground"
                >
                    <input
                        id={`org_policy_enabled_${activeOrg.id}`}
                        type="checkbox"
                        checked={policy.enabled}
                        onChange={(event) =>
                            updateField('enabled', event.target.checked)
                        }
                        className="size-4 rounded border-border text-primary focus:ring-primary"
                    />
                    <span>Enable policy for {activeOrg.name}</span>
                </label>

                {policy.enabled && activeOrgCount > 1 && (
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        onClick={() =>
                            onCopyToActiveOrganisations(activeOrg.id)
                        }
                    >
                        <Copy className="size-3.5" />
                        Copy to all active organisations
                    </Button>
                )}
            </div>

            {!policy.enabled ? (
                <p className="rounded-xl border border-dashed border-border px-4 py-6 text-center text-sm text-muted-foreground">
                    No leave policy configured for {activeOrg.name}. Enable the
                    toggle above to configure allocation and rules for this
                    organisation.
                </p>
            ) : (
                <div className="grid gap-4 sm:grid-cols-2">
                    <Field
                        label="Annual limit"
                        name={`annual_limit_${activeOrg.id}`}
                        error={fieldError('annual_limit')}
                    >
                        <Input
                            id={`annual_limit_${activeOrg.id}`}
                            type="number"
                            min={0}
                            step={1}
                            value={policy.annual_limit}
                            onChange={(event) =>
                                updateField('annual_limit', event.target.value)
                            }
                        />
                    </Field>

                    <Field
                        label="Allow once"
                        name={`allow_once_${activeOrg.id}`}
                        error={fieldError('allow_once')}
                    >
                        <YesNoSelect
                            name={`allow_once_${activeOrg.id}`}
                            value={policy.allow_once}
                            onChange={(value) =>
                                updateField('allow_once', value)
                            }
                        />
                    </Field>

                    <Field
                        label="Allow balance"
                        name={`allow_balance_${activeOrg.id}`}
                        error={fieldError('allow_balance')}
                    >
                        <YesNoSelect
                            name={`allow_balance_${activeOrg.id}`}
                            value={policy.allow_balance}
                            onChange={(value) =>
                                updateField('allow_balance', value)
                            }
                        />
                    </Field>

                    <Field
                        label="Requires document after days"
                        name={`requires_document_after_days_${activeOrg.id}`}
                        error={fieldError('requires_document_after_days')}
                    >
                        <Input
                            id={`requires_document_after_days_${activeOrg.id}`}
                            type="number"
                            min={0}
                            value={policy.requires_document_after_days}
                            onChange={(event) =>
                                updateField(
                                    'requires_document_after_days',
                                    event.target.value,
                                )
                            }
                        />
                    </Field>

                    <Field
                        label="Minimum service months"
                        name={`minimum_service_months_${activeOrg.id}`}
                        error={fieldError('minimum_service_months')}
                    >
                        <Input
                            id={`minimum_service_months_${activeOrg.id}`}
                            type="number"
                            min={0}
                            value={policy.minimum_service_months}
                            onChange={(event) =>
                                updateField(
                                    'minimum_service_months',
                                    event.target.value,
                                )
                            }
                        />
                    </Field>

                    <Field
                        label="Requires weekend document"
                        name={`requires_weekend_document_${activeOrg.id}`}
                        error={fieldError('requires_weekend_document')}
                    >
                        <YesNoSelect
                            name={`requires_weekend_document_${activeOrg.id}`}
                            value={policy.requires_weekend_document}
                            onChange={(value) =>
                                updateField('requires_weekend_document', value)
                            }
                        />
                    </Field>

                    <Field
                        label="Requires handover"
                        name={`requires_handover_${activeOrg.id}`}
                        error={fieldError('requires_handover')}
                    >
                        <YesNoSelect
                            name={`requires_handover_${activeOrg.id}`}
                            value={policy.requires_handover}
                            onChange={(value) =>
                                updateField('requires_handover', value)
                            }
                        />
                    </Field>

                    <Field
                        label="Carry forward weeks (optional)"
                        name={`carry_forward_weeks_${activeOrg.id}`}
                        error={fieldError('carry_forward_weeks')}
                    >
                        <Input
                            id={`carry_forward_weeks_${activeOrg.id}`}
                            type="number"
                            min={1}
                            step={1}
                            value={policy.carry_forward_weeks}
                            onChange={(event) =>
                                updateField(
                                    'carry_forward_weeks',
                                    event.target.value,
                                )
                            }
                        />
                    </Field>

                    <Field
                        label="Encashment"
                        name={`encashment_${activeOrg.id}`}
                        error={fieldError('encashment')}
                    >
                        <YesNoSelect
                            name={`encashment_${activeOrg.id}`}
                            value={policy.encashment}
                            onChange={(value) =>
                                updateField('encashment', value)
                            }
                        />
                    </Field>

                    <Field
                        label="Requires attachment"
                        name={`requires_attachment_${activeOrg.id}`}
                        error={fieldError('requires_attachment')}
                    >
                        <YesNoSelect
                            name={`requires_attachment_${activeOrg.id}`}
                            value={policy.requires_attachment}
                            onChange={(value) =>
                                updateField('requires_attachment', value)
                            }
                        />
                    </Field>

                    <Field
                        label="Probation applicable"
                        name={`probation_applicable_${activeOrg.id}`}
                        error={fieldError('probation_applicable')}
                    >
                        <YesNoSelect
                            name={`probation_applicable_${activeOrg.id}`}
                            value={policy.probation_applicable}
                            onChange={(value) =>
                                updateField('probation_applicable', value)
                            }
                        />
                    </Field>

                    <fieldset className="space-y-3 sm:col-span-2">
                        <legend className="text-sm font-medium">
                            Exclusion rules
                        </legend>
                        <div className="space-y-3 rounded-lg border border-border p-4">
                            {Object.entries(exclusionRuleOptions).map(
                                ([key, rule]) => (
                                    <label
                                        key={key}
                                        htmlFor={`exclude_rules_${activeOrg.id}_${key}`}
                                        className="flex items-start gap-3"
                                    >
                                        <input
                                            id={`exclude_rules_${activeOrg.id}_${key}`}
                                            type="checkbox"
                                            checked={Boolean(
                                                policy.exclude_rules[key],
                                            )}
                                            onChange={(event) =>
                                                updateField('exclude_rules', {
                                                    ...policy.exclude_rules,
                                                    [key]: event.target.checked,
                                                })
                                            }
                                            className="mt-0.5 size-4 shrink-0 rounded border-border text-primary focus:ring-primary"
                                        />
                                        <span className="space-y-1">
                                            <span className="block text-sm font-medium">
                                                {rule.label}
                                            </span>
                                            <span className="block text-xs text-muted-foreground">
                                                {rule.description}
                                            </span>
                                        </span>
                                    </label>
                                ),
                            )}
                        </div>
                        <InputError message={fieldError('exclude_rules')} />
                        {Object.entries(exclusionRuleOptions).map(([key]) =>
                            fieldError(`exclude_rules.${key}`) ? (
                                <InputError
                                    key={key}
                                    message={fieldError(`exclude_rules.${key}`)}
                                />
                            ) : null,
                        )}
                    </fieldset>

                    <div className="space-y-4 rounded-xl border border-border p-4 sm:col-span-2">
                        <div className="flex flex-wrap items-start justify-between gap-3">
                            <div>
                                <h4 className="text-sm font-semibold text-foreground">
                                    Pay tiers (optional)
                                </h4>
                                <p className="mt-1 text-xs text-muted-foreground">
                                    Add day ranges and pay percentages for this
                                    policy, or leave empty.
                                </p>
                            </div>
                            <Button
                                type="button"
                                variant="outline"
                                onClick={() =>
                                    updateField('tiers', [
                                        ...policy.tiers,
                                        {
                                            from_day: '',
                                            to_day: '',
                                            pay_percentage: '',
                                        },
                                    ])
                                }
                            >
                                <Plus className="size-4" />
                                Add tier
                            </Button>
                        </div>

                        <InputError message={fieldError('tiers')} />

                        {policy.tiers.length === 0 ? (
                            <p className="text-sm text-muted-foreground">
                                No pay tiers configured.
                            </p>
                        ) : (
                            <div className="space-y-3">
                                {policy.tiers.map((tier, index) => (
                                    <div
                                        key={index}
                                        className="grid gap-3 rounded-lg border border-border p-3 sm:grid-cols-[1fr_1fr_1fr_auto]"
                                    >
                                        <Field
                                            label="From day"
                                            name={`tiers_${activeOrg.id}_${index}_from_day`}
                                            error={fieldError(
                                                `tiers.${index}.from_day`,
                                            )}
                                        >
                                            <Input
                                                id={`tiers_${activeOrg.id}_${index}_from_day`}
                                                type="number"
                                                min={1}
                                                step={1}
                                                placeholder="1"
                                                value={tier.from_day}
                                                onChange={(event) =>
                                                    updateTier(
                                                        index,
                                                        'from_day',
                                                        event.target.value,
                                                    )
                                                }
                                            />
                                        </Field>

                                        <Field
                                            label="To day"
                                            name={`tiers_${activeOrg.id}_${index}_to_day`}
                                            error={fieldError(
                                                `tiers.${index}.to_day`,
                                            )}
                                        >
                                            <Input
                                                id={`tiers_${activeOrg.id}_${index}_to_day`}
                                                type="number"
                                                min={1}
                                                step={1}
                                                placeholder="15"
                                                value={tier.to_day}
                                                onChange={(event) =>
                                                    updateTier(
                                                        index,
                                                        'to_day',
                                                        event.target.value,
                                                    )
                                                }
                                            />
                                        </Field>

                                        <Field
                                            label="Pay percentage"
                                            name={`tiers_${activeOrg.id}_${index}_pay_percentage`}
                                            error={fieldError(
                                                `tiers.${index}.pay_percentage`,
                                            )}
                                        >
                                            <Input
                                                id={`tiers_${activeOrg.id}_${index}_pay_percentage`}
                                                type="number"
                                                min={0}
                                                max={100}
                                                step={0.01}
                                                placeholder="100"
                                                value={tier.pay_percentage}
                                                onChange={(event) =>
                                                    updateTier(
                                                        index,
                                                        'pay_percentage',
                                                        event.target.value,
                                                    )
                                                }
                                            />
                                        </Field>

                                        <div className="flex items-end">
                                            <Button
                                                type="button"
                                                variant="outline"
                                                aria-label={`Remove tier ${index + 1}`}
                                                onClick={() =>
                                                    updateField(
                                                        'tiers',
                                                        policy.tiers.filter(
                                                            (_, tierIndex) =>
                                                                tierIndex !==
                                                                index,
                                                        ),
                                                    )
                                                }
                                            >
                                                <Trash2 className="size-4" />
                                                Remove
                                            </Button>
                                        </div>
                                    </div>
                                ))}
                            </div>
                        )}
                    </div>

                    <div className="sm:col-span-2">
                        <Field
                            label="Remarks"
                            name={`remarks_${activeOrg.id}`}
                            error={fieldError('remarks')}
                        >
                            <textarea
                                id={`remarks_${activeOrg.id}`}
                                rows={3}
                                value={policy.remarks}
                                onChange={(event) =>
                                    updateField('remarks', event.target.value)
                                }
                                className="min-h-20 w-full rounded-lg border border-input bg-white px-3 py-2 text-sm shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/30"
                            />
                        </Field>
                    </div>
                </div>
            )}
        </section>
    );
}
