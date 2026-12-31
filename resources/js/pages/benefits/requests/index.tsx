import { Head, Link, router, useForm } from '@inertiajs/react';
import { Eye, FileSpreadsheet, Gift, MoreHorizontal, Pencil, RefreshCw, Trash2, Upload, UploadCloud, UserPlus } from 'lucide-react';
import { useState } from 'react';
import ClaimStatusTotals from '@/components/claim-status-totals';
import type { ClaimStatusTotal } from '@/components/claim-status-totals';
import DateRangeFilters from '@/components/date-range-filters';
import type { DateRange } from '@/components/date-range-filters';
import DeleteConfirmDialog from '@/components/delete-confirm-dialog';
import EmployeeCombobox from '@/components/employee-combobox';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { PaginationFooter } from '@/components/pagination';
import SearchInput from '@/components/search-input';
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
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Textarea } from '@/components/ui/textarea';
import { dashboard } from '@/routes';
import { destroy, exportMethod, index } from '@/routes/benefit-requests';

type BenefitRequestRow = {
    id: number;
    benefit_type_id: number;
    employee_id: number;
    request_no: string;
    request_date: string;
    remarks: string | null;
    status: string;
    amount: string | null;
    net_amount: string | null;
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
    const [deleteTarget, setDeleteTarget] = useState<BenefitRequestRow | null>(null);
    const [editDialogOpen, setEditDialogOpen] = useState(false);
    const [editingRequest, setEditingRequest] = useState<BenefitRequestRow | null>(null);
    const [editBenefitTypeId, setEditBenefitTypeId] = useState('');
    const [editEmployeeId, setEditEmployeeId] = useState('');
    const [editRequestDate, setEditRequestDate] = useState('');
    const [editAmount, setEditAmount] = useState('');
    const [editCurrency, setEditCurrency] = useState('AED');
    const [editOriginalAmount, setEditOriginalAmount] = useState('');
    const [editOriginalCurrency, setEditOriginalCurrency] = useState('AED');
    const [editRemarks, setEditRemarks] = useState('');
    const [editComments, setEditComments] = useState('');
    const [editCommentTouched, setEditCommentTouched] = useState(false);
    const [isSavingEdit, setIsSavingEdit] = useState(false);
    const importForm = useForm<{ benefit_type_in_description: boolean; birthday_voucher: boolean; file: File | null }>({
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

    const openEditDialog = (row: BenefitRequestRow) => {
        const origAmount = row.amount ?? '';
        const origCurrency = row.currency || 'AED';

        setEditingRequest(row);
        setEditBenefitTypeId(String(row.benefit_type_id));
        setEditEmployeeId(String(row.employee_id));
        setEditRequestDate(row.request_date ? row.request_date.split('T')[0] : '');
        setEditAmount(origAmount);
        setEditCurrency(origCurrency);
        setEditOriginalAmount(origAmount);
        setEditOriginalCurrency(origCurrency);
        setEditRemarks(row.remarks ?? '');
        setEditComments('');
        setEditCommentTouched(false);
        setEditDialogOpen(true);
    };

    const syncEditAmountComment = (nextAmount: string, nextCurrency: string) => {
        if (editCommentTouched) {
            return;
        }

        const prevNum = editOriginalAmount === '' ? 0 : Number(editOriginalAmount);
        const nextNum = nextAmount.trim() === '' ? 0 : Number(nextAmount);
        const amountChanged =
            ! Number.isNaN(nextNum) &&
            (prevNum !== nextNum || editOriginalCurrency !== nextCurrency || (editOriginalAmount === '' && nextAmount.trim() !== ''));

        if (amountChanged) {
            const prevDisplay = editOriginalAmount === '' ? '0.00' : editOriginalAmount;
            const nextDisplay = nextAmount.trim() === '' ? '0.00' : nextAmount;
            setEditComments(`Previous amount: ${editOriginalCurrency} ${prevDisplay} -> New amount: ${nextCurrency} ${nextDisplay}`);
        } else {
            setEditComments('');
        }
    };

    const handleUpdateRequest = (event: React.FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        if (! editingRequest) {
            return;
        }

        setIsSavingEdit(true);
        router.patch(
            `/benefit-requests/${editingRequest.id}`,
            {
                benefit_type_id: editBenefitTypeId,
                employee_id: editEmployeeId,
                request_date: editRequestDate,
                amount: editAmount === '' ? null : editAmount,
                currency: editCurrency,
                remarks: editRemarks,
                comments: editComments.trim() || null,
            },
            {
                preserveScroll: true,
                onSuccess: () => {
                    setIsSavingEdit(false);
                    setEditDialogOpen(false);
                    setEditingRequest(null);
                },
                onError: () => {
                    setIsSavingEdit(false);
                },
            },
        );
    };

    const applyFilters = (overrides: Partial<Filters & { per_page?: number }> = {}) => {
        router.get(
            index.url(),
            {
                search,
                status,
                benefit_type_id: benefitTypeId,
                employee_id: employeeId,
                ...dateRange,
                per_page: requests.per_page,
                ...overrides,
            },
            { preserveState: true, preserveScroll: true, replace: true },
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

                <div className="grid gap-3 rounded-xl border border-border/60 bg-card p-4 shadow-sm sm:grid-cols-2 xl:grid-cols-[minmax(0,2fr)_minmax(0,1fr)_minmax(0,1.5fr)_minmax(0,1.5fr)]">
                    <SearchInput
                        value={search}
                        onChange={setSearch}
                        onSearch={(value) => applyFilters({ search: value })}
                        placeholder="Search request, employee, or benefit"
                        className="relative min-w-0"
                    />
                    <Select
                        value={status || 'all'}
                        onValueChange={(val) => {
                            const next = val === 'all' ? '' : val;
                            setStatus(next);
                            applyFilters({ status: next });
                        }}
                    >
                        <SelectTrigger aria-label="Status" className="w-full">
                            <SelectValue placeholder="All statuses" />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value="all">All statuses</SelectItem>
                            <SelectItem value="submitted">Submitted</SelectItem>
                            <SelectItem value="approved">Approved</SelectItem>
                            <SelectItem value="rejected">Rejected</SelectItem>
                            <SelectItem value="paid">Paid</SelectItem>
                            <SelectItem value="cancelled">Cancelled</SelectItem>
                        </SelectContent>
                    </Select>
                    <Select
                        value={benefitTypeId || 'all'}
                        onValueChange={(val) => {
                            const next = val === 'all' ? '' : val;
                            setBenefitTypeId(next);
                            applyFilters({ benefit_type_id: next });
                        }}
                    >
                        <SelectTrigger aria-label="Benefit type" className="w-full">
                            <SelectValue placeholder="All benefit types" />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value="all">All benefit types</SelectItem>
                            {benefitTypes.map(({ id, name, code }) => (
                                <SelectItem key={id} value={String(id)}>
                                    {name} ({code})
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>
                    <EmployeeCombobox
                        options={employees}
                        value={employeeId}
                        onChange={(nextEmployeeId) => {
                            setEmployeeId(nextEmployeeId);
                            applyFilters({ employee_id: nextEmployeeId });
                        }}
                        placeholder="All employees"
                        className="w-full"
                    />
                    <div className="flex flex-wrap items-center justify-between gap-3 border-t border-border/60 pt-3 sm:col-span-full">
                        <DateRangeFilters
                            value={dateRange}
                            onChange={(next) => {
                                setDateRange(next);
                                applyFilters({
                                    date_from: next.date_from ?? '',
                                    date_to: next.date_to ?? '',
                                });
                            }}
                        />
                        {hasActiveFilters && (
                            <Button
                                type="button"
                                variant="outline"
                                className="ml-auto"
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

                <ClaimStatusTotals totals={statusTotals} />

                <div className="overflow-hidden rounded-xl border border-border/60 bg-card shadow-sm">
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
                                    <th className="px-4 py-3 font-medium">Net amount</th>
                                    <th className="px-4 py-3 text-right font-medium">Action</th>
                                </tr>
                            </thead>
                            <tbody>
                                {requests.data.length === 0 ? (
                                    <tr>
                                        <td
                                            colSpan={8}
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
                                            <td className="px-4 py-3">
                                                {benefitRequest.net_amount
                                                    ? `${benefitRequest.currency ?? ''} ${benefitRequest.net_amount}`
                                                    : '—'}
                                            </td>
                                            <td className="px-4 py-3 text-right">
                                                <DropdownMenu>
                                                    <DropdownMenuTrigger asChild>
                                                        <Button
                                                            variant="ghost"
                                                            size="sm"
                                                            className="h-8 w-8 p-0"
                                                            title="Actions"
                                                        >
                                                            <MoreHorizontal className="size-4" />
                                                            <span className="sr-only">Open actions menu</span>
                                                        </Button>
                                                    </DropdownMenuTrigger>
                                                    <DropdownMenuContent align="end" className="w-40">
                                                        <DropdownMenuItem asChild>
                                                            <Link href={`/benefit-requests/${benefitRequest.id}`}>
                                                                <Eye className="size-3.5" />
                                                                Review
                                                            </Link>
                                                        </DropdownMenuItem>
                                                        <DropdownMenuItem onClick={() => openEditDialog(benefitRequest)}>
                                                            <Pencil className="size-3.5" />
                                                            Edit
                                                        </DropdownMenuItem>
                                                        <DropdownMenuSeparator />
                                                        <DropdownMenuItem
                                                            variant="destructive"
                                                            onClick={() => setDeleteTarget(benefitRequest)}
                                                        >
                                                            <Trash2 className="size-3.5" />
                                                            Delete
                                                        </DropdownMenuItem>
                                                    </DropdownMenuContent>
                                                </DropdownMenu>
                                            </td>
                                        </tr>
                                    ))
                                )}
                            </tbody>
                        </table>
                    </div>

                    <PaginationFooter
                        currentPage={requests.current_page}
                        lastPage={requests.last_page}
                        total={requests.total}
                        itemLabel="requests"
                        links={requests.links}
                        perPage={requests.per_page}
                        onPerPageChange={(per_page) =>
                            router.get(index.url(), { ...filters, per_page }, { preserveScroll: true })
                        }
                    />
                </div>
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
                                disabled={importForm.data.file === null || importForm.processing}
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

            {/* Edit Benefit Request Dialog */}
            <Dialog open={editDialogOpen} onOpenChange={setEditDialogOpen}>
                <DialogContent className="max-w-2xl sm:max-w-2xl">
                    <DialogHeader>
                        <DialogTitle className="flex items-center gap-2">
                            <Pencil className="size-5 text-primary" />
                            Edit Benefit Request {editingRequest?.request_no}
                        </DialogTitle>
                        <DialogDescription>
                            Update benefit request details. Changes and comments are logged to the review history.
                        </DialogDescription>
                    </DialogHeader>

                    <form onSubmit={handleUpdateRequest} className="space-y-4 pt-2">
                        <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                            <div className="min-w-0 space-y-1.5">
                                <Label htmlFor="edit_benefit_type_id">
                                    Benefit Type <span className="text-destructive">*</span>
                                </Label>
                                <Select value={editBenefitTypeId} onValueChange={setEditBenefitTypeId} required>
                                    <SelectTrigger className="w-full min-w-0" id="edit_benefit_type_id">
                                        <SelectValue className="min-w-0 truncate" placeholder="Select benefit type" />
                                    </SelectTrigger>
                                    <SelectContent>
                                        {benefitTypes.map((type) => (
                                            <SelectItem key={type.id} value={String(type.id)}>
                                                {type.name} ({type.code})
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                            </div>

                            <div className="min-w-0 space-y-1.5">
                                <Label htmlFor="edit_employee_id">
                                    Employee <span className="text-destructive">*</span>
                                </Label>
                                <EmployeeCombobox
                                    id="edit_employee_id"
                                    value={editEmployeeId}
                                    onChange={setEditEmployeeId}
                                    options={employees}
                                    placeholder="Select employee"
                                />
                            </div>
                        </div>

                        <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                            <div className="space-y-1.5">
                                <Label htmlFor="edit_benefit_amount">Amount</Label>
                                <div className="flex">
                                    <Select
                                        value={editCurrency}
                                        onValueChange={(val) => {
                                            setEditCurrency(val);
                                            syncEditAmountComment(editAmount, val);
                                        }}
                                    >
                                        <SelectTrigger id="edit_benefit_currency" className="w-[95px] shrink-0 rounded-r-none border-r-0 focus:z-10">
                                            <SelectValue />
                                        </SelectTrigger>
                                        <SelectContent>
                                            <SelectItem value="AED">AED</SelectItem>
                                            <SelectItem value="SAR">SAR</SelectItem>
                                            <SelectItem value="INR">INR</SelectItem>
                                            <SelectItem value="USD">USD</SelectItem>
                                            <SelectItem value="EUR">EUR</SelectItem>
                                        </SelectContent>
                                    </Select>
                                    <Input
                                        id="edit_benefit_amount"
                                        type="number"
                                        step="0.01"
                                        min="0"
                                        value={editAmount}
                                        onChange={(e) => {
                                            const val = e.target.value;
                                            setEditAmount(val);
                                            syncEditAmountComment(val, editCurrency);
                                        }}
                                        className="flex-1 rounded-l-none focus:z-10"
                                    />
                                </div>
                            </div>

                            <div className="space-y-1.5">
                                <Label htmlFor="edit_request_date">
                                    Request Date <span className="text-destructive">*</span>
                                </Label>
                                <Input
                                    id="edit_request_date"
                                    type="date"
                                    value={editRequestDate}
                                    onChange={(e) => setEditRequestDate(e.target.value)}
                                    required
                                />
                            </div>
                        </div>

                        <div className="space-y-1.5">
                            <Label htmlFor="edit_remarks">Remarks</Label>
                            <Textarea
                                id="edit_remarks"
                                rows={2}
                                value={editRemarks}
                                onChange={(e) => setEditRemarks(e.target.value)}
                                className="resize-none"
                            />
                        </div>

                        <div className="space-y-1.5">
                            <Label htmlFor="edit_benefit_comments">Edit History Comment</Label>
                            <Textarea
                                id="edit_benefit_comments"
                                rows={2}
                                placeholder="Auto-filled when amount changes, or type your own comment..."
                                value={editComments}
                                onChange={(e) => {
                                    setEditCommentTouched(true);
                                    setEditComments(e.target.value);
                                }}
                                className="resize-none"
                            />
                        </div>

                        <DialogFooter className="pt-2">
                            <Button
                                type="button"
                                variant="outline"
                                onClick={() => setEditDialogOpen(false)}
                                disabled={isSavingEdit}
                            >
                                Cancel
                            </Button>
                            <Button type="submit" disabled={isSavingEdit}>
                                {isSavingEdit ? 'Saving...' : 'Save Changes'}
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>

            {deleteTarget && (
                <DeleteConfirmDialog
                    open={Boolean(deleteTarget)}
                    onOpenChange={(open) => {
                        if (! open) {
                            setDeleteTarget(null);
                        }
                    }}
                    trigger={null}
                    form={destroy.form(deleteTarget.id)}
                    title={`Permanently delete request ${deleteTarget.request_no}?`}
                    description="This deletes the request, its attachments, and its approval history. This cannot be undone."
                />
            )}
        </>
    );
}

BenefitRequestsIndex.layout = {
    breadcrumbs: [
        { title: 'Dashboard', href: dashboard() },
        { title: 'Benefit requests', href: '/benefit-requests' },
    ],
};
