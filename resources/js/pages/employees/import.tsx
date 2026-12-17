import { Form, Head, Link } from '@inertiajs/react';
import { Download, FileSpreadsheet, Upload } from 'lucide-react';
import { useState } from 'react';
import EmployeeController from '@/actions/App/Http/Controllers/Employees/EmployeeController';
import {
    confirmNames,
    confirm,
    discardNames,
    discard,
    errors as downloadErrors,
    logs,
    nameTemplate,
    store,
    storeNames,
    template,
} from '@/actions/App/Http/Controllers/Employees/EmployeeProfileImportController';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { dashboard } from '@/routes';

type Change = { old: unknown; new: unknown };

type Preview = {
    token: string;
    organisationId: number;
    valid: {
        row: number;
        number: string;
        name: string;
        action: 'create' | 'update';
        changes: Record<string, Change>;
    }[];
    errors: { row: number; number: string; message: string }[];
    warnings: {
        row: number;
        number: string;
        name: string;
        column: string;
        reason: string;
    }[];
};

type NamePreview = {
    token: string;
    valid: {
        row: number;
        number: string;
        name: string;
        current_name: string;
        action: 'update' | 'unchanged';
    }[];
    errors: { row: number; number: string; message: string }[];
};

type RoleOption = {
    name: string;
};

const columnValidations = [
    {
        field: 'Employee Reference Number',
        requirement: 'Required',
        validation:
            'Text, up to 255 characters; must be unique. Keep leading zeros.',
    },
    {
        field: 'Original Hire Date',
        requirement: 'Required',
        validation:
            'Date in DD/MM/YYYY format; used to generate the employee code.',
    },
    {
        field: 'Name',
        requirement: 'Required',
        validation: 'Text, up to 255 characters.',
    },
    {
        field: 'Gender',
        requirement: 'Optional',
        validation: 'Male or Female (M/F also accepted).',
    },
    {
        field: 'DOB (as per Passport)',
        requirement: 'Optional',
        validation: 'Date in DD/MM/YYYY format; cannot be in the future.',
    },
    {
        field: 'Personal DOB',
        requirement: 'Optional',
        validation: 'Date in DD/MM/YYYY format; cannot be in the future.',
    },
    {
        field: 'Department',
        requirement: 'Required',
        validation: 'Text, up to 255 characters.',
    },
    {
        field: 'Designation',
        requirement: 'Required',
        validation: 'Text, up to 255 characters.',
    },
    {
        field: 'Employment Status',
        requirement: 'Optional',
        validation:
            'Full Time, Part Time, Contract, or Intern; blank defaults to Full Time.',
    },
    {
        field: 'Marital Status',
        requirement: 'Optional',
        validation: 'Use one of the values listed below.',
    },
    {
        field: 'Highest Educational Qualification',
        requirement: 'Optional',
        validation: 'Use one of the values listed below.',
    },
    {
        field: 'Nationality',
        requirement: 'Optional',
        validation: 'Text, up to 255 characters.',
    },
    {
        field: 'Years of Experience',
        requirement: 'Optional',
        validation:
            'Number from 0 to 80; do not enter a duration such as “12 Years”.',
    },
    {
        field: 'Personal Mail ID',
        requirement: 'Optional',
        validation:
            'Valid email address, up to 255 characters; must be unique if provided.',
    },
    {
        field: 'Home Country Mobile Number',
        requirement: 'Optional',
        validation: '7–20 digits, with an optional leading +.',
    },
    {
        field: 'Office Mobile Number',
        requirement: 'Required',
        validation:
            'International format: + followed by 8–15 digits. Must be unique.',
    },
    {
        field: 'Personal Mobile Number (UAE)',
        requirement: 'Optional',
        validation: '7–20 digits, with an optional leading +.',
    },
    {
        field: 'Address in UAE',
        requirement: 'Optional',
        validation: 'Text, up to 255 characters.',
    },
    {
        field: 'Address in Home Country',
        requirement: 'Optional',
        validation: 'Text, up to 255 characters.',
    },
    {
        field: 'Blood Group',
        requirement: 'Optional',
        validation: 'Text, up to 255 characters.',
    },
    {
        field: 'Emergency Contact Person',
        requirement: 'Optional',
        validation: 'Text, up to 255 characters.',
    },
    {
        field: 'UAE Emergency Contact Relationship with Employee',
        requirement: 'Optional',
        validation: 'Text, up to 255 characters.',
    },
    {
        field: 'Emergency Contact Number UAE',
        requirement: 'Optional',
        validation: '7–20 digits, with an optional leading +.',
    },
    {
        field: 'Home Country Emergency Contact Person Name',
        requirement: 'Optional',
        validation: 'Text, up to 255 characters.',
    },
    {
        field: 'Home Country Emergency Contact Relationship with Employee',
        requirement: 'Optional',
        validation: 'Text, up to 255 characters.',
    },
    {
        field: 'Home Country Emergency Contact Person Contact Number (Regional Code)',
        requirement: 'Optional',
        validation: '7–20 digits, with an optional leading +.',
    },
    {
        field: 'Visa Unit',
        requirement: 'Optional',
        validation: 'Text, up to 255 characters.',
    },
    {
        field: 'Under Visa/Work Permit',
        requirement: 'Optional',
        validation: 'Use one of the values listed below.',
    },
    {
        field: 'Work Email',
        requirement: 'Optional',
        validation:
            'Valid email address, up to 255 characters; must be unique if provided.',
    },
    {
        field: 'Division',
        requirement: 'Optional',
        validation:
            'Match an active division by name or code; unmatched values are left blank.',
    },
    {
        field: 'Office Location',
        requirement: 'Optional',
        validation:
            'Match an active location for the selected organization. If blank, the first available location is used.',
    },
    {
        field: 'Religion',
        requirement: 'Optional',
        validation:
            'Match one of the configured religion options; unmatched values are left blank.',
    },
    {
        field: 'Home Country',
        requirement: 'Optional',
        validation:
            'Match an active country name; unmatched values are left blank.',
    },
    {
        field: 'System Role',
        requirement: 'Optional',
        validation:
            'Must match one of the employee roles listed below; blank defaults to stores.',
    },
] as const;

