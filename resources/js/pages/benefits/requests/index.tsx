import { Head, Link, router, useForm } from '@inertiajs/react';
import { Eye, FileSpreadsheet, Gift, RefreshCw, Upload, UploadCloud, UserPlus } from 'lucide-react';
import { useState } from 'react';
import ClaimStatusTotals from '@/components/claim-status-totals';
import type { ClaimStatusTotal } from '@/components/claim-status-totals';
import DateRangeFilters from '@/components/date-range-filters';
import type { DateRange } from '@/components/date-range-filters';
import DeleteConfirmDialog from '@/components/delete-confirm-dialog';
import EmployeeCombobox from '@/components/employee-combobox';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import Pagination from '@/components/pagination';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { dashboard } from '@/routes';
import { destroy, exportMethod, index } from '@/routes/benefit-requests';

type BenefitRequestRow = {
    id: number;
    request_no: string;
    request_date: string;
    status: string;
    amount: string | null;
    currency: string | null;
    is_imported: boolean;
    benefit_type: { name: string | null; code: string | null };
    employee: { name: string; code: string | null };
};

type PaginatedRequests = {
    data: BenefitRequestRow[];
    per_page: number;
    links: { url: string | null; label: string; active: boolean }[];
};

type Filters = DateRange & {
    status?: string;
    search?: string;
    benefit_type_id?: string;
    employee_id?: string;
};

const statusClass: Record<string, string> = {
    submitted: 'bg-amber-100 text-amber-800',
    approved: 'bg-emerald-100 text-emerald-800',
    rejected: 'bg-rose-100 text-rose-800',
    paid: 'bg-emerald-100 text-emerald-800',
    cancelled: 'bg-gray-100 text-gray-700',
};

