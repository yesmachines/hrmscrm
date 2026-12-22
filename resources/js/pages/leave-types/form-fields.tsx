import type { ReactNode } from 'react';
import InputError from '@/components/input-error';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import type { Option } from './types';

export type LeaveTypeFieldValues = {
    leave_name: string;
    code: string;
    is_paid: string;
    requires_approval: string;
    gender: string;
    religion: string;
    status: string;
};

type Props = {
    values: LeaveTypeFieldValues;
    errors: Record<string, string>;
    genderOptions: Option[];
    religionOptions: Option[];
    onChange: <K extends keyof LeaveTypeFieldValues>(
        field: K,
        value: LeaveTypeFieldValues[K],
    ) => void;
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

export default function LeaveTypeFormFields({
    values,
    errors,
    genderOptions,
    religionOptions,
    onChange,
}: Props) {
    return (
        <section className="space-y-4 rounded-2xl border border-border bg-white p-5 shadow-sm">
            <div>
                <h3 className="text-sm font-semibold tracking-tight text-foreground">
                    Leave type details
                </h3>
                <p className="mt-0.5 text-xs text-muted-foreground">
                    Define how this leave type behaves across your company
                </p>
            </div>

            <div className="grid gap-4 sm:grid-cols-2">
                <Field
                    label="Leave name"
                    name="leave_name"
                    error={errors.leave_name}
                >
                    <Input
                        id="leave_name"
                        name="leave_name"
                        required
                        value={values.leave_name}
                        onChange={(event) =>
                            onChange('leave_name', event.target.value)
                        }
                    />
                </Field>

                <Field label="Code" name="code" error={errors.code}>
                    <Input
                        id="code"
                        name="code"
                        required
                        autoCapitalize="characters"
                        value={values.code}
                        onChange={(event) =>
                            onChange('code', event.target.value.toUpperCase())
                        }
                    />
                </Field>

                <Field label="Status" name="status" error={errors.status}>
                    <select
                        id="status"
                        name="status"
                        value={values.status}
                        onChange={(event) =>
                            onChange('status', event.target.value)
                        }
                        className={fieldClass}
                    >
                        <option value="1">Active</option>
                        <option value="0">Inactive</option>
                    </select>
                </Field>

                <Field label="Gender" name="gender" error={errors.gender}>
                    <select
                        id="gender"
                        name="gender"
                        value={values.gender}
                        onChange={(event) =>
                            onChange('gender', event.target.value)
                        }
                        className={fieldClass}
                    >
                        <option value="">Any</option>
                        {genderOptions.map((option) => (
                            <option key={option.value} value={option.value}>
                                {option.label}
                            </option>
                        ))}
                    </select>
                </Field>

                <Field label="Religion" name="religion" error={errors.religion}>
                    <select
                        id="religion"
                        name="religion"
                        value={values.religion}
                        onChange={(event) =>
                            onChange('religion', event.target.value)
                        }
                        className={fieldClass}
                    >
                        <option value="">Any</option>
                        {religionOptions.map((option) => (
                            <option key={option.value} value={option.value}>
                                {option.label}
                            </option>
                        ))}
                    </select>
                </Field>

                <Field label="Is paid" name="is_paid" error={errors.is_paid}>
                    <YesNoSelect
                        name="is_paid"
                        value={values.is_paid}
                        onChange={(value) => onChange('is_paid', value)}
                    />
                </Field>

                <Field
                    label="Requires approval"
                    name="requires_approval"
                    error={errors.requires_approval}
                >
                    <YesNoSelect
                        name="requires_approval"
                        value={values.requires_approval}
                        onChange={(value) =>
                            onChange('requires_approval', value)
                        }
                    />
                </Field>
            </div>
        </section>
    );
}