const allowedValues = [
    { field: 'Gender', values: 'Male, Female, M, F' },
    {
        field: 'Employment Status',
        values: 'Full Time, Part Time, Contract, Intern (blank defaults to Full Time)',
    },
    { field: 'Marital Status', values: 'Single, Married, Divorced, Widowed' },
    {
        field: 'Highest Educational Qualification',
        values: 'Less than High School; High School/Diploma; Secondary School; Technical/Vocational Certificate; Bachelors Degree; Masters Degree; Doctorate',
    },
    { field: 'Under Visa/Work Permit', values: 'Visa, Work Permit' },
] as const;

function formatChangeValue(value: unknown): string {
    if (value === null || value === undefined || value === '') {
        return '—';
    }

    return String(value);
}

export default function EmployeeProfileImport({
    preview,
    previewExpired,
    namePreview,
    namePreviewExpired,
    organisations,
    roles,
}: {
    preview: Preview | null;
    previewExpired: boolean;
    namePreview: NamePreview | null;
    namePreviewExpired: boolean;
    organisations: { id: number; name: string }[];
    roles: RoleOption[];
}) {
    const [organisationId, setOrganisationId] = useState(
        preview?.organisationId.toString() ?? '',
    );
    const [showValidationOptions, setShowValidationOptions] = useState(false);
    const validationAllowedValues = [
        ...allowedValues,
        {
            field: 'System Role',
            values: roles.map((role) => role.name).join(', '),
        },
    ];

    return (
        <>
            <Head title="Import employee profiles" />

            <div className="mx-auto flex w-full max-w-3xl flex-col gap-6 p-6 md:p-8">
                <Heading
                    title="Import employee profiles"
                    description="Add new employees from a spreadsheet, or update allowed fields on existing employees by employee number."
                />

                <section className="space-y-4 rounded-xl border border-border p-6">
                    <ul className="list-disc space-y-2 pl-5 text-sm text-muted-foreground">
                        <li>
                            Enter each employee number once and keep any leading
                            zeros. The office mobile number must also be unique
                            for each employee.
                        </li>
                        <li>
                            If a row&apos;s employee number already exists, it
                            updates that employee&apos;s department,
                            designation, employment status, division,
                            organization, office location, and personal profile
                            details. Name, work email, office mobile number, and
                            the System Role are never changed for an existing
                            employee. A missing original hire date can be filled
                            in, but an existing date must match the imported
                            date.
                        </li>
                        <li>
                            Enter the name, department, designation and office
                            mobile number. Include the country code, for example
                            +971501234567. Work email is optional.
                        </li>
                        <li>
                            New employees are always Active. Employment Status
                            defaults to Full Time when blank.
                        </li>
                        <li>
                            Upload the completed Excel template (.xls), an .xlsx
                            workbook, or save your spreadsheet as CSV UTF-8. Use
                            DD/MM/YYYY for dates. Limit: 2,000 rows and 5 MB per
                            file.
                        </li>
                    </ul>
                    <div className="flex flex-wrap gap-3">
                        <Button variant="outline" asChild>
                            <a
                                href={template.url({
                                    query: { format: 'xls' },
                                })}
                            >
                                <FileSpreadsheet className="size-4 text-emerald-600" />
                                Excel template (.xls)
                            </a>
                        </Button>
                        <Button variant="outline" asChild>
                            <a href={template.url()}>
                                <Download className="size-4" />
                                CSV template (.csv)
                            </a>
                        </Button>
                        <Button variant="outline" asChild>
                            <Link href={logs.url()}>View import history</Link>
                        </Button>
                    </div>
                </section>

                {previewExpired && (
                    <p role="status" className="text-sm text-muted-foreground">
                        This preview has expired. Upload the spreadsheet again.
                    </p>
                )}

                {namePreviewExpired && (
                    <p role="status" className="text-sm text-muted-foreground">
                        The name-only preview has expired. Upload the
                        spreadsheet again.
                    </p>
                )}

                <section className="space-y-4 rounded-xl border border-amber-300 p-6 dark:border-amber-700">
                    <div className="space-y-1">
                        <h2 className="font-semibold">
                            Temporary name-only import
                        </h2>
                        <p className="text-sm text-muted-foreground">
                            Include ID CARD NO, Office Mobile Number, and Name.
                            Both identifiers must match the same employee. Only
                            the name is updated, in title case (for example,
                            JOHN SMITH becomes John Smith).
                        </p>
                    </div>
                    <div className="flex flex-wrap gap-3">
                        <Button variant="outline" asChild>
                            <a
                                href={nameTemplate.url({
                                    query: { format: 'xls' },
                                })}
                            >
                                <FileSpreadsheet className="size-4 text-emerald-600" />
                                Name-only Excel template
                            </a>
                        </Button>
                    </div>
                    <Form
                        {...storeNames.form()}
                        className="flex flex-wrap items-end gap-3"
                        resetOnSuccess
                    >
                        {({ errors, processing }) => (
                            <>
                                <div className="min-w-60 flex-1 space-y-2">
                                    <Label htmlFor="name-import-file">
                                        Excel or CSV file
                                    </Label>
                                    <Input
                                        id="name-import-file"
                                        name="file"
                                        type="file"
                                        accept=".csv,.xls,.xlsx,.xml"
                                        required
                                    />
                                    <InputError
                                        message={errors.file}
                                        className="whitespace-pre-line"
                                    />
                                </div>
                                <Button type="submit" disabled={processing}>
                                    <Upload className="size-4" />
                                    {processing
                                        ? 'Checking...'
                                        : 'Preview name updates'}
                                </Button>
                            </>
                        )}
                    </Form>
                </section>

                {namePreview && (
                    <section
                        key={namePreview.token}
                        aria-labelledby="employee-name-import-preview"
                        className="space-y-4 rounded-xl border border-border p-6"
                    >
                        <div>
                            <h2
                                id="employee-name-import-preview"
                                className="font-semibold"
                            >
                                Name-only preview
                            </h2>
                            <p className="text-sm text-muted-foreground">
                                {namePreview.valid.length} matched ·{' '}
                                {namePreview.errors.length} with errors. Only
                                the employee name will be changed.
                            </p>
                        </div>
                        <div className="max-h-80 overflow-auto">
                            <table className="w-full text-left text-sm">
                                <thead>
                                    <tr>
                                        <th className="p-2">Row</th>
                                        <th className="p-2">ID CARD NO</th>
                                        <th className="p-2">Current name</th>
                                        <th className="p-2">New name</th>
                                        <th className="p-2">Result</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {namePreview.valid.map((row) => (
                                        <tr
                                            key={row.row}
                                            className="border-t align-top"
                                        >
                                            <td className="p-2">{row.row}</td>
                                            <td className="p-2">
                                                {row.number}
                                            </td>
                                            <td className="p-2">
                                                {row.current_name}
                                            </td>
                                            <td className="p-2">{row.name}</td>
                                            <td className="p-2">
                                                {row.action === 'update'
                                                    ? 'Will update'
                                                    : 'No change'}
                                            </td>
                                        </tr>
                                    ))}
                                    {namePreview.errors.map((row) => (
                                        <tr
                                            key={`error-${row.row}`}
                                            className="border-t align-top"
                                        >
                                            <td className="p-2">{row.row}</td>
                                            <td className="p-2">
                                                {row.number}
                                            </td>
                                            <td
                                                className="p-2 text-destructive"
                                                colSpan={3}
                                            >
                                                {row.message}
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                        <div className="flex flex-wrap items-start gap-3">
                            <Form
                                {...confirmNames.form()}
                                className="space-y-2"
                            >
                                {({ errors, processing }) => (
                                    <>
                                        <input
                                            type="hidden"
                                            name="token"
                                            value={namePreview.token}
                                        />
                                        <Button
                                            type="submit"
                                            disabled={
                                                processing ||
                                                namePreview.valid.length === 0
                                            }
                                        >
                                            {processing
                                                ? 'Updating...'
                                                : 'Confirm name updates'}
                                        </Button>
                                        <InputError
                                            message={
                                                errors.file || errors.token
                                            }
                                        />
                                    </>
                                )}
                            </Form>
                            <Form {...discardNames.form()}>
                                {({ processing }) => (
                                    <>
                                        <input
                                            type="hidden"
                                            name="token"
                                            value={namePreview.token}
                                        />
                                        <Button
                                            type="submit"
                                            variant="outline"
                                            disabled={processing}
                                        >
                                            Discard name preview
                                        </Button>
                                    </>
                                )}
                            </Form>
                        </div>
                    </section>
                )}

                <Form {...store.form()} className="space-y-4" resetOnSuccess>
                    {({ errors, processing }) => (
                        <>
                            <div className="space-y-2">
                                <Label htmlFor="organisation_id">
                                    Organization for this import
                                </Label>
                                <Select
                                    value={organisationId}
                                    onValueChange={setOrganisationId}
                                    required
                                >
                                    <SelectTrigger
                                        id="organisation_id"
                                        className="w-full"
                                    >
                                        <SelectValue placeholder="Select an organization" />
                                    </SelectTrigger>
                                    <SelectContent>
                                        {organisations.map((organisation) => (
                                            <SelectItem
                                                key={organisation.id}
                                                value={organisation.id.toString()}
                                            >
                                                {organisation.name}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                                <input
                                    type="hidden"
                                    name="organisation_id"
                                    value={organisationId}
                                />
                                <InputError message={errors.organisation_id} />
                                <p className="text-sm text-muted-foreground">
                                    All employees in this file will be assigned
                                    to this organization.
                                </p>
                            </div>
                            <div className="space-y-2">
                                <Label htmlFor="file">Spreadsheet</Label>
                                <Input
                                    id="file"
                                    name="file"
                                    type="file"
                                    accept=".csv,.xls,.xlsx,.xml"
                                    required
                                />
                                <InputError
                                    message={errors.file}
                                    className="whitespace-pre-line"
                                />
                            </div>
                            <div className="flex flex-wrap items-center gap-3">
                                <Button type="submit" disabled={processing}>
                                    <Upload className="size-4" />
                                    {processing
                                        ? 'Checking...'
                                        : 'Preview import'}
                                </Button>
                                <Button variant="outline" asChild>
                                    <Link href={EmployeeController.index.url()}>
                                        Back to employees
                                    </Link>
                                </Button>
                                <Button
                                    type="button"
                                    variant="outline"
                                    aria-expanded={showValidationOptions}
                                    aria-controls="employee-import-validation-options"
                                    onClick={() =>
                                        setShowValidationOptions(
                                            !showValidationOptions,
                                        )
                                    }
                                >
                                    {showValidationOptions
                                        ? 'Hide validation options'
                                        : 'View validation options'}
                                </Button>
                            </div>
                        </>
                    )}
                </Form>

                {preview && (
                    <section
                        key={preview.token}
                        aria-labelledby="employee-import-preview"
                        className="space-y-4 rounded-xl border border-border p-6"
                    >
                        <div className="flex flex-wrap items-start justify-between gap-3">
                            <div>
                                <h2
                                    id="employee-import-preview"
                                    className="font-semibold"
                                >
                                    Import preview
                                </h2>
                                <p className="text-sm text-muted-foreground">
                                    {preview.valid.length} ready to import ·{' '}
                                    {preview.errors.length} with errors
                                    {preview.warnings.length > 0 &&
                                        ` · ${preview.warnings.length} with fields left blank`}
                                </p>
                                <p className="text-sm text-muted-foreground">
                                    Organization:{' '}
                                    {organisations.find(
                                        (organisation) =>
                                            organisation.id ===
                                            preview.organisationId,
                                    )?.name ?? 'Unavailable'}
                                </p>
                            </div>
                            {preview.errors.length > 0 && (
                                <Button variant="outline" asChild>
                                    <a
                                        href={downloadErrors.url({
                                            query: { token: preview.token },
                                        })}
                                    >
                                        <Download className="size-4" />
                                        Download errors (.csv)
                                    </a>
                                </Button>
                            )}
                        </div>
                        <div className="max-h-80 overflow-auto">
                            <table className="w-full text-left text-sm">
                                <thead>
                                    <tr>
                                        <th className="p-2">Row</th>
                                        <th className="p-2">Employee Number</th>
                                        <th className="p-2">Result</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {preview.errors.map((row) => (
                                        <tr key={row.row} className="border-t">
                                            <td className="p-2">{row.row}</td>
                                            <td className="p-2">
                                                {row.number}
                                            </td>
                                            <td className="p-2 text-destructive">
                                                {row.message}
                                            </td>
                                        </tr>
                                    ))}
                                    {preview.valid.map((row) => (
                                        <tr
                                            key={row.row}
                                            className="border-t align-top"
                                        >
                                            <td className="p-2">{row.row}</td>
                                            <td className="p-2">
                                                {row.number}
                                            </td>
                                            <td className="p-2">
                                                <span
                                                    className={`mr-2 inline-block rounded px-1.5 py-0.5 text-xs font-medium ${
                                                        row.action === 'update'
                                                            ? 'bg-amber-100 text-amber-800 dark:bg-amber-900 dark:text-amber-200'
                                                            : 'bg-emerald-100 text-emerald-800 dark:bg-emerald-900 dark:text-emerald-200'
                                                    }`}
                                                >
                                                    {row.action === 'update'
                                                        ? 'Update'
                                                        : 'Create'}
                                                </span>
                                                {row.name}
                                                {row.action === 'update' &&
                                                    (Object.keys(row.changes)
                                                        .length === 0 ? (
                                                        <p className="mt-1 text-xs text-muted-foreground">
                                                            No changes detected;
                                                            this employee will
                                                            be left as is.
                                                        </p>
                                                    ) : (
                                                        <details className="mt-1">
                                                            <summary className="cursor-pointer text-xs text-primary">
                                                                {
                                                                    Object.keys(
                                                                        row.changes,
                                                                    ).length
                                                                }{' '}
                                                                field(s) will
                                                                change
                                                            </summary>
                                                            <table className="mt-2 w-full text-left text-xs">
                                                                <thead>
                                                                    <tr className="text-muted-foreground">
                                                                        <th className="pr-2">
                                                                            Field
                                                                        </th>
                                                                        <th className="pr-2">
                                                                            Current
                                                                        </th>
                                                                        <th>
                                                                            New
                                                                        </th>
                                                                    </tr>
                                                                </thead>
                                                                <tbody>
                                                                    {Object.entries(
                                                                        row.changes,
                                                                    ).map(
                                                                        ([
                                                                            field,
                                                                            change,
                                                                        ]) => (
                                                                            <tr
                                                                                key={
                                                                                    field
                                                                                }
                                                                            >
                                                                                <td className="pr-2 font-medium">
                                                                                    {
                                                                                        field
                                                                                    }
                                                                                </td>
                                                                                <td className="pr-2">
                                                                                    {formatChangeValue(
                                                                                        change.old,
                                                                                    )}
                                                                                </td>
                                                                                <td>
                                                                                    {formatChangeValue(
                                                                                        change.new,
                                                                                    )}
                                                                                </td>
                                                                            </tr>
                                                                        ),
                                                                    )}
                                                                </tbody>
                                                            </table>
                                                        </details>
                                                    ))}
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                        {preview.warnings.length > 0 && (
                            <section
                                aria-labelledby="employee-import-warnings"
                                className="space-y-3 rounded-lg border border-amber-300 p-4 dark:border-amber-700"
                                role="status"
                            >
                                <div>
                                    <h3
                                        id="employee-import-warnings"
                                        className="font-semibold"
                                    >
                                        Fields not saved
                                    </h3>
                                    <p className="text-sm text-muted-foreground">
                                        These employees can still be imported.
                                        The listed fields will be left blank.
                                    </p>
                                </div>
                                <div className="max-h-60 overflow-auto">
                                    <table className="w-full text-left text-sm">
                                        <thead>
                                            <tr>
                                                <th className="p-2">Row</th>
                                                <th className="p-2">
                                                    Employee Number
                                                </th>
                                                <th className="p-2">Name</th>
                                                <th className="p-2">
                                                    Column not saved
                                                </th>
                                                <th className="p-2">Reason</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            {preview.warnings.map((warning) => (
                                                <tr
                                                    key={`${warning.row}-${warning.column}`}
                                                    className="border-t"
                                                >
                                                    <td className="p-2">
                                                        {warning.row}
                                                    </td>
                                                    <td className="p-2">
                                                        {warning.number}
                                                    </td>
                                                    <td className="p-2">
                                                        {warning.name}
                                                    </td>
                                                    <td className="p-2">
                                                        {warning.column}
                                                    </td>
                                                    <td className="p-2">
                                                        {warning.reason}
                                                    </td>
                                                </tr>
                                            ))}
                                        </tbody>
                                    </table>
                                </div>
                            </section>
                        )}
                        <div className="flex flex-wrap items-start gap-3">
                            <Form {...confirm.form()} className="space-y-2">
                                {({ errors, processing }) => (
                                    <>
                                        <input
                                            type="hidden"
                                            name="token"
                                            value={preview.token}
                                        />
                                        <Button
                                            type="submit"
                                            disabled={
                                                processing ||
                                                preview.valid.length === 0
                                            }
                                        >
                                            {processing
                                                ? 'Importing...'
                                                : 'Import valid rows'}
                                        </Button>
                                        <InputError
                                            message={
                                                errors.file || errors.token
                                            }
                                        />
                                    </>
                                )}
                            </Form>
                            <Form {...discard.form()}>
                                {({ processing }) => (
                                    <>
                                        <input
                                            type="hidden"
                                            name="token"
                                            value={preview.token}
                                        />
                                        <Button
                                            type="submit"
                                            variant="outline"
                                            disabled={processing}
                                        >
                                            Discard preview
                                        </Button>
                                    </>
                                )}
                            </Form>
                        </div>
                    </section>
                )}

                {showValidationOptions && (
                    <section
                        id="employee-import-validation-options"
                        aria-labelledby="employee-import-validation-heading"
                        className="space-y-6 rounded-xl border border-border p-6"
                    >
                        <div>
                            <h2
                                id="employee-import-validation-heading"
                                className="font-semibold"
                            >
                                Import validation options
                            </h2>
                            <p className="text-sm text-muted-foreground">
                                Organization selection is required and applies
                                to every employee in this upload. Spreadsheet
                                columns can be reordered; optional columns may
                                be left out.
                            </p>
                        </div>
                        <div className="space-y-2">
                            <h3 className="font-medium">Column validations</h3>
                            <div className="overflow-x-auto">
                                <table className="w-full text-left text-sm">
                                    <thead>
                                        <tr className="border-b">
                                            <th className="p-2">Field</th>
                                            <th className="p-2">
                                                Required / Optional
                                            </th>
                                            <th className="p-2">Validation</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {columnValidations.map((column) => (
                                            <tr
                                                key={column.field}
                                                className="border-b"
                                            >
                                                <td className="p-2 font-medium">
                                                    {column.field}
                                                </td>
                                                <td className="p-2">
                                                    {column.requirement}
                                                </td>
                                                <td className="p-2">
                                                    {column.validation}
                                                </td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                        </div>
                        <div className="space-y-2">
                            <h3 className="font-medium">Allowed values</h3>
                            <div className="overflow-x-auto">
                                <table className="w-full text-left text-sm">
                                    <thead>
                                        <tr className="border-b">
                                            <th className="p-2">Field</th>
                                            <th className="p-2">Values</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {validationAllowedValues.map((item) => (
                                            <tr
                                                key={item.field}
                                                className="border-b"
                                            >
                                                <td className="p-2 font-medium">
                                                    {item.field}
                                                </td>
                                                <td className="p-2">
                                                    {item.values}
                                                </td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </section>
                )}
            </div>
        </>
    );
}

EmployeeProfileImport.layout = {
    breadcrumbs: [
        { title: 'Dashboard', href: dashboard() },
        { title: 'Employees', href: EmployeeController.index.url() },
        { title: 'Import profiles', href: '' },
    ],
};
