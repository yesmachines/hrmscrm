import { Head, Link, router, useForm } from '@inertiajs/react';
import { ChevronDown, Download, FileSpreadsheet, Pencil, Plus, RefreshCw, Trash2, UploadCloud } from 'lucide-react';
import { useState } from 'react';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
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
    DropdownMenuLabel,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { Input } from '@/components/ui/input';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { dashboard } from '@/routes';

type DeductionRow = {
    id: number;
    deduction_type: string | null;
    deduction_type_code: string | null;
    employee_name: string | null;
    employee_code: string | null;
    total_amount: string;
    currency: string;
    paid_back: 'installment' | 'one_time';
    deduction_start: string | null;
    through_months: number | null;
    installment_amount: string;
    status: 'pending' | 'active' | 'completed' | 'cancelled';
    remark: string | null;
};

type Props = {
    deductions: {
        data: DeductionRow[];
        links: { url: string | null; label: string; active: boolean }[];
    };
    importResult: { importedCount: number; errors: string[] } | null;
    filters: {
        search: string;
        status: string;
        per_page: number;
    };
};

export default function DeductionsIndex({ deductions, importResult, filters }: Props) {
    const [search, setSearch] = useState(filters.search);
    const [status, setStatus] = useState(filters.status);
    const [importDialogOpen, setImportDialogOpen] = useState(false);
    const importForm = useForm<{ file: File | null }>({ file: null });

    const closeImportDialog = () => {
        setImportDialogOpen(false);
        importForm.reset();
        importForm.clearErrors();
    };

    const handleBulkImport = (event: React.FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        importForm.post('/deductions/bulk-import', {
            forceFormData: true,
            onSuccess: closeImportDialog,
        });
    };

    const applyFilters = () => {
        router.get(
            '/deductions',
            { search, status, per_page: filters.per_page },
            { preserveState: true, preserveScroll: true, replace: true },
        );
    };

    return (
        <>
            <Head title="Deductions" />
            <div className="mx-auto flex w-full max-w-full flex-1 flex-col gap-6 p-6 md:p-8 2xl:max-w-[1600px]">
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <Heading
                        title="Deductions"
                        description="View and manage employee deductions"
                    />
                    <div className="flex flex-wrap items-center gap-2.5">
                        <DropdownMenu>
                            <DropdownMenuTrigger asChild>
                                <Button variant="outline" className="gap-2 shadow-2xs">
                                    <FileSpreadsheet className="size-4 text-emerald-600" />
                                    <span>Import &amp; Template</span>
                                    <ChevronDown className="size-3.5 text-muted-foreground" />
                                </Button>
                            </DropdownMenuTrigger>
                            <DropdownMenuContent align="end" className="w-56">
                                <DropdownMenuLabel className="text-xs font-normal text-muted-foreground">
                                    Bulk Operations
                                </DropdownMenuLabel>
                                <DropdownMenuItem
                                    onClick={() => setImportDialogOpen(true)}
                                    className="cursor-pointer gap-2"
                                >
                                    <UploadCloud className="size-4 text-primary" />
                                    <span>Bulk Import Deductions</span>
                                </DropdownMenuItem>
                                <DropdownMenuSeparator />
                                <DropdownMenuLabel className="text-xs font-normal text-muted-foreground">
                                    Download Formats
                                </DropdownMenuLabel>
                                <DropdownMenuItem asChild>
                                    <a
                                        href="/deductions/template?format=excel"
                                        download="deductions_bulk_import_template.xlsx"
                                        className="flex cursor-pointer items-center gap-2"
                                    >
                                        <FileSpreadsheet className="size-4 text-emerald-600" />
                                        <span>Sample Excel (.xlsx)</span>
                                    </a>
                                </DropdownMenuItem>
                                <DropdownMenuItem asChild>
                                    <a
                                        href="/deductions/template?format=csv"
                                        download="deductions_bulk_import_template.csv"
                                        className="flex cursor-pointer items-center gap-2"
                                    >
                                        <Download className="size-4 text-muted-foreground" />
                                        <span>Sample CSV (.csv)</span>
                                    </a>
                                </DropdownMenuItem>
                            </DropdownMenuContent>
                        </DropdownMenu>
                        <Button variant="outline" asChild>
                            <Link href="/deductions/apply" prefetch>
                                Apply deductions
                            </Link>
                        </Button>
                        <Button asChild>
                            <Link href="/deductions/create" prefetch>
                                <Plus className="size-4" />
                                Add deduction
                            </Link>
                        </Button>
                    </div>
                </div>

                {importResult && (
                    <section role="status" className="space-y-2 rounded-md border border-amber-500/40 bg-amber-500/10 p-4 text-sm">
                        <p className="font-medium">
                            Deductions imported: {importResult.importedCount}. Rows skipped: {importResult.errors.length}.
                        </p>
                        <ul className="max-h-40 list-disc space-y-1 overflow-auto break-words pl-5">
                            {importResult.errors.map((error) => <li key={error}>{error}</li>)}
                        </ul>
                    </section>
                )}

                <div className="flex flex-wrap gap-3">
                    <Input
                        value={search}
                        onChange={(event) => setSearch(event.target.value)}
                        onKeyDown={(event) => {
                            if (event.key === 'Enter') applyFilters();
                        }}
                        placeholder="Search deductions..."
                        className="max-w-sm"
                    />
                    <Select value={status || 'all'} onValueChange={(value) => setStatus(value === 'all' ? '' : value)}>
                        <SelectTrigger className="w-44">
                            <SelectValue placeholder="All statuses" />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value="all">All statuses</SelectItem>
                            <SelectItem value="pending">Pending</SelectItem>
                            <SelectItem value="active">Active</SelectItem>
                            <SelectItem value="completed">Completed</SelectItem>
                            <SelectItem value="cancelled">Cancelled</SelectItem>
                        </SelectContent>
                    </Select>
                    <Button variant="outline" onClick={applyFilters}>Apply</Button>
                </div>

                <div className="overflow-x-auto rounded-xl border">
                    <table className="w-full text-sm">
                        <thead className="bg-muted/50">
                            <tr>
                                <th className="px-4 py-3 text-left">Employee</th>
                                <th className="px-4 py-3 text-left">Type</th>
                                <th className="px-4 py-3 text-left">Amount</th>
                                <th className="px-4 py-3 text-left">Payment</th>
                                <th className="px-4 py-3 text-left">EMI</th>
                                <th className="px-4 py-3 text-left">Status</th>
                                <th className="px-4 py-3 text-right">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            {deductions.data.map((deduction) => (
                                <tr key={deduction.id} className="border-t">
                                    <td className="px-4 py-3">
                                        {deduction.employee_name ?? 'Employee'}
                                        <div className="text-xs text-muted-foreground">{deduction.employee_code}</div>
                                    </td>
                                    <td className="px-4 py-3">
                                        {deduction.deduction_type ?? '—'}
                                        <div className="text-xs text-muted-foreground">{deduction.deduction_type_code}</div>
                                    </td>
                                    <td className="px-4 py-3">{deduction.currency} {deduction.total_amount}</td>
                                    <td className="px-4 py-3">
                                        {deduction.paid_back === 'one_time' ? 'One time' : `Installment: ${deduction.installment_amount} / month`}
                                    </td>
                                    <td className="px-4 py-3">
                                        <div>{deduction.deduction_start ? `Start: ${deduction.deduction_start}` : '—'}</div>
                                        <div>
                                            {deduction.through_months && deduction.through_months > 0
                                                ? `Months: ${deduction.through_months}`
                                                : '—'}
                                        </div>
                                    </td>
                                    <td className="px-4 py-3 capitalize">{deduction.status}</td>
                                    <td className="px-4 py-3">
                                        <div className="flex justify-end gap-2">
                                            <Button variant="outline" size="sm" asChild>
                                                <Link href={`/deductions/${deduction.id}/edit`}>
                                                    <Pencil className="size-4" />
                                                    
                                                </Link>
                                            </Button>
                                            <Button
                                                variant="destructive"
                                                size="sm"
                                                onClick={() => {
                                                    if (confirm('Delete this deduction and its recovery/history records?')) {
                                                        router.delete(`/deductions/${deduction.id}`);
                                                    }
                                                }}
                                            >
                                                <Trash2 className="size-4" />
                                                
                                            </Button>
                                        </div>
                                    </td>
                                </tr>
                            ))}
                            {deductions.data.length === 0 && (
                                <tr><td colSpan={7} className="px-4 py-10 text-center text-muted-foreground">No deductions found.</td></tr>
                            )}
                        </tbody>
                    </table>
                </div>

                <div className="flex flex-wrap gap-2">
                    {deductions.links.map((link, index) => (
                        <Button
                            key={`${link.label}-${index}`}
                            variant={link.active ? 'default' : 'outline'}
                            size="sm"
                            disabled={!link.url}
                            onClick={() => link.url && router.get(link.url)}
                        >
                            <span dangerouslySetInnerHTML={{ __html: link.label }} />
                        </Button>
                    ))}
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
                            Bulk Import Employee Deductions
                        </DialogTitle>
                        <DialogDescription>
                            Upload a completed Excel (.xlsx) or CSV file to import deductions.
                        </DialogDescription>
                    </DialogHeader>

                    <form onSubmit={handleBulkImport} className="space-y-4 pt-2">
                        <div className="rounded-lg border border-dashed border-border bg-muted/20 p-4 text-center">
                            <UploadCloud className="mx-auto mb-2 size-8 text-muted-foreground/70" />
                            <p className="text-sm font-medium">
                                Select Import File <span className="text-destructive" aria-hidden="true">*</span>
                            </p>
                            <p className="mt-0.5 mb-3 text-xs text-muted-foreground">
                                Maximum file size: 5MB (.xlsx, .csv, .txt)
                            </p>
                            <Input
                                type="file"
                                accept=".xlsx,.csv,.txt"
                                required
                                onChange={(event) => importForm.setData('file', event.target.files?.[0] ?? null)}
                                className="cursor-pointer"
                            />
                            <InputError message={importForm.errors.file} className="mt-2" />
                        </div>

                        <div className="space-y-1.5 rounded-md border bg-muted/40 p-3 text-xs text-muted-foreground">
                            <p className="flex items-center gap-1.5 font-semibold text-foreground">
                                <Download className="size-3.5 text-primary" />
                                Instructions &amp; Columns:
                            </p>
                            <p>• <strong>EMP ID</strong>: Employee code (e.g. Y1214-01), email, or numeric ID.</p>
                            <p>• <strong>DEDUCTION TYPE</strong>: Short code or name (e.g. LRF, MPD, LOAN, LOP).</p>
                            <p>• <strong>PAID BACK</strong>: one_time (default) or installment.</p>
                            <p>• <strong>STATUS</strong>: pending, active (default), completed, or cancelled.</p>
                            <div className="pt-2">
                                <a
                                    href="/deductions/template?format=excel"
                                    download="deductions_bulk_import_template.xlsx"
                                    className="inline-flex items-center gap-1.5 font-semibold text-emerald-600 hover:text-emerald-700 hover:underline"
                                >
                                    <FileSpreadsheet className="size-3.5" />
                                    Download Sample Excel (.xlsx) &rarr;
                                </a>
                            </div>
                        </div>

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
                                disabled={!importForm.data.file || importForm.processing}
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
                                        Upload &amp; Import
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

DeductionsIndex.layout = {
    breadcrumbs: [
        { title: 'Dashboard', href: dashboard() },
        { title: 'Deductions', href: '/deductions' },
    ],
};
