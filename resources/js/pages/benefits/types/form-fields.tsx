import { useState } from 'react';
import type { ReactNode } from 'react';
import InputError from '@/components/input-error';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';

type BenefitTypeValues = {
    organisation_id?: number | string | null;
    name?: string | null;
    code?: string | null;
    applies_to?: string | null;
    claim_count?: number | string | null;
    minimum_service_year?: number | string | null;
    marital_status?: string | null;
    allowed_relationships?: string[] | string | null;
    allowed_documents?: string[] | string | null;
    status?: number | string | null;
    claim_form_url?: string | null;
};

type Props = {
    errors: Record<string, string>;
    organisations: { id: number; name: string }[];
    defaults?: BenefitTypeValues;
};

const fieldClass =
    'h-10 w-full rounded-lg border border-input bg-white px-3 text-sm shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/30';

function Field({
    label,
    name,
    required,
    error,
    children,
}: {
    label: string;
    name: string;
    required?: boolean;
    error?: string;
    children: ReactNode;
}) {
    return (
        <div className="grid gap-2">
            <Label htmlFor={name}>
                {label}
                {required && <span className="text-destructive" aria-hidden="true">*</span>}
            </Label>
            {children}
            <InputError message={error} />
        </div>
    );
}

function asText(value: string[] | string | null | undefined): string {
    if (Array.isArray(value)) {
        return value.join(', ');
    }

    return value ?? '';
}

export default function BenefitTypeFormFields({
    errors,
    organisations,
    defaults = {},
}: Props) {
    const [appliesTo, setAppliesTo] = useState(defaults.applies_to ?? 'employee');

    return (
        <section className="space-y-4 rounded-2xl border border-border bg-white p-5 shadow-sm">
            <div>
                <h3 className="text-sm font-semibold tracking-tight text-foreground">
                    Benefit type details
                </h3>
                <p className="mt-0.5 text-xs text-muted-foreground">
                    Configure eligibility, annual limits, required documents, and the claim form.
                </p>
            </div>

            <div className="grid gap-4 sm:grid-cols-2">
                <Field
                    label="Organisation"
                    name="organisation_id"
                    required
                    error={errors.organisation_id}
                >
                    <select
                        id="organisation_id"
                        name="organisation_id"
                        required
                        defaultValue={defaults.organisation_id ?? ''}
                        className={fieldClass}
                    >
                        <option value="" disabled>
                            Select an organisation
                        </option>
                        {organisations.map((organisation) => (
                            <option key={organisation.id} value={organisation.id}>
                                {organisation.name}
                            </option>
                        ))}
                    </select>
                </Field>

                <Field label="Benefit name" name="name" required error={errors.name}>
                    <Input
                        id="name"
                        name="name"
                        required
                        defaultValue={defaults.name ?? ''}
                    />
                </Field>

                <Field label="Code" name="code" required error={errors.code}>
                    <Input
                        id="code"
                        name="code"
                        required
                        maxLength={50}
                        defaultValue={(defaults.code ?? '').toUpperCase()}
                        onChange={(event) => {
                            event.currentTarget.value =
                                event.currentTarget.value.toUpperCase();
                        }}
                    />
                </Field>

                <Field
                    label="Applies to"
                    name="applies_to"
                    required
                    error={errors.applies_to}
                >
                    <select
                        id="applies_to"
                        name="applies_to"
                        required
                        value={appliesTo}
                        onChange={(event) => setAppliesTo(event.target.value)}
                        className={fieldClass}
                    >
                        <option value="employee">Employee</option>
                        <option value="dependent">Dependent</option>
                    </select>
                </Field>

                <Field
                    label="Marital status eligibility"
                    name="marital_status"
                    required
                    error={errors.marital_status}
                >
                    <select
                        id="marital_status"
                        name="marital_status"
                        required
                        defaultValue={defaults.marital_status ?? 'any'}
                        className={fieldClass}
                    >
                        <option value="any">Any</option>
                        <option value="married">Married</option>
                        <option value="unmarried">Unmarried</option>
                    </select>
                </Field>

                <Field
                    label="Annual claim limit"
                    name="claim_count"
                    required
                    error={errors.claim_count}
                >
                    <Input
                        id="claim_count"
                        name="claim_count"
                        type="number"
                        min="1"
                        max="255"
                        required
                        defaultValue={defaults.claim_count ?? 1}
                    />
                </Field>

                <Field
                    label="Minimum service (years)"
                    name="minimum_service_year"
                    required
                    error={errors.minimum_service_year}
                >
                    <Input
                        id="minimum_service_year"
                        name="minimum_service_year"
                        type="number"
                        min="0"
                        required
                        defaultValue={defaults.minimum_service_year ?? 0}
                    />
                </Field>

                <Field label="Status" name="status" required error={errors.status}>
                    <select
                        id="status"
                        name="status"
                        required
                        defaultValue={
                            defaults.status === undefined ||
                            defaults.status === null
                                ? '1'
                                : String(defaults.status)
                        }
                        className={fieldClass}
                    >
                        <option value="1">Active</option>
                        <option value="0">Inactive</option>
                    </select>
                </Field>

                <Field
                    label="Allowed relationships"
                    name="allowed_relationships"
                    required={appliesTo === 'dependent'}
                    error={errors.allowed_relationships}
                >
                    <Input
                        id="allowed_relationships"
                        name="allowed_relationships"
                        aria-required={appliesTo === 'dependent'}
                        placeholder="child, wife, father, mother"
                        defaultValue={asText(defaults.allowed_relationships)}
                    />
                </Field>

                <Field
                    label="Required documents"
                    name="allowed_documents"
                    required
                    error={errors.allowed_documents}
                >
                    <Textarea
                        id="allowed_documents"
                        name="allowed_documents"
                        required
                        rows={3}
                        placeholder={'approved claim form\npassport'}
                        defaultValue={asText(defaults.allowed_documents)}
                    />
                </Field>

                <Field
                    label="Claim form PDF"
                    name="claim_form"
                    error={errors.claim_form}
                >
                    <Input
                        id="claim_form"
                        name="claim_form"
                        type="file"
                        accept="application/pdf"
                        className="h-auto cursor-pointer py-2 file:mr-3 file:rounded-md file:border-0 file:bg-muted file:px-3 file:py-1.5 file:text-sm file:font-medium"
                    />
                    {defaults.claim_form_url && (
                        <a
                            href={defaults.claim_form_url}
                            className="text-sm font-medium text-primary hover:underline"
                        >
                            Download current claim form
                        </a>
                    )}
                </Field>
            </div>
        </section>
    );
}
