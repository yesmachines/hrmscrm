import { Head, Link, useForm } from '@inertiajs/react';
import {
    ArrowLeft,
    Download,
    FileDown,
    FileUp,
    Info,
    UploadCloud,
} from 'lucide-react';
import EmployeeCombobox from '@/components/employee-combobox';
import { FormattedDatePicker } from '@/components/formatted-date-picker';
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

type DocumentFieldRequirements = Partial<
    Record<
        | 'ref_number'
        | 'issue_date'
        | 'expiry_date'
        | 'attachments'
        | 'uid'
        | 'total_experience',
        boolean
    >
>;

type DocumentType = {
    id: number;
    category_id: number;
    document_name: string;
    document_code: string;
    field_requires: DocumentFieldRequirements | null;
    requires_hr_approval?: boolean;
    has_blank_form?: boolean;
    blank_form_url?: string | null;
};

type Category = {
    id: number;
    category_name: string;
    short_code: string;
    document_types: DocumentType[];
};

type Employee = {
    id: number;
    user_id: number;
    emp_num: string;
    designation: string;
    user?: { name: string };
};

type DownloadableForm = {
    id: number;
    name: string;
    code: string;
    download_url: string;
};

type EditableDocument = {
    id: number;
    employee_id: number;
    category_id: number;
    document_type_id: number;
    document_title: string;
    document_number: string | null;
    issue_date: string | null;
    expiry_date: string | null;
    remarks: string | null;
    status: string;
    file_url: string | null;
    file_name: string | null;
    request_details: Record<string, string>;
};

type Props = {
    categories: Category[];
    employees: Employee[];
    downloadableForms?: DownloadableForm[];
    document?: EditableDocument;
};

function formatLocalDate(date: Date): string {
    const year = date.getFullYear();
    const month = String(date.getMonth() + 1).padStart(2, '0');
    const day = String(date.getDate()).padStart(2, '0');

    return `${year}-${month}-${day}`;
}

function formatBlankFormName(name: string): string {
    const trimmed = name.trim();

    if (!trimmed) {
        return 'Blank Form';
    }

    return /\bblank\s+form$/i.test(trimmed)
        ? trimmed
        : `${trimmed.replace(/\s+form$/i, '')} Blank Form`;
}