export default function BenefitRequestsIndex({
    requests,
    filters,
    organisations,
    benefitTypes,
    employees,
    statusTotals,
}: {
    requests: PaginatedRequests;
    filters: Filters;
    organisations: { id: number; org_name: string }[];
    benefitTypes: { id: number; name: string; code: string }[];
    employees: { value: string; label: string }[];
    statusTotals: ClaimStatusTotal[];
}) {
    const hasActiveFilters = Boolean(
        filters.search?.trim() ||
            filters.status ||
            filters.benefit_type_id ||
            filters.employee_id ||
            filters.date_from ||
            filters.date_to,
    );
    const [search, setSearch] = useState(filters.search ?? '');
    const [status, setStatus] = useState(filters.status ?? '');
    const [benefitTypeId, setBenefitTypeId] = useState(filters.benefit_type_id ?? '');
    const [employeeId, setEmployeeId] = useState(filters.employee_id ?? '');
    const [dateRange, setDateRange] = useState<DateRange>({
        date_from: filters.date_from,
        date_to: filters.date_to,
    });
    const [importDialogOpen, setImportDialogOpen] = useState(false);
    const importForm = useForm<{ organisation_id: string; benefit_type_in_description: boolean; birthday_voucher: boolean; file: File | null }>({
        organisation_id: '',
        benefit_type_in_description: false,
        birthday_voucher: false,
        file: null,
    });
    const isBirthdayVoucher = importForm.data.birthday_voucher;

    const closeImportDialog = () => {
        setImportDialogOpen(false);
        importForm.reset();
        importForm.clearErrors();
    };

    const submitImport = (event: React.FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        importForm.post('/benefit-requests/import', {
            forceFormData: true,
            onSuccess: closeImportDialog,
        });
    };

    const applyFilters = (event: React.FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        router.get(
            index.url(),
            { search, status, benefit_type_id: benefitTypeId, employee_id: employeeId, ...dateRange, per_page: requests.per_page },
            { preserveState: true, replace: true },
        );
    };

    return (
        <>
            <Head title="Benefit requests" />

            <div className="mx-auto flex w-full max-w-full 2xl:max-w-[1600px] flex-1 flex-col gap-6 p-6 md:p-8">
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <Heading
                        title="Benefit requests"
                        description="Review employee claims, documents, and payment status"
                    />
                    <div className="flex flex-wrap gap-2">
                        <Button asChild>
                            <Link href="/benefit-requests/create">
                                <UserPlus className="mr-2 size-4" />
                                Apply on behalf
                            </Link>
                        </Button>
                        <Button variant="outline" onClick={() => setImportDialogOpen(true)}>
                            <Upload className="mr-2 size-4" />
                            Import
                        </Button>
                        <Button variant="outline" asChild>
                            <a href={exportMethod.url({ query: filters })}>
                                <FileSpreadsheet className="mr-2 size-4" />
                                Export Excel
                            </a>
                        </Button>
                        <Button variant="outline" onClick={() => {
                            importForm.setData('birthday_voucher', true);
                            setImportDialogOpen(true);
                        }}>
                            <Gift className="mr-2 size-4" />
                            Import Birthday Vouchers
                        </Button>
                    </div>
                </div>

                <form
                    onSubmit={applyFilters}
                    className="grid gap-3 rounded-2xl border border-border bg-card p-4 shadow-sm sm:grid-cols-2 xl:grid-cols-[minmax(0,2fr)_minmax(0,1fr)_minmax(0,1.5fr)_minmax(0,1.5fr)]"
                >
                    <Input
                        value={search}
                        onChange={(event) => setSearch(event.target.value)}
                        placeholder="Search request, employee, or benefit"
                        className="min-w-0"
                    />
                    <select
                        aria-label="Status"
                        value={status}
                        onChange={(event) => setStatus(event.target.value)}
                        className="h-9 w-full min-w-0 rounded-md border border-input bg-background px-3 text-sm"
                    >
                        <option value="">All statuses</option>
                        <option value="submitted">Submitted</option>
                        <option value="approved">Approved</option>
                        <option value="rejected">Rejected</option>
                        <option value="paid">Paid</option>
                        <option value="cancelled">Cancelled</option>
                    </select>
                    <select
                        aria-label="Benefit type"
                        value={benefitTypeId}
                        onChange={(event) => setBenefitTypeId(event.target.value)}
                        className="h-9 w-full min-w-0 truncate rounded-md border border-input bg-background px-3 text-sm"
                    >
                        <option value="">All benefit types</option>
                        {benefitTypes.map(({ id, name, code }) => (
                            <option key={id} value={id}>{name} ({code})</option>
                        ))}
                    </select>
                    <EmployeeCombobox
                        options={employees}
                        value={employeeId}
                        onChange={setEmployeeId}
                        placeholder="All employees"
                        className="w-full"
                    />
                    <div className="flex flex-wrap items-center justify-between gap-3 border-t border-border/60 pt-3 sm:col-span-full">
                        <DateRangeFilters value={dateRange} onChange={setDateRange} />
                        <div className="ml-auto flex flex-wrap items-center gap-2">
                            <Button type="submit" variant="secondary">Filter</Button>
                            {hasActiveFilters && (
                                <Button
                                    type="button"
                                    variant="outline"
                                    onClick={() => {
                                        setSearch('');
                                        setStatus('');
                                        setBenefitTypeId('');
                                        setEmployeeId('');
                                        setDateRange({});
                                        router.get(index.url(), { per_page: requests.per_page }, { preserveScroll: true });
                                    }}
                                >
                                    Reset Filters
                                </Button>
                            )}
                        </div>
                    </div>
                </form>

                <ClaimStatusTotals totals={statusTotals} />

                <div className="overflow-hidden rounded-2xl border border-border bg-white shadow-sm">
                    <div className="overflow-x-auto">
                        <table className="w-full text-left text-sm">
                            <thead className="border-b border-border bg-muted/40 text-muted-foreground">
                                <tr>
                                    <th className="px-4 py-3 font-medium">Request</th>
                                    <th className="px-4 py-3 font-medium">Employee</th>
                                    <th className="px-4 py-3 font-medium">Benefit</th>
                                    <th className="px-4 py-3 font-medium">Date</th>
                                    <th className="px-4 py-3 font-medium">Status</th>
                                    <th className="px-4 py-3 font-medium">Approved amount</th>
                                    <th className="px-4 py-3 text-right font-medium">Action</th>
                                </tr>
                            </thead>
                            <tbody>
                                {requests.data.length === 0 ? (
                                    <tr>
                                        <td
                                            colSpan={7}
                                            className="px-4 py-10 text-center text-muted-foreground"
                                        >
                                            No benefit requests found.
                                        </td>
                                    </tr>
                                ) : (
                                    requests.data.map((benefitRequest) => (
                                        <tr
                                            key={benefitRequest.id}
                                            className="border-b border-border last:border-0"
                                        >
                                            <td className="px-4 py-3 font-mono font-medium">
                                                {benefitRequest.request_no}
                                                {benefitRequest.is_imported && (
                                                    <div className="font-sans text-xs font-normal text-muted-foreground">
                                                        Imported history
                                                    </div>
                                                )}
                                            </td>
                                            <td className="px-4 py-3">
                                                <div className="font-medium">
                                                    {benefitRequest.employee.name}
                                                </div>
                                                <div className="text-xs text-muted-foreground">
                                                    {benefitRequest.employee.code ?? '—'}
                                                </div>
                                            </td>
                                            <td className="px-4 py-3">
                                                <div className="font-medium">
                                                    {benefitRequest.benefit_type.name ?? 'Benefit'}
                                                </div>
                                                <div className="text-xs text-muted-foreground">
                                                    {benefitRequest.benefit_type.code}
                                                </div>
                                            </td>
                                            <td className="px-4 py-3 whitespace-nowrap">
                                                {benefitRequest.request_date}
                                            </td>
                                            <td className="px-4 py-3">
                                                <span
                                                    className={`inline-flex rounded-full px-2.5 py-0.5 text-xs font-semibold capitalize ${statusClass[benefitRequest.status] ?? statusClass.cancelled}`}
                                                >
                                                    {benefitRequest.status}
                                                </span>
                                            </td>
                                            <td className="px-4 py-3">
                                                {benefitRequest.amount
                                                    ? `${benefitRequest.currency ?? ''} ${benefitRequest.amount}`
                                                    : '—'}
                                            </td>
                                            <td className="px-4 py-3 text-right">
                                                <div className="flex justify-end gap-2">
                                                    <Button variant="outline" size="sm" asChild>
                                                        <Link href={`/benefit-requests/${benefitRequest.id}`}>
                                                            <Eye className="mr-1.5 size-3.5" />
                                                            Review
                                                        </Link>
                                                    </Button>
                                                    <DeleteConfirmDialog
                                                        form={destroy.form(benefitRequest.id)}
                                                        title={`Permanently delete request ${benefitRequest.request_no}?`}
                                                        description="This deletes the request, its attachments, and its approval history. This cannot be undone."
                                                        trigger={
                                                            <Button type="button" variant="destructive" size="sm">
                                                                Delete
                                                            </Button>
                                                        }
                                                    />
                                                </div>
                                            </td>
                                        </tr>
                                    ))
                                )}
                            </tbody>
                        </table>
                    </div>
                </div>

                <Pagination
                    links={requests.links}
                    perPage={requests.per_page}
                    onPerPageChange={(per_page) =>
                        router.get(index.url(), { ...filters, per_page }, { preserveScroll: true })
                    }
                />
            </div>

            <Dialog
                open={importDialogOpen}
                onOpenChange={(open) => (open ? setImportDialogOpen(true) : closeImportDialog())}
            >
                <DialogContent className="max-w-lg">
                    <DialogHeader>
                        <DialogTitle className="flex items-center gap-2">
                            <FileSpreadsheet className="size-5 text-emerald-600" />
                            {isBirthdayVoucher ? 'Import Birthday Vouchers' : 'Bulk Import Benefit Requests'}
                        </DialogTitle>
                        <DialogDescription>
                            {isBirthdayVoucher ? 'Birthday Voucher payment records' : 'Upload a completed Excel spreadsheet to import benefit requests.'}
                        </DialogDescription>
                    </DialogHeader>

                    <form onSubmit={submitImport} className="space-y-4 pt-2">
                        <div className="space-y-2">
                            <Label htmlFor="benefits-import-organisation">
                                Organisation <span className="text-destructive" aria-hidden="true">*</span>
                            </Label>
                            <Select
                                required
                                value={importForm.data.organisation_id}
                                onValueChange={(value) => importForm.setData('organisation_id', value)}
                            >
                                <SelectTrigger id="benefits-import-organisation" className="w-full" aria-invalid={Boolean(importForm.errors.organisation_id)}>
                                    <SelectValue placeholder="Select an organisation" />
                                </SelectTrigger>
                                <SelectContent>
                                    {organisations.map((organisation) => (
                                        <SelectItem key={organisation.id} value={String(organisation.id)}>
                                            {organisation.org_name}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                            <InputError message={importForm.errors.organisation_id} />
                        </div>
                        {!isBirthdayVoucher && (
                            <div className="space-y-2">
                                <div className="flex items-center gap-2">
                                    <Checkbox
                                        id="benefits-import-type-in-description"
                                        checked={importForm.data.benefit_type_in_description}
                                        onCheckedChange={(checked) => importForm.setData('benefit_type_in_description', checked === true)}
                                    />
                                    <Label htmlFor="benefits-import-type-in-description">Benefit type is in Description</Label>
                                </div>
                                <InputError message={importForm.errors.benefit_type_in_description} />
                            </div>
                        )}
                        <div className="rounded-lg border border-dashed border-border bg-muted/20 p-4 text-center">
                            <UploadCloud className="mx-auto mb-2 size-8 text-muted-foreground/70" />
                            <p className="text-sm font-medium">
                                Select Excel Spreadsheet <span className="text-destructive" aria-hidden="true">*</span>
                            </p>
                            <p className="mb-3 mt-0.5 text-xs text-muted-foreground">
                                Maximum file size: 5MB (.xlsx)
                            </p>
                            <Input
                                type="file"
                                accept=".xlsx"
                                required
                                onChange={(event) =>
                                    importForm.setData('file', event.target.files?.[0] ?? null)
                                }
                                className="cursor-pointer"
                            />
                            <InputError message={importForm.errors.file} className="mt-2" />
                        </div>

                        {isBirthdayVoucher ? (
                            <dl className="grid grid-cols-[minmax(0,1fr)_minmax(0,1fr)] gap-x-3 gap-y-2 border-t pt-3 text-sm">
                                <dt className="font-medium">ID Card No</dt><dd className="text-muted-foreground">Employee code</dd>
                                <dt className="font-medium">Month Birthday Voucher Received</dt><dd className="text-muted-foreground">Request and payment date</dd>
                                <dt className="font-medium">Birthday Benefit</dt><dd className="text-muted-foreground">Amount and currency</dd>
                            </dl>
                        ) : (
                        <div className="space-y-1.5 rounded-md border bg-muted/40 p-3 text-xs text-muted-foreground">
                            <p className="flex items-center gap-1.5 font-semibold text-foreground">
                                <FileSpreadsheet className="size-3.5 text-primary" />
                                Instructions & Columns:
                            </p>
                            <p>• <strong>employee_code</strong>: Employee code of the claimant.</p>
                            <p>• <strong>benefit_code</strong>: Leave blank to match by <strong>{importForm.data.benefit_type_in_description ? 'Description' : 'Category'}</strong> name.</p>
                            <p>• <strong>request_date</strong> / <strong>paid on</strong>: Use DD-MM-YYYY. Request date must be in the current year.</p>
                            {importForm.data.benefit_type_in_description && (
                                <p>• Paid <strong>SELF</strong> rows use <strong>paid on</strong> when the request date is blank or NA, and AED when currency is blank.</p>
                            )}
                            <p>• <strong>status</strong>: submitted, approved, rejected, paid, or cancelled.</p>
                            <p>• Save as an Excel Workbook (.xlsx). Older .xls files are not supported.</p>
                            <div className="flex flex-wrap items-center gap-3 pt-2">
                                <a
                                    href="/benefit-requests/import/template"
                                    download="benefit_requests_import_template.xlsx"
                                    className="inline-flex items-center gap-1.5 font-semibold text-emerald-600 hover:text-emerald-700 hover:underline"
                                >
                                    <FileSpreadsheet className="size-3.5" />
                                    Download Sample Excel (.xlsx) &rarr;
                                </a>
                            </div>
                        </div>
                        )}

                        <DialogFooter className="pt-2">
                            <Button
                                type="button"
                                variant="outline"
                                onClick={closeImportDialog}
                                disabled={importForm.processing}
                            >
                                Cancel
                            </Button>
                            <Button
                                type="submit"
                                disabled={!importForm.data.organisation_id || importForm.data.file === null || importForm.processing}
                                className="gap-2 bg-emerald-600 text-white hover:bg-emerald-700"
                            >
                                {importForm.processing ? (
                                    <>
                                        <RefreshCw className="size-4 animate-spin" />
                                        Importing...
                                    </>
                                ) : (
                                    <>
                                        <UploadCloud className="size-4" />
                                        Upload & Import
                                    </>
                                )}
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>
        </>
    );
}

BenefitRequestsIndex.layout = {
    breadcrumbs: [
        { title: 'Dashboard', href: dashboard() },
        { title: 'Benefit requests', href: '/benefit-requests' },
    ],
};