export default function EmployeeDocumentCreate({
    categories,
    employees,
    downloadableForms = [],
    document,
}: Props) {
    const isEditing = document !== undefined;
    const { data, setData, post, put, processing, errors } = useForm({
        employee_id: document?.employee_id.toString() ?? '',
        category_id: document?.category_id.toString() ?? '',
        document_type_id: document?.document_type_id.toString() ?? '',
        document_title: document?.document_title ?? '',
        document_number: document?.document_number ?? '',
        issue_date: document?.issue_date ?? '',
        expiry_date: document?.expiry_date ?? '',
        uid: document?.request_details.uid ?? '',
        total_experience: document?.request_details.total_experience ?? '',
        remarks: document?.remarks ?? '',
        status: document?.status ?? 'approved',
        file: null as File | null,
    });

    const activeCategory = categories.find(
        (c) => c.id.toString() === data.category_id,
    );
    const availableTypes = activeCategory ? activeCategory.document_types : [];
    const selectedType = availableTypes.find(
        (t) => t.id.toString() === data.document_type_id,
    );
    const today = new Date();
    const issueDateMax = formatLocalDate(today);
    const expiryDateMin = formatLocalDate(
        new Date(today.getFullYear(), today.getMonth(), today.getDate() + 1),
    );
    const typeChanged = Boolean(
        document &&
        selectedType &&
        selectedType.id !== document.document_type_id,
    );
    const fileIsRequired = Boolean(
        selectedType?.field_requires?.attachments &&
        (!document || typeChanged || !document.file_url),
    );

    const handleSubmit = (e: React.FormEvent) => {
        e.preventDefault();

        if (document) {
            put(`/employee-documents/${document.id}`);
        } else {
            post('/employee-documents');
        }
    };

    return (
        <>
            <Head
                title={
                    isEditing
                        ? `Edit ${document.document_title}`
                        : 'Direct Document Upload'
                }
            />

            <div className="mx-auto flex w-full max-w-4xl flex-1 flex-col gap-6 p-6 md:p-8">
                <div className="flex items-center gap-3">
                    <Button
                        asChild
                        variant="outline"
                        size="icon"
                        className="size-9 rounded-xl"
                    >
                        <Link href="/employee-documents">
                            <ArrowLeft className="size-4" />
                        </Link>
                    </Button>
                    <Heading
                        title={
                            isEditing
                                ? 'Edit Employee Document'
                                : 'Direct HR Document Upload'
                        }
                        description={
                            isEditing
                                ? 'Update the document details or upload a replacement file.'
                                : 'Upload official employment, personal, performance, or disciplinary documents for an employee'
                        }
                    />
                </div>

                {downloadableForms && downloadableForms.length > 0 && (
                    <div className="rounded-2xl border border-sky-200/80 bg-linear-to-r from-sky-50/70 to-blue-50/40 p-4 shadow-xs sm:p-5">
                        <div className="flex flex-col items-start justify-between gap-3 sm:flex-row sm:items-center">
                            <div>
                                <h3 className="flex items-center gap-2 text-sm font-semibold text-sky-950">
                                    <FileDown className="size-4 text-sky-600" />
                                    Download Blank Claim & Declaration Forms
                                </h3>
                                <p className="mt-1 text-xs text-sky-800/80">
                                    Need to submit a claim or nomination?
                                    Download the official blank PDF, fill & sign
                                    it manually, then upload below for HR
                                    approval.
                                </p>
                            </div>
                        </div>
                        <div className="mt-3 flex flex-wrap gap-2">
                            {downloadableForms.map((form) => (
                                <Button
                                    key={form.id}
                                    type="button"
                                    variant="outline"
                                    size="sm"
                                    className="border-sky-300/80 bg-white text-xs font-medium text-sky-900 shadow-2xs hover:bg-sky-100"
                                    onClick={() =>
                                        window.open(form.download_url, '_blank')
                                    }
                                >
                                    <Download className="mr-1.5 size-3.5 text-sky-600" />
                                    {form.name}
                                </Button>
                            ))}
                        </div>
                    </div>
                )}

                <form noValidate onSubmit={handleSubmit} className="space-y-6">
                    <div className="space-y-5 rounded-2xl border border-border bg-white p-6 shadow-sm">
                        <div className="grid grid-cols-1 gap-5 sm:grid-cols-2">
                            {/* Employee Selection */}
                            <div className="space-y-2">
                                <Label htmlFor="employee_id">
                                    Target Employee *
                                </Label>
                                <EmployeeCombobox
                                    id="employee_id"
                                    required
                                    value={data.employee_id}
                                    onChange={(value) =>
                                        setData('employee_id', value)
                                    }
                                    options={employees.map((emp) => ({
                                        value: String(emp.id),
                                        label: `${emp.user?.name || `Employee #${emp.id}`} (${emp.emp_num || 'No Code'} - ${emp.designation})`,
                                    }))}
                                />
                                <InputError message={errors.employee_id} />
                            </div>

                            {/* Category Selection */}
                            <div className="space-y-2">
                                <Label htmlFor="category_id">
                                    Document Category *
                                </Label>
                                <Select
                                    required
                                    value={data.category_id}
                                    onValueChange={(val) => {
                                        setData((prev) => ({
                                            ...prev,
                                            category_id: val,
                                            document_type_id: '',
                                            document_number: '',
                                            issue_date: '',
                                            expiry_date: '',
                                            uid: '',
                                            total_experience: '',
                                            file: null,
                                        }));
                                    }}
                                >
                                    <SelectTrigger id="category_id">
                                        <SelectValue placeholder="Select category" />
                                    </SelectTrigger>
                                    <SelectContent>
                                        {categories.map((cat) => (
                                            <SelectItem
                                                key={cat.id}
                                                value={cat.id.toString()}
                                            >
                                                {cat.category_name}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                                <InputError message={errors.category_id} />
                            </div>

                            {/* Document Type Selection */}
                            <div className="space-y-2">
                                <Label htmlFor="document_type_id">
                                    Document Type *
                                </Label>
                                <Select
                                    required
                                    value={data.document_type_id}
                                    disabled={!data.category_id}
                                    onValueChange={(val) => {
                                        const type = availableTypes.find(
                                            (t) => t.id.toString() === val,
                                        );
                                        setData((prev) => ({
                                            ...prev,
                                            document_type_id: val,
                                            document_title: type
                                                ? type.document_name
                                                : '',
                                            status: 'approved',
                                            document_number: '',
                                            issue_date: '',
                                            expiry_date: '',
                                            uid: '',
                                            total_experience: '',
                                            file: null,
                                        }));
                                    }}
                                >
                                    <SelectTrigger id="document_type_id">
                                        <SelectValue
                                            placeholder={
                                                data.category_id
                                                    ? 'Select document type'
                                                    : 'Select category first'
                                            }
                                        />
                                    </SelectTrigger>
                                    <SelectContent>
                                        {availableTypes.map((type) => (
                                            <SelectItem
                                                key={type.id}
                                                value={type.id.toString()}
                                            >
                                                {type.document_name}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                                <InputError message={errors.document_type_id} />
                            </div>

                            {/* Document Title */}
                            <div className="space-y-2">
                                <Label htmlFor="document_title">
                                    Document Title *
                                </Label>
                                <Input
                                    id="document_title"
                                    value={data.document_title}
                                    onChange={(e) =>
                                        setData(
                                            'document_title',
                                            e.target.value,
                                        )
                                    }
                                    placeholder="e.g. Annual Appraisal 2026 / Offer Letter"
                                    required
                                />
                                <InputError message={errors.document_title} />
                            </div>

                            {/* Blank Form Download Banner if available */}
                            {selectedType?.has_blank_form && (
                                <div className="rounded-xl border border-amber-200 bg-amber-50/80 p-4 shadow-2xs sm:col-span-2">
                                    <div className="flex flex-col items-start justify-between gap-3 sm:flex-row sm:items-center">
                                        <div className="flex items-start gap-3">
                                            <div className="shrink-0 rounded-lg bg-amber-100 p-2 text-amber-800">
                                                <FileDown className="size-5" />
                                            </div>
                                            <div>
                                                <h4 className="text-sm font-semibold text-amber-950">
                                                    {formatBlankFormName(
                                                        selectedType.document_name,
                                                    )}
                                                </h4>
                                                <p className="mt-0.5 text-xs font-semibold tracking-wider text-amber-900/90 uppercase">
                                                    Official Blank Form Template
                                                    Available
                                                </p>
                                                <p className="mt-1 max-w-xl text-xs text-amber-800/90">
                                                    Download and print this
                                                    blank{' '}
                                                    {selectedType.document_name}{' '}
                                                    PDF. Complete and sign it
                                                    manually (attach all
                                                    necessary
                                                    receipts/documents), then
                                                    upload the scanned copy
                                                    below.
                                                </p>
                                            </div>
                                        </div>
                                        <Button
                                            type="button"
                                            size="sm"
                                            className="shrink-0 bg-amber-600 text-xs font-medium text-white shadow-xs hover:bg-amber-700"
                                            onClick={() =>
                                                window.open(
                                                    selectedType.blank_form_url ||
                                                        `/document-types/${selectedType.id}/blank-form?download=1`,
                                                    '_blank',
                                                )
                                            }
                                        >
                                            <Download className="mr-1.5 size-3.5" />
                                            Download Blank Form (PDF)
                                        </Button>
                                    </div>
                                </div>
                            )}

                            {/* Approval Workflow Info */}
                            {selectedType && (
                                <div className="flex flex-col justify-between gap-2 rounded-xl border border-neutral-200 bg-neutral-50 px-4 py-2.5 text-xs text-muted-foreground sm:col-span-2 sm:flex-row sm:items-center">
                                    <span className="flex items-center gap-1.5">
                                        <Info className="size-3.5 text-muted-foreground" />
                                        Workflow:
                                        <strong className="text-neutral-800">
                                            {isEditing
                                                ? selectedType.requires_hr_approval
                                                    ? 'Requires HR Review & Approval'
                                                    : 'Auto-approved on upload'
                                                : 'Direct upload — approved immediately'}
                                        </strong>
                                    </span>
                                    <span>
                                        {isEditing ? (
                                            'Saving changes returns the document to pending approval when it is under review.'
                                        ) : (
                                            <>
                                                Status after upload:{' '}
                                                <strong className="text-neutral-800 capitalize">
                                                    {data.status === 'submitted'
                                                        ? 'Pending Approval'
                                                        : data.status}
                                                </strong>
                                            </>
                                        )}
                                    </span>
                                </div>
                            )}

                            {selectedType?.field_requires?.ref_number && (
                                <div className="space-y-2">
                                    <Label htmlFor="document_number">
                                        Document / ID Number *
                                    </Label>
                                    <Input
                                        id="document_number"
                                        value={data.document_number}
                                        pattern="[A-Za-z0-9/-]+"
                                        onChange={(e) =>
                                            setData(
                                                'document_number',
                                                e.target.value,
                                            )
                                        }
                                        placeholder="e.g. P1234567 or LC-88921-00"
                                        required
                                    />
                                    <InputError
                                        message={errors.document_number}
                                    />
                                </div>
                            )}

                            {selectedType?.field_requires?.issue_date && (
                                <div className="space-y-2">
                                    <Label htmlFor="issue_date">
                                        Issue Date *
                                    </Label>
                                    <FormattedDatePicker
                                        id="issue_date"
                                        value={data.issue_date}
                                        max={issueDateMax}
                                        required
                                        onChange={(value) =>
                                            setData('issue_date', value)
                                        }
                                    />
                                    <InputError message={errors.issue_date} />
                                </div>
                            )}

                            {selectedType?.field_requires?.expiry_date && (
                                <div className="space-y-2">
                                    <Label htmlFor="expiry_date">
                                        Expiry Date (for renewals & alerts) *
                                    </Label>
                                    <FormattedDatePicker
                                        id="expiry_date"
                                        value={data.expiry_date}
                                        min={expiryDateMin}
                                        required
                                        onChange={(value) =>
                                            setData('expiry_date', value)
                                        }
                                    />
                                    <InputError message={errors.expiry_date} />
                                </div>
                            )}

                            {selectedType?.field_requires?.uid && (
                                <div className="space-y-2">
                                    <Label htmlFor="uid">UID *</Label>
                                    <Input
                                        id="uid"
                                        value={data.uid}
                                        inputMode="numeric"
                                        maxLength={15}
                                        pattern="[0-9]{1,15}"
                                        onChange={(e) =>
                                            setData('uid', e.target.value)
                                        }
                                        placeholder="Enter numeric UID (up to 15 digits)"
                                        required
                                    />
                                    <InputError message={errors.uid} />
                                </div>
                            )}

                            {selectedType?.field_requires?.total_experience && (
                                <div className="space-y-2">
                                    <Label htmlFor="total_experience">
                                        Total Experience (in years) *
                                    </Label>
                                    <Input
                                        id="total_experience"
                                        type="number"
                                        min="0"
                                        max="80"
                                        step="0.1"
                                        value={data.total_experience}
                                        onChange={(e) =>
                                            setData(
                                                'total_experience',
                                                e.target.value,
                                            )
                                        }
                                        placeholder="e.g. 5.5"
                                        required
                                    />
                                    <InputError
                                        message={errors.total_experience}
                                    />
                                </div>
                            )}
                        </div>

                        {/* Remarks */}
                        <div className="space-y-2">
                            <Label htmlFor="remarks">Notes / Remarks</Label>
                            <textarea
                                id="remarks"
                                rows={3}
                                value={data.remarks}
                                onChange={(e) =>
                                    setData('remarks', e.target.value)
                                }
                                placeholder="Add any confidential notes or instructions..."
                                className="w-full rounded-lg border border-input bg-background p-2.5 text-sm ring-offset-background placeholder:text-muted-foreground focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                            />
                            <InputError message={errors.remarks} />
                        </div>

                        {/* File Upload Zone */}
                        {selectedType?.field_requires?.attachments && (
                            <div className="space-y-2">
                                <Label htmlFor="file">
                                    {isEditing
                                        ? 'Replace Document File (PDF, JPG, PNG)'
                                        : 'Upload Document File (PDF, JPG, PNG) *'}
                                    {fileIsRequired ? ' *' : ''}
                                </Label>
                                <div className="rounded-xl border-2 border-dashed border-border bg-neutral-50/50 p-6 text-center transition-colors hover:border-primary/50">
                                    <UploadCloud className="mx-auto mb-2 size-10 text-muted-foreground/50" />
                                    <input
                                        id="file"
                                        type="file"
                                        accept=".pdf,.jpg,.jpeg,.png"
                                        required={fileIsRequired}
                                        onChange={(e) => {
                                            if (
                                                e.target.files &&
                                                e.target.files[0]
                                            ) {
                                                setData(
                                                    'file',
                                                    e.target.files[0],
                                                );
                                            }
                                        }}
                                        className="hidden"
                                    />
                                    <label
                                        htmlFor="file"
                                        className="cursor-pointer text-sm font-semibold text-primary hover:underline"
                                    >
                                        Click here to select a file from your
                                        computer
                                    </label>
                                    <p className="mt-1 text-xs text-muted-foreground">
                                        Maximum file size: 10MB (PDF, PNG, JPG)
                                    </p>
                                    {isEditing && document.file_url && (
                                        <a
                                            href={document.file_url}
                                            target="_blank"
                                            rel="noreferrer"
                                            className="mt-2 block text-xs text-primary hover:underline"
                                        >
                                            Current file:{' '}
                                            {document.file_name ||
                                                'View current file'}
                                        </a>
                                    )}
                                    {data.file && (
                                        <div className="mt-3 inline-flex items-center gap-2 rounded-lg bg-primary/10 px-3 py-1.5 text-xs font-semibold text-primary">
                                            <FileUp className="size-4" />
                                            {data.file.name} (
                                            {(
                                                data.file.size /
                                                1024 /
                                                1024
                                            ).toFixed(2)}{' '}
                                            MB)
                                        </div>
                                    )}
                                </div>
                                <InputError message={errors.file} />
                            </div>
                        )}
                    </div>

                    {/* Actions */}
                    <div className="flex items-center justify-end gap-3">
                        <Button asChild variant="outline">
                            <Link href="/employee-documents">Cancel</Link>
                        </Button>
                        <Button
                            type="submit"
                            disabled={processing}
                            className="bg-primary text-white hover:bg-primary/90"
                        >
                            {processing
                                ? 'Saving...'
                                : isEditing
                                  ? 'Save Changes'
                                  : 'Upload & Approve'}
                        </Button>
                    </div>
                </form>
            </div>
        </>
    );
}

EmployeeDocumentCreate.layout = {
    breadcrumbs: [
        {
            title: 'Dashboard',
            href: dashboard(),
        },
        {
            title: 'Documents',
            href: '/employee-documents',
        },
        {
            title: 'Upload Document',
            href: '/employee-documents/create',
        },
    ],
};
