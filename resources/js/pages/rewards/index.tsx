import { Head, Link, router, useForm } from '@inertiajs/react';
import {
    Award,
    Banknote,
    Calendar,
    CheckCircle2,
    ChevronDown,
    Clock,
    DollarSign,
    Download,
    Eye,
    FileSpreadsheet,
    FileText,
    Filter,
    FolderTree,
    History,
    MoreHorizontal,
    Pencil,
    Plus,
    Printer,
    RefreshCw,
    Search,
    SlidersHorizontal,
    Trash2,
    UploadCloud,
    User,
    X,
    XCircle,
} from 'lucide-react';
import { useState } from 'react';
import ClaimStatusTotals from '@/components/claim-status-totals';
import type { ClaimStatusTotal } from '@/components/claim-status-totals';
import DateRangeFilters from '@/components/date-range-filters';
import type { DateRange } from '@/components/date-range-filters';
import EmployeeCombobox from '@/components/employee-combobox';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import SearchInput from '@/components/search-input';
import Pagination from '@/components/pagination';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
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
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { Textarea } from '@/components/ui/textarea';
import { formatDate } from '@/lib/date-format';
import { dashboard } from '@/routes';
import { exportMethod, index } from '@/routes/rewards';

interface RewardCategoryItem {
    id: number;
    reward_name: string;
    short_code: string;
}

interface EmployeeItem {
    id: number;
    user_id: number;
    emp_num: string;
    designation?: string;
    user?: {
        id: number;
        name: string;
        email?: string;
    } | null;
}

interface ApprovalStatusItem {
    id: number;
    reward_id: number;
    status: 'pending' | 'approved' | 'rejected' | 'cancelled' | 'paid';
    payment_status?: 'not_applicable' | 'OTP' | 'OTPAD' | 'paid';
    amount?: number | string;
    currency?: string;
    done_by: number | null;
    done_on: string;
    comments: string | null;
    done_by_user?: {
        id: number;
        name: string;
    } | null;
}

interface RewardItem {
    id: number;
    claim_no: string;
    category_id: number;
    submitted_by: number | null;
    amount: number | string;
    currency?: string;
    approval_amount?: number | string;
    total_deduction?: number | string;
    total_paid?: number | string;
    remaining_payable?: number | string;
    rejected_amount?: number | string;
    status: 'pending' | 'approved' | 'rejected' | 'cancelled' | 'paid';
    payment_status?: 'not_applicable' | 'OTP' | 'OTPAD' | 'paid';
    description: string;
    document_path: string | null;
    document_file?: string | null;
    submitted_date: string;
    created_at: string;
    updated_at: string;
    category?: RewardCategoryItem;
    employee?: EmployeeItem | null;
    approval_statuses?: ApprovalStatusItem[];
}

interface PaginatedRewards {
    per_page: number;
    data: RewardItem[];
    current_page: number;
    last_page: number;
    total: number;
    links: { url: string | null; label: string; active: boolean }[];
}

interface SummaryMetrics {
    total_claims: number;
    paid_this_month: number;
    pending_count: number;
    pending_amount: number;
    approved_count: number;
    approved_amount: number;
}

interface Props {
    summary: SummaryMetrics;
    rewards: PaginatedRewards;
    categories: RewardCategoryItem[];
    employees: EmployeeItem[];
    employeeOptions: { value: string; label: string }[];
    statusTotals: ClaimStatusTotal[];
    listingTotals?: ClaimStatusTotal[];
    organisations: { id: number; org_name: string }[];
    importResult: { importedCount: number; errors: string[] } | null;
    filters: DateRange & {
        status?: string;
        category_id?: string;
        employee_id?: string;
        date_filter?: string;
        search?: string;
    };
    isHrOrFinance?: boolean;
}

export default function RewardsIndex({
    summary,
    rewards,
    categories,
    employees,
    employeeOptions,
    statusTotals,
    listingTotals,
    organisations,
    importResult,
    filters,
    isHrOrFinance = false,
}: Props) {
    const hasActiveFilters = Boolean(
        filters.search?.trim() ||
            filters.employee_id ||
            filters.date_from ||
            filters.date_to ||
            (filters.status && filters.status !== 'all') ||
            (filters.category_id && filters.category_id !== 'all') ||
            (filters.date_filter && filters.date_filter !== 'all'),
    );
    const [searchTerm, setSearchTerm] = useState(filters.search || '');
    const [statusFilter, setStatusFilter] = useState(filters.status || 'all');
    const [categoryFilter, setCategoryFilter] = useState(filters.category_id || 'all');
    const [dateFilter, setDateFilter] = useState(filters.date_filter || 'all');
    const [dateRange, setDateRange] = useState<DateRange>({
        date_from: filters.date_from,
        date_to: filters.date_to,
    });

    // Dialog state for Add / Nominate Reward Claim
    const [applyDialogOpen, setApplyDialogOpen] = useState(false);
    const [formCategoryId, setFormCategoryId] = useState('');
    const [formSubmittedBy, setFormSubmittedBy] = useState('');
    const [formAmount, setFormAmount] = useState('');
    const [formApprovalAmount, setFormApprovalAmount] = useState('');
    const [formCurrency, setFormCurrency] = useState('AED');
    const [formStatus, setFormStatus] = useState<'pending' | 'approved'>('pending');
    const [formPaymentStatus, setFormPaymentStatus] = useState<'not_applicable' | 'OTP' | 'OTPAD' | 'paid'>('not_applicable');
    const [formSubmittedDate, setFormSubmittedDate] = useState(new Date().toISOString().split('T')[0]);
    const [formComments, setFormComments] = useState('');
    const [formDescription, setFormDescription] = useState('');
    const [formDocument, setFormDocument] = useState<File | null>(null);
    const [isSubmitting, setIsSubmitting] = useState(false);

    // Dialog state for Claim Details & Approval Audit Trail
    const [detailDialogOpen, setDetailDialogOpen] = useState(false);
    const [importDialogOpen, setImportDialogOpen] = useState(false);
    const importForm = useForm<{ award_year: string; file: File | null }>({ award_year: '', file: null });
    const [selectedReward, setSelectedReward] = useState<RewardItem | null>(null);
    const [actionComment, setActionComment] = useState('');
    const [actionApprovalAmount, setActionApprovalAmount] = useState('');
    const [actionPaidAmount, setActionPaidAmount] = useState('');
    const [isUpdatingStatus, setIsUpdatingStatus] = useState(false);

    // Dialog state for Edit Reward Claim
    const [editDialogOpen, setEditDialogOpen] = useState(false);
    const [editingReward, setEditingReward] = useState<RewardItem | null>(null);
    const [editCategoryId, setEditCategoryId] = useState('');
    const [editSubmittedBy, setEditSubmittedBy] = useState('');
    const [editAmount, setEditAmount] = useState('');
    const [editApprovalAmount, setEditApprovalAmount] = useState('');
    const [editCurrency, setEditCurrency] = useState('AED');
    const [editOriginalAmount, setEditOriginalAmount] = useState('');
    const [editOriginalCurrency, setEditOriginalCurrency] = useState('AED');
    const [editSubmittedDate, setEditSubmittedDate] = useState('');
    const [editDescription, setEditDescription] = useState('');
    const [editDocument, setEditDocument] = useState<File | null>(null);
    const [editComments, setEditComments] = useState('');
    const [editCommentTouched, setEditCommentTouched] = useState(false);
    const [isSavingEdit, setIsSavingEdit] = useState(false);

    const applyFilters = (newFilters: Props['filters']) => {
        router.get(
            index.url(),
            {
                status: newFilters.status ?? statusFilter,
                category_id: newFilters.category_id ?? categoryFilter,
                employee_id: newFilters.employee_id ?? filters.employee_id,
                date_filter: newFilters.date_filter ?? dateFilter,
                search: newFilters.search ?? searchTerm,
                date_from: newFilters.date_from ?? filters.date_from,
                date_to: newFilters.date_to ?? filters.date_to,
                per_page: rewards.per_page,
            },
            {
                preserveState: true,
                preserveScroll: true,
            }
        );
    };

    const handleSearchSubmit = (e: React.FormEvent) => {
        e.preventDefault();
        applyFilters({ search: searchTerm });
    };

    const resetClaimForm = () => {
        setFormCategoryId('');
        setFormSubmittedBy('');
        setFormAmount('');
        setFormApprovalAmount('');
        setFormCurrency('AED');
        setFormStatus('pending');
        setFormPaymentStatus('not_applicable');
        setFormSubmittedDate(new Date().toISOString().split('T')[0]);
        setFormComments('');
        setFormDescription('');
        setFormDocument(null);
    };

    const closeImportDialog = () => {
        setImportDialogOpen(false);
        importForm.reset();
        importForm.clearErrors();
    };

    const handleBulkImport = (event: React.FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        importForm.post('/rewards/bulk-import', {
            forceFormData: true,
            onSuccess: closeImportDialog,
        });
    };

    const handleApplyClaim = (e: React.FormEvent) => {
        e.preventDefault();
        setIsSubmitting(true);

        const formData = new FormData();
        formData.append('category_id', formCategoryId);

        if (formSubmittedBy && formSubmittedBy !== 'none') {
            formData.append('submitted_by', formSubmittedBy);
        }

        formData.append('amount', formAmount);
        if (formStatus === 'approved' && formApprovalAmount.trim() !== '') {
            formData.append('approval_amount', formApprovalAmount);
        }
        formData.append('currency', formCurrency);
        formData.append('status', formStatus);
        formData.append('payment_status', formStatus === 'pending' ? 'not_applicable' : formPaymentStatus);

        if (formSubmittedDate) {
            formData.append('submitted_date', formSubmittedDate);
        }

        if (formComments) {
            formData.append('comments', formComments);
        }

        formData.append('description', formDescription);

        if (formDocument) {
            formData.append('document', formDocument);
        }

        router.post('/rewards', formData, {
            onSuccess: () => {
                setIsSubmitting(false);
                setApplyDialogOpen(false);
                resetClaimForm();
            },
            onError: () => {
                setIsSubmitting(false);
            },
        });
    };

    const openDetailDialog = (reward: RewardItem) => {
        setSelectedReward(reward);
        setActionComment('');
        const claimAmount = String(reward.amount ?? '');
        const approvalAmt = Number(reward.approval_amount) > 0 ? Number(reward.approval_amount) : Number(reward.amount || 0);
        const remainingAmt = Number(reward.remaining_payable) > 0 ? Number(reward.remaining_payable) : approvalAmt;
        setActionApprovalAmount(claimAmount);
        setActionPaidAmount(remainingAmt > 0 ? String(remainingAmt) : '');
        setDetailDialogOpen(true);
    };

    const openEditDialog = (reward: RewardItem) => {
        const isApproved = reward.status === 'approved';
        const claimAmount = String(reward.amount ?? '');
        const apprAmount = isApproved && Number(reward.approval_amount) > 0
            ? String(reward.approval_amount)
            : claimAmount;
        const origCurrency = reward.currency || 'AED';

        setEditingReward(reward);
        setEditCategoryId(String(reward.category_id));
        setEditSubmittedBy(reward.submitted_by ? String(reward.submitted_by) : 'none');
        setEditAmount(claimAmount);
        setEditApprovalAmount(apprAmount);
        setEditCurrency(origCurrency);
        setEditOriginalAmount(apprAmount);
        setEditOriginalCurrency(origCurrency);
        setEditSubmittedDate(reward.submitted_date ? reward.submitted_date.split('T')[0] : '');
        setEditDescription(reward.description || '');
        setEditDocument(null);
        setEditComments('');
        setEditCommentTouched(false);
        setEditDialogOpen(true);
    };

    const syncEditAmountComment = (nextAmount: string, nextCurrency: string) => {
        if (editCommentTouched) {
            return;
        }

        const prevNum = Number(editOriginalAmount);
        const nextNum = Number(nextAmount);
        const amountChanged = nextAmount.trim() !== '' && ! Number.isNaN(nextNum) && (prevNum !== nextNum || editOriginalCurrency !== nextCurrency);

        if (amountChanged) {
            setEditComments(`Previous amount: ${editOriginalCurrency} ${editOriginalAmount} -> New amount: ${nextCurrency} ${nextAmount}`);
        } else {
            setEditComments('');
        }
    };

    const handleUpdateReward = (e: React.FormEvent) => {
        e.preventDefault();
        if (!editingReward) {
            return;
        }

        setIsSavingEdit(true);
        const formData = new FormData();
        formData.append('_method', 'PATCH');
        formData.append('category_id', editCategoryId);

        if (editSubmittedBy && editSubmittedBy !== 'none') {
            formData.append('submitted_by', editSubmittedBy);
        }

        formData.append('amount', editAmount);
        if (editingReward.status === 'approved') {
            formData.append('approval_amount', editApprovalAmount);
        }
        formData.append('currency', editCurrency);

        if (editSubmittedDate) {
            formData.append('submitted_date', editSubmittedDate);
        }

        formData.append('description', editDescription);

        if (editComments.trim()) {
            formData.append('comments', editComments.trim());
        }

        if (editDocument) {
            formData.append('document', editDocument);
        }

        router.post(`/rewards/${editingReward.id}`, formData, {
            preserveScroll: true,
            onSuccess: () => {
                setIsSavingEdit(false);
                setEditDialogOpen(false);
                setEditingReward(null);
            },
            onError: () => {
                setIsSavingEdit(false);
            },
        });
    };

    const handleUpdateStatus = (newStatus: 'approved' | 'paid' | 'rejected' | 'cancelled') => {
        if (!selectedReward) {
            return;
        }

        if (newStatus === 'rejected' && !actionComment.trim()) {
            alert('Rejection reason / comment is required when rejecting a reward claim.');

            return;
        }

        setIsUpdatingStatus(true);
        const payload: Record<string, string> = {
            status: newStatus,
            comments: actionComment,
        };

        if (newStatus === 'approved' && actionApprovalAmount.trim() !== '') {
            payload.approval_amount = actionApprovalAmount;
        }

        if (newStatus === 'paid' && actionPaidAmount.trim() !== '') {
            payload.paid_amount = actionPaidAmount;
        }

        router.post(`/rewards/${selectedReward.id}/status`, payload, {
            preserveScroll: true,
            onSuccess: () => {
                setIsUpdatingStatus(false);
                setActionComment('');
                setActionApprovalAmount('');
                setActionPaidAmount('');
                setDetailDialogOpen(false);
                setSelectedReward(null);
            },
            onError: () => {
                setIsUpdatingStatus(false);
            },
        });
    };

    const handleDeleteReward = (reward: RewardItem) => {
        if (confirm(`Are you sure you want to delete claim ${reward.claim_no}?`)) {
            router.delete(`/rewards/${reward.id}`, {
                preserveScroll: true,
                onSuccess: () => {
                    if (selectedReward?.id === reward.id) {
                        setDetailDialogOpen(false);
                        setSelectedReward(null);
                    }
                },
            });
        }
    };

    const formatCurrency = (val: number | string, curr: string = 'AED') => {
        const num = Number(val) || 0;

        try {
            return new Intl.NumberFormat('en-US', {
                style: 'currency',
                currency: curr || 'AED',
                maximumFractionDigits: 2,
            }).format(num);
        } catch {
            return `${curr} ${num.toFixed(2)}`;
        }
    };

    const getStatusBadge = (status: string) => {
        switch (status) {
            case 'pending':
                return (
                    <Badge variant="outline" className="border-amber-400 bg-amber-50 text-amber-700 dark:bg-amber-950/40 dark:text-amber-400 flex items-center gap-1 font-medium">
                        <Clock className="size-3" />
                        Pending Approval
                    </Badge>
                );
            case 'approved':
                return (
                    <Badge variant="outline" className="border-blue-400 bg-blue-50 text-blue-700 dark:bg-blue-950/40 dark:text-blue-400 flex items-center gap-1 font-medium">
                        <CheckCircle2 className="size-3" />
                        Approved
                    </Badge>
                );
            case 'paid':
                return (
                    <Badge variant="outline" className="border-emerald-400 bg-emerald-50 text-emerald-700 dark:bg-emerald-950/40 dark:text-emerald-400 flex items-center gap-1 font-medium">
                        <DollarSign className="size-3" />
                        Paid
                    </Badge>
                );
            case 'rejected':
                return (
                    <Badge variant="outline" className="border-rose-400 bg-rose-50 text-rose-700 dark:bg-rose-950/40 dark:text-rose-400 flex items-center gap-1 font-medium">
                        <XCircle className="size-3" />
                        Rejected
                    </Badge>
                );
            case 'cancelled':
                return (
                    <Badge variant="outline" className="border-slate-400 bg-slate-50 text-slate-700 dark:bg-slate-900/40 dark:text-slate-300 flex items-center gap-1 font-medium">
                        <X className="size-3" />
                        Cancelled
                    </Badge>
                );
            default:
                return <Badge variant="secondary">{status}</Badge>;
        }
    };

    const getPaymentStatusBadge = (paymentStatus?: string) => {
        switch (paymentStatus) {
            case 'paid':
                return (
                    <Badge variant="outline" className="border-emerald-400 bg-emerald-50 text-emerald-700 dark:bg-emerald-950/40 dark:text-emerald-400 flex items-center gap-1 font-medium">
                        <DollarSign className="size-3" />
                        Paid
                    </Badge>
                );
            case 'OTP':
                return (
                    <Badge variant="outline" className="border-cyan-400 bg-cyan-50 text-cyan-700 dark:bg-cyan-950/40 dark:text-cyan-400 font-medium">
                        OTP
                    </Badge>
                );
            case 'OTPAD':
                return (
                    <Badge variant="outline" className="border-purple-400 bg-purple-50 text-purple-700 dark:bg-purple-950/40 dark:text-purple-400 font-medium">
                        OTPAD
                    </Badge>
                );
            default:
                return null;
        }
    };

    return (
        <>
            <Head title="Rewards & Claims" />

            <div className="mx-auto flex w-full max-w-full 2xl:max-w-[1600px] flex-1 flex-col gap-6 p-6 md:p-8">
                {/* Header */}
                <div className="flex flex-col items-start justify-between gap-4 2xl:flex-row 2xl:items-center">
                    <div className="min-w-0 flex-1">
                        <Heading
                            title="Reward Claims & Approvals"
                            description="Reward eligible team members, track nomination claims, disburse incentives, and view complete audit history"
                        />
                    </div>
                    <div className="flex flex-wrap items-center gap-2.5 2xl:shrink-0 2xl:flex-nowrap">
                        {isHrOrFinance && (
                            <DropdownMenu>
                                <DropdownMenuTrigger asChild>
                                    <Button
                                        variant="outline"
                                        className="gap-2 shadow-2xs"
                                    >
                                        <FileSpreadsheet className="size-4 text-emerald-600" />
                                        <span>Import & Template</span>
                                        <ChevronDown className="size-3.5 text-muted-foreground" />
                                    </Button>
                                </DropdownMenuTrigger>
                                <DropdownMenuContent align="end" className="w-56">
                                    <DropdownMenuLabel className="text-xs text-muted-foreground font-normal">
                                        Bulk Operations
                                    </DropdownMenuLabel>
                                    <DropdownMenuItem
                                        onClick={() => setImportDialogOpen(true)}
                                        className="gap-2 cursor-pointer"
                                    >
                                        <UploadCloud className="size-4 text-primary" />
                                        <span>Bulk Import Rewards</span>
                                    </DropdownMenuItem>
                                    <DropdownMenuSeparator />
                                    <DropdownMenuLabel className="text-xs text-muted-foreground font-normal">
                                        Download Formats
                                    </DropdownMenuLabel>
                                    <DropdownMenuItem asChild>
                                        <a
                                            href="/rewards/template?format=excel"
                                            download="rewards_bulk_import_template.xlsx"
                                            className="gap-2 cursor-pointer flex items-center"
                                        >
                                            <FileSpreadsheet className="size-4 text-emerald-600" />
                                            <span>Sample Excel (.xlsx)</span>
                                        </a>
                                    </DropdownMenuItem>
                                </DropdownMenuContent>
                            </DropdownMenu>
                        )}
                        {isHrOrFinance && (
                            <Button variant="outline" asChild>
                                <a href={exportMethod.url({ query: filters })}>
                                    <FileSpreadsheet className="mr-2 size-4" />
                                    Export Excel
                                </a>
                            </Button>
                        )}
                        <div className="flex flex-wrap items-center gap-2.5 sm:flex-nowrap">
                            <Link href="/reward-categories">
                                <Button variant="outline" className="gap-2 shadow-2xs">
                                    <FolderTree className="size-4 text-muted-foreground" />
                                    <span>Reward Categories</span>
                                </Button>
                            </Link>
                            <Button
                                onClick={() => {
                                    resetClaimForm();
                                    setApplyDialogOpen(true);
                                }}
                                className="gap-2 font-medium shadow-sm"
                            >
                                <Plus className="size-4" />
                                <span>
                                    {isHrOrFinance
                                        ? 'Add / Record Reward'
                                        : 'Apply for Reward'}
                                </span>
                            </Button>
                        </div>
                    </div>
                </div>

                {importResult && (
                    <section role="status" className="space-y-2 rounded-md border border-amber-500/40 bg-amber-500/10 p-4 text-sm">
                        <p className="font-medium">
                            Rewards imported: {importResult.importedCount}. Rows skipped: {importResult.errors.length}.
                        </p>
                        <ul className="max-h-40 list-disc space-y-1 overflow-auto break-words pl-5">
                            {importResult.errors.map((error) => <li key={error}>{error}</li>)}
                        </ul>
                    </section>
                )}

                {/* Dashboard Summary Metric Cards */}
                <div className="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
                    <Card className="border-border/60 bg-gradient-to-br from-card to-muted/20 shadow-sm transition-all hover:shadow">
                        <CardHeader className="flex flex-row items-center justify-between pb-2">
                            <CardTitle className="text-sm font-medium text-muted-foreground">
                                Total Claims
                            </CardTitle>
                            <div className="rounded-xl bg-primary/10 p-2.5 text-primary">
                                <Award className="size-5" />
                            </div>
                        </CardHeader>
                        <CardContent>
                            <div className="text-2xl font-bold tracking-tight">
                                {summary.total_claims}
                            </div>
                            <p className="mt-1 text-xs text-muted-foreground">
                                Total reward claims on record
                            </p>
                        </CardContent>
                    </Card>

                    <Card className="border-emerald-200/50 bg-gradient-to-br from-emerald-500/5 to-emerald-500/10 shadow-sm transition-all hover:shadow dark:border-emerald-900/40">
                        <CardHeader className="flex flex-row items-center justify-between pb-2">
                            <CardTitle className="text-sm font-medium text-emerald-800 dark:text-emerald-400">
                                Paid This Month
                            </CardTitle>
                            <div className="rounded-xl bg-emerald-500/10 p-2.5 text-emerald-600 dark:text-emerald-400">
                                <Banknote className="size-5" />
                            </div>
                        </CardHeader>
                        <CardContent>
                            <div className="text-2xl font-bold text-emerald-700 dark:text-emerald-300">
                                {formatCurrency(summary.paid_this_month)}
                            </div>
                            <p className="mt-1 text-xs text-muted-foreground">
                                Disbursed in {new Date().toLocaleString('default', { month: 'long', year: 'numeric' })}
                            </p>
                        </CardContent>
                    </Card>

                    <Card className="border-amber-200/50 bg-gradient-to-br from-amber-500/5 to-amber-500/10 shadow-sm transition-all hover:shadow dark:border-amber-900/40">
                        <CardHeader className="flex flex-row items-center justify-between pb-2">
                            <CardTitle className="text-sm font-medium text-amber-800 dark:text-amber-400">
                                Pending Approvals
                            </CardTitle>
                            <div className="rounded-xl bg-amber-500/10 p-2.5 text-amber-600 dark:text-amber-400">
                                <Clock className="size-5" />
                            </div>
                        </CardHeader>
                        <CardContent>
                            <div className="flex items-baseline gap-2">
                                <span className="text-2xl font-bold text-amber-700 dark:text-amber-300">
                                    {summary.pending_count}
                                </span>
                                <span className="text-xs font-semibold text-muted-foreground">
                                    ({formatCurrency(summary.pending_amount)})
                                </span>
                            </div>
                            <p className="mt-1 text-xs text-muted-foreground">
                                Claims awaiting manager review
                            </p>
                        </CardContent>
                    </Card>

                    <Card className="border-blue-200/50 bg-gradient-to-br from-blue-500/5 to-blue-500/10 shadow-sm transition-all hover:shadow dark:border-blue-900/40">
                        <CardHeader className="flex flex-row items-center justify-between pb-2">
                            <CardTitle className="text-sm font-medium text-blue-800 dark:text-blue-400">
                                Approved Claims
                            </CardTitle>
                            <div className="rounded-xl bg-blue-500/10 p-2.5 text-blue-600 dark:text-blue-400">
                                <CheckCircle2 className="size-5" />
                            </div>
                        </CardHeader>
                        <CardContent>
                            <div className="flex items-baseline gap-2">
                                <span className="text-2xl font-bold text-blue-700 dark:text-blue-300">
                                    {summary.approved_count}
                                </span>
                                <span className="text-xs font-semibold text-muted-foreground">
                                    ({formatCurrency(summary.approved_amount)})
                                </span>
                            </div>
                            <p className="mt-1 text-xs text-muted-foreground">
                                Approved & ready for payment
                            </p>
                        </CardContent>
                    </Card>
                </div>

                {/* Filter and Search Toolbar */}
                <div className="flex flex-col gap-4 rounded-xl border border-border/60 bg-card p-4 shadow-sm">
                    {/* Status Tabs */}
                    <div className="flex flex-wrap items-center justify-between gap-3 border-b border-border/40 pb-3">
                        <div className="flex flex-wrap items-center gap-1.5">
                            {[
                                { key: 'all', label: 'All Claims' },
                                { key: 'pending', label: 'Pending Approval', count: summary.pending_count },
                                { key: 'approved', label: 'Approved', count: summary.approved_count },
                                { key: 'paid', label: 'Paid History' },
                                { key: 'rejected', label: 'Rejected' },
                            ].map((tab) => {
                                const active = statusFilter === tab.key;

                                return (
                                    <button
                                        key={tab.key}
                                        type="button"
                                        onClick={() => {
                                            setStatusFilter(tab.key);
                                            applyFilters({ status: tab.key });
                                        }}
                                        className={`inline-flex items-center gap-1.5 rounded-lg px-3 py-1.5 text-xs font-medium transition-all ${
                                            active
                                                ? 'bg-primary text-primary-foreground shadow-sm'
                                                : 'text-muted-foreground hover:bg-muted hover:text-foreground'
                                        }`}
                                    >
                                        <span>{tab.label}</span>
                                        {tab.count !== undefined && tab.count > 0 && (
                                            <span
                                                className={`rounded-full px-1.5 py-0.2 text-[10px] font-bold ${
                                                    active
                                                        ? 'bg-primary-foreground/20 text-primary-foreground'
                                                        : 'bg-muted-foreground/15 text-muted-foreground'
                                                }`}
                                            >
                                                {tab.count}
                                            </span>
                                        )}
                                    </button>
                                );
                            })}
                        </div>

                        {/* Date Filter Tabs */}
                        <div className="flex flex-wrap items-center gap-1.5 text-xs">
                            <Calendar className="size-3.5 text-muted-foreground" />
                            {[
                                { key: 'all', label: 'All Time' },
                                { key: 'today', label: 'Today' },
                                { key: 'this_month', label: 'This Month' },
                                { key: 'last_month', label: 'Last Month' },
                            ].map((dTab) => (
                                <button
                                    key={dTab.key}
                                    type="button"
                                    onClick={() => {
                                        setDateFilter(dTab.key);
                                        setDateRange({});
                                        applyFilters({ date_filter: dTab.key, date_from: '', date_to: '' });
                                    }}
                                    className={`rounded-md px-2.5 py-1 text-xs transition-colors ${
                                        dateFilter === dTab.key &&
                                        (dTab.key !== 'all' || !(filters.date_from || filters.date_to))
                                            ? 'bg-muted font-semibold text-foreground'
                                            : 'text-muted-foreground hover:text-foreground'
                                    }`}
                                >
                                    {dTab.label}
                                </button>
                            ))}
                        </div>
                    </div>

                    {/* Secondary Filters: Search & Category */}
                    <div className="grid items-center gap-3 sm:grid-cols-2 xl:grid-cols-[minmax(0,2fr)_minmax(0,1fr)_minmax(0,1fr)]">
                        <SearchInput
                            value={searchTerm}
                            onChange={setSearchTerm}
                            onSearch={(value) => applyFilters({ search: value })}
                            placeholder="Search by claim #, employee name, or description..."
                            className="relative min-w-0 sm:col-span-full xl:col-span-1"
                        />

                        <div className="min-w-0">
                            <Select
                                value={categoryFilter}
                                onValueChange={(val) => {
                                    setCategoryFilter(val);
                                    applyFilters({ category_id: val });
                                }}
                            >
                                <SelectTrigger className="w-full">
                                    <SelectValue placeholder="All Categories" />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="all">All Reward Categories</SelectItem>
                                    {categories.map((cat) => (
                                        <SelectItem key={cat.id} value={String(cat.id)}>
                                            {cat.reward_name} ({cat.short_code})
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                        </div>

                        <EmployeeCombobox
                            options={employeeOptions}
                            value={filters.employee_id ?? ''}
                            onChange={(employee_id) => applyFilters({ employee_id })}
                            placeholder="All employees"
                            className="w-full"
                        />
                    </div>

                    <div className="flex flex-wrap items-center justify-between gap-3 border-t border-border/60 pt-3">
                        <DateRangeFilters
                            value={dateRange}
                            onChange={(next) => {
                                setDateRange(next);
                                setDateFilter('all');
                                applyFilters({
                                    date_filter: 'all',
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
                                    setStatusFilter('all');
                                    setCategoryFilter('all');
                                    setDateFilter('all');
                                    setDateRange({});
                                    setSearchTerm('');
                                    router.get(index.url(), { per_page: rewards.per_page }, { preserveScroll: true });
                                }}
                            >
                                Reset Filters
                            </Button>
                        )}
                    </div>
                </div>

                {/* Claims Data Table */}
                <ClaimStatusTotals totals={listingTotals ?? statusTotals} />
                <div className="rounded-xl border border-border/60 bg-card shadow-sm overflow-hidden">
                    <div className="overflow-x-auto">
                        <table className="w-full text-left text-sm">
                            <thead className="border-b border-border/60 bg-muted/40 text-xs tracking-wider text-muted-foreground">
                                <tr>
                                    <th className="px-5 py-3.5 font-semibold">Claim No</th>
                                    <th className="px-5 py-3.5 font-semibold">Employee</th>
                                    <th className="px-5 py-3.5 font-semibold">Category</th>
                                    <th className="px-5 py-3.5 font-semibold text-right">Claim Amount</th>
                                    <th className="px-5 py-3.5 font-semibold text-right">Approved</th>
                                    <th className="px-5 py-3.5 font-semibold text-right">Total Paid</th>
                                    <th className="px-5 py-3.5 font-semibold text-right">Remaining</th>
                                    <th className="px-5 py-3.5 font-semibold">Submitted Date</th>
                                    <th className="px-5 py-3.5 font-semibold">Status</th>
                                    <th className="px-5 py-3.5 font-semibold">Payment Status</th>
                                    <th className="px-5 py-3.5 font-semibold text-center">Attachment</th>
                                    <th className="px-5 py-3.5 font-semibold text-right">Actions</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-border/40">
                                {rewards.data.length === 0 ? (
                                    <tr>
                                        <td colSpan={12} className="py-12 text-center">
                                            <div className="mx-auto flex flex-col items-center justify-center text-muted-foreground">
                                                <Award className="size-10 stroke-[1.5] text-muted-foreground/50 mb-2" />
                                                <p className="text-base font-medium text-foreground">No reward claims found</p>
                                                <p className="text-xs text-muted-foreground max-w-sm mt-1">
                                                    There are no reward claims matching your current filter criteria.
                                                </p>
                                                <Button
                                                    variant="outline"
                                                    size="sm"
                                                    onClick={() => setApplyDialogOpen(true)}
                                                    className="mt-4 gap-1.5"
                                                >
                                                    <Plus className="size-3.5" />
                                                    Submit First Claim
                                                </Button>
                                            </div>
                                        </td>
                                    </tr>
                                ) : (
                                    rewards.data.map((reward) => (
                                        <tr
                                            key={reward.id}
                                            className="transition-colors hover:bg-muted/30"
                                        >
                                            <td className="px-5 py-3.5 font-mono text-xs font-semibold text-primary">
                                                {reward.claim_no}
                                            </td>
                                            <td className="px-5 py-3.5">
                                                <div className="flex flex-col">
                                                    <span className="font-medium text-foreground">
                                                        {reward.employee?.user?.name || 'Self / Current User'}
                                                    </span>
                                                    <span className="text-xs text-muted-foreground">
                                                        {reward.employee?.emp_num ? `Emp ID: ${reward.employee.emp_num}` : ''}
                                                        {reward.employee?.designation ? ` • ${reward.employee.designation}` : ''}
                                                    </span>
                                                </div>
                                            </td>
                                            <td className="px-5 py-3.5">
                                                <div className="flex items-center gap-1.5">
                                                    <span className="font-medium">
                                                        {reward.category?.reward_name || 'N/A'}
                                                    </span>
                                                    {reward.category?.short_code && (
                                                        <Badge variant="secondary" className="text-[10px] uppercase font-mono px-1.5 py-0">
                                                            {reward.category.short_code}
                                                        </Badge>
                                                    )}
                                                </div>
                                            </td>
                                            <td className="px-5 py-3.5 text-right font-semibold text-foreground whitespace-nowrap">
                                                {formatCurrency(reward.amount, reward.currency)}
                                            </td>
                                            <td className="px-5 py-3.5 text-right font-medium text-foreground whitespace-nowrap">
                                                {Number(reward.approval_amount) > 0
                                                    ? formatCurrency(reward.approval_amount ?? 0, reward.currency)
                                                    : <span className="text-xs text-muted-foreground/60">—</span>}
                                            </td>
                                            <td className="px-5 py-3.5 text-right font-medium text-emerald-600 dark:text-emerald-400 whitespace-nowrap">
                                                {Number(reward.total_paid) > 0
                                                    ? formatCurrency(reward.total_paid ?? 0, reward.currency)
                                                    : <span className="text-xs text-muted-foreground/60">—</span>}
                                            </td>
                                            <td className="px-5 py-3.5 text-right font-medium text-blue-600 dark:text-blue-400 whitespace-nowrap">
                                                {Number(reward.remaining_payable) > 0
                                                    ? formatCurrency(reward.remaining_payable ?? 0, reward.currency)
                                                    : <span className="text-xs text-muted-foreground/60">—</span>}
                                            </td>
                                            <td className="px-5 py-3.5 text-xs text-muted-foreground whitespace-nowrap">
                                                {formatDate(reward.submitted_date)}
                                            </td>
                                            <td className="px-5 py-3.5">
                                                {getStatusBadge(reward.status)}
                                            </td>
                                            <td className="px-5 py-3.5">
                                                {getPaymentStatusBadge(reward.payment_status) ?? (
                                                    <span className="text-xs text-muted-foreground/70">N/A</span>
                                                )}
                                            </td>
                                            <td className="px-5 py-3.5 text-center">
                                                {reward.document_path ? (
                                                    <a
                                                        href={`/rewards/${reward.id}/download-attachment`}
                                                        target="_blank"
                                                        rel="noreferrer"
                                                        className="inline-flex items-center gap-1 text-xs text-primary hover:underline font-medium"
                                                        title="Download supporting proof document"
                                                    >
                                                        <FileText className="size-3.5" />
                                                        Attachment
                                                    </a>
                                                ) : (
                                                    <span className="text-xs text-muted-foreground/60">—</span>
                                                )}
                                            </td>
                                            <td className="px-5 py-3.5 text-right">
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
                                                    <DropdownMenuContent align="end" className="w-44">
                                                        <DropdownMenuItem onClick={() => openDetailDialog(reward)}>
                                                            <Eye className="size-3.5" />
                                                            View Details
                                                        </DropdownMenuItem>
                                                        {isHrOrFinance && (
                                                            <DropdownMenuItem onClick={() => openEditDialog(reward)}>
                                                                <Pencil className="size-3.5" />
                                                                Edit Claim
                                                            </DropdownMenuItem>
                                                        )}
                                                        <DropdownMenuItem asChild>
                                                            <a
                                                                href={`/rewards/${reward.id}/download-form`}
                                                                target="_blank"
                                                                rel="noreferrer"
                                                            >
                                                                <Printer className="size-3.5" />
                                                                Print Voucher
                                                            </a>
                                                        </DropdownMenuItem>
                                                        {reward.status === 'pending' && (
                                                            <>
                                                                <DropdownMenuSeparator />
                                                                <DropdownMenuItem
                                                                    variant="destructive"
                                                                    onClick={() => handleDeleteReward(reward)}
                                                                >
                                                                    <Trash2 className="size-3.5" />
                                                                    Delete Claim
                                                                </DropdownMenuItem>
                                                            </>
                                                        )}
                                                    </DropdownMenuContent>
                                                </DropdownMenu>
                                            </td>
                                        </tr>
                                    ))
                                )}
                            </tbody>
                        </table>
                    </div>

                    {/* Pagination */}
                    <div className="flex flex-wrap items-center justify-between gap-3 border-t border-border/60 px-5 py-3 bg-muted/20">
                        <span className="text-xs text-muted-foreground">
                            Showing page {rewards.current_page} of {rewards.last_page} ({rewards.total} total claims)
                        </span>
                        <Pagination
                            links={rewards.links}
                            perPage={rewards.per_page}
                            onPerPageChange={(per_page) =>
                                router.get(index.url(), { ...filters, per_page }, { preserveScroll: true })
                            }
                        />
                    </div>
                </div>
            </div>

            {/* Modal: Add / Record Reward */}
            <Dialog open={applyDialogOpen} onOpenChange={setApplyDialogOpen}>
                <DialogContent className="max-w-2xl sm:max-w-2xl">
                    <DialogHeader>
                        <DialogTitle className="flex items-center gap-2">
                            <Award className="size-5 text-primary" />
                            Add / Record Reward
                        </DialogTitle>
                        <DialogDescription>
                            Record an existing reward for an employee or submit a new reward claim.
                        </DialogDescription>
                    </DialogHeader>

                    <form onSubmit={handleApplyClaim} className="space-y-4 pt-2">
                        {/* Row 1: Category & Employee */}
                        <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                            <div className="min-w-0 space-y-1.5">
                                <Label htmlFor="category_id">
                                    Reward Category <span className="text-destructive">*</span>
                                </Label>
                                <Select
                                    value={formCategoryId}
                                    onValueChange={setFormCategoryId}
                                    required
                                >
                                    <SelectTrigger
                                        className="w-full min-w-0"
                                        id="category_id"
                                    >
                                        <SelectValue
                                            className="min-w-0 truncate"
                                            placeholder="Select reward category"
                                        />
                                    </SelectTrigger>
                                    <SelectContent>
                                        {categories.map((cat) => (
                                            <SelectItem key={cat.id} value={String(cat.id)}>
                                                {cat.reward_name} ({cat.short_code})
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                            </div>

                            <div className="min-w-0 space-y-1.5">
                                <Label htmlFor="submitted_by">Employee (Awarded To)</Label>
                                <EmployeeCombobox
                                    id="submitted_by"
                                    value={formSubmittedBy === 'none' ? '' : formSubmittedBy}
                                    onChange={(value) => setFormSubmittedBy(value || 'none')}
                                    options={employees.map((emp) => ({
                                        value: String(emp.id),
                                        label: `${emp.user?.name || 'Employee'}${emp.emp_num ? ` (${emp.emp_num})` : ''}${emp.designation ? ` - ${emp.designation}` : ''}`,
                                    }))}
                                    placeholder="Current user (default)"
                                />
                            </div>
                        </div>

                        {/* Row 2: Status, Payment Status & Award Date */}
                        <div className="grid grid-cols-1 sm:grid-cols-3 gap-4">
                            <div className="space-y-1.5">
                                <Label htmlFor="reward_status">
                                    Reward Status <span className="text-destructive">*</span>
                                </Label>
                                <Select
                                    value={formStatus}
                                    onValueChange={(val: 'pending' | 'approved') => {
                                        setFormStatus(val);
                                        if (val === 'pending') {
                                            setFormPaymentStatus('not_applicable');
                                            setFormApprovalAmount('');
                                        } else {
                                            if (formPaymentStatus === 'not_applicable') {
                                                setFormPaymentStatus('OTP');
                                            }
                                            if (!formApprovalAmount && formAmount) {
                                                setFormApprovalAmount(formAmount);
                                            }
                                        }
                                    }}
                                    required
                                >
                                    <SelectTrigger id="reward_status">
                                        <SelectValue placeholder="Select status" />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="pending">Pending Approval</SelectItem>
                                        <SelectItem value="approved">Approved</SelectItem>
                                    </SelectContent>
                                </Select>
                            </div>

                            <div className="space-y-1.5">
                                <Label htmlFor="reward_payment_status">
                                    Payment Status <span className="text-destructive">*</span>
                                </Label>
                                <Select
                                    value={formStatus === 'pending' ? 'not_applicable' : formPaymentStatus}
                                    onValueChange={(val: 'not_applicable' | 'OTP' | 'OTPAD' | 'paid') => setFormPaymentStatus(val)}
                                    disabled={formStatus === 'pending'}
                                    required
                                >
                                    <SelectTrigger id="reward_payment_status">
                                        <SelectValue placeholder="Select payment status" />
                                    </SelectTrigger>
                                    <SelectContent>
                                        {formStatus === 'pending' ? (
                                            <SelectItem value="not_applicable">Not Applicable</SelectItem>
                                        ) : (
                                            <>
                                                <SelectItem value="OTP">OTP (Open To Pay)</SelectItem>
                                                <SelectItem value="OTPAD">OTPAD (After Deduction)</SelectItem>
                                                <SelectItem value="paid">Paid</SelectItem>
                                            </>
                                        )}
                                    </SelectContent>
                                </Select>
                            </div>

                            <div className="space-y-1.5">
                                <Label htmlFor="submitted_date">
                                    Award / Granted Date <span className="text-destructive">*</span>
                                </Label>
                                <Input
                                    id="submitted_date"
                                    type="date"
                                    value={formSubmittedDate}
                                    onChange={(e) => setFormSubmittedDate(e.target.value)}
                                    required
                                />
                            </div>
                        </div>

                        {/* Row 3: Claim Amount, Approval Amount (when approved) & Attachment */}
                        <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
                            <div className="space-y-1.5">
                                <Label htmlFor="amount">
                                    Claim Amount <span className="text-destructive">*</span>
                                </Label>
                                <div className="flex">
                                    <Select
                                        value={formCurrency}
                                        onValueChange={setFormCurrency}
                                    >
                                        <SelectTrigger id="currency" className="w-[95px] rounded-r-none border-r-0 focus:z-10 shrink-0">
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
                                        id="amount"
                                        type="number"
                                        step="0.01"
                                        min="0.01"
                                        placeholder="5,000"
                                        value={formAmount}
                                        onChange={(e) => setFormAmount(e.target.value)}
                                        className="rounded-l-none focus:z-10 flex-1"
                                        required
                                    />
                                </div>
                            </div>

                            {formStatus === 'approved' ? (
                                <div className="space-y-1.5">
                                    <Label htmlFor="approval_amount">
                                        Approval Amount ({formCurrency})
                                    </Label>
                                    <Input
                                        id="approval_amount"
                                        type="number"
                                        step="0.01"
                                        min="0.01"
                                        placeholder={formAmount || 'Defaults to Claim Amount'}
                                        value={formApprovalAmount}
                                        onChange={(e) => setFormApprovalAmount(e.target.value)}
                                    />
                                </div>
                            ) : (
                                <div className="space-y-1.5">
                                    <Label htmlFor="document">Supporting Document / Proof</Label>
                                    <Input
                                        id="document"
                                        type="file"
                                        accept=".pdf,.png,.jpg,.jpeg,.webp"
                                        className="cursor-pointer file:cursor-pointer text-xs"
                                        onChange={(e) => {
                                            if (e.target.files && e.target.files[0]) {
                                                setFormDocument(e.target.files[0]);
                                            }
                                        }}
                                    />
                                </div>
                            )}
                        </div>

                        {formStatus === 'approved' && (
                            <div className="space-y-1.5">
                                <Label htmlFor="document">Supporting Document / Proof</Label>
                                <Input
                                    id="document"
                                    type="file"
                                    accept=".pdf,.png,.jpg,.jpeg,.webp"
                                    className="cursor-pointer file:cursor-pointer text-xs"
                                    onChange={(e) => {
                                        if (e.target.files && e.target.files[0]) {
                                            setFormDocument(e.target.files[0]);
                                        }
                                    }}
                                />
                            </div>
                        )}

                        {/* Row 4: Justification / Nomination Details */}
                        <div className="space-y-1.5">
                            <Label htmlFor="description">
                                Justification / Nomination Details <span className="text-destructive">*</span>
                            </Label>
                            <Textarea
                                id="description"
                                rows={2}
                                placeholder="Describe the achievement, project impact, milestone, or reason for this reward..."
                                value={formDescription}
                                onChange={(e) => setFormDescription(e.target.value)}
                                className="resize-none"
                                required
                            />
                        </div>

                        {/* Row 5: Audit Notes / Remarks */}
                        <div className="space-y-1.5">
                            <Label htmlFor="comments">Audit Notes / Remarks (Optional)</Label>
                            <Input
                                id="comments"
                                placeholder="e.g. Recorded as existing company annual award."
                                value={formComments}
                                onChange={(e) => setFormComments(e.target.value)}
                            />
                        </div>

                        <DialogFooter className="pt-2">
                            <Button
                                type="button"
                                variant="outline"
                                onClick={() => setApplyDialogOpen(false)}
                                disabled={isSubmitting}
                            >
                                Cancel
                            </Button>
                            <Button type="submit" disabled={isSubmitting || !formCategoryId || !formAmount || !formDescription}>
                                {isSubmitting ? (
                                    <>
                                        <RefreshCw className="size-4 animate-spin mr-1.5" />
                                        Submitting...
                                    </>
                                ) : (
                                    <>
                                        <Plus className="size-4 mr-1.5" />
                                        Save Reward
                                    </>
                                )}
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>

            {/* Modal: Claim Details & Approval Audit Trail */}
            <Dialog open={detailDialogOpen} onOpenChange={setDetailDialogOpen}>
                <DialogContent className="max-w-2xl max-h-[90vh] overflow-y-auto">
                    {selectedReward && (
                        <>
                            <DialogHeader>
                                <div className="flex items-center justify-between gap-4">
                                    <div className="flex items-center gap-2">
                                        <Award className="size-5 text-primary" />
                                        <DialogTitle className="font-mono text-lg">
                                            {selectedReward.claim_no}
                                        </DialogTitle>
                                    </div>
                                    <div className="flex items-center gap-1.5">
                                        {getStatusBadge(selectedReward.status)}
                                        {getPaymentStatusBadge(selectedReward.payment_status)}
                                    </div>
                                </div>
                                <DialogDescription>
                                    Reward claim details, proof attachments, and complete approval status audit trail.
                                </DialogDescription>
                            </DialogHeader>

                            <div className="space-y-5 pt-3">
                                {/* Claim Details Grid */}
                                <div className="grid grid-cols-1 sm:grid-cols-2 gap-4 rounded-lg bg-muted/30 p-4 border border-border/50">
                                    <div>
                                        <span className="text-xs text-muted-foreground uppercase font-semibold">Employee</span>
                                        <p className="text-sm font-medium mt-0.5">
                                            {selectedReward.employee?.user?.name || 'Self / Current User'}
                                        </p>
                                        <p className="text-xs text-muted-foreground">
                                            {selectedReward.employee?.emp_num ? `Emp ID: ${selectedReward.employee.emp_num}` : ''}
                                            {selectedReward.employee?.designation ? ` • ${selectedReward.employee.designation}` : ''}
                                        </p>
                                    </div>
                                    <div>
                                        <span className="text-xs text-muted-foreground uppercase font-semibold">Category</span>
                                        <p className="text-sm font-medium mt-0.5">
                                            {selectedReward.category?.reward_name} ({selectedReward.category?.short_code})
                                        </p>
                                    </div>
                                    <div>
                                        <span className="text-xs text-muted-foreground uppercase font-semibold">Claim Amount</span>
                                        <p className="text-base font-bold text-primary mt-0.5">
                                            {formatCurrency(selectedReward.amount, selectedReward.currency)}
                                        </p>
                                    </div>
                                    <div>
                                        <span className="text-xs text-muted-foreground uppercase font-semibold">Submitted Date</span>
                                        <p className="text-sm mt-0.5">{formatDate(selectedReward.submitted_date)}</p>
                                    </div>
                                    {selectedReward.status !== 'pending' && (
                                        <div className="sm:col-span-2 grid grid-cols-2 sm:grid-cols-4 gap-3 pt-2 border-t border-border/40">
                                            <div>
                                                <span className="text-[11px] text-muted-foreground uppercase font-semibold">Approved</span>
                                                <p className="text-sm font-semibold mt-0.5">
                                                    {formatCurrency(selectedReward.approval_amount ?? 0, selectedReward.currency)}
                                                </p>
                                            </div>
                                            <div>
                                                <span className="text-[11px] text-muted-foreground uppercase font-semibold">Deductions</span>
                                                <p className="text-sm font-semibold mt-0.5 text-amber-600">
                                                    {formatCurrency(selectedReward.total_deduction ?? 0, selectedReward.currency)}
                                                </p>
                                            </div>
                                            <div>
                                                <span className="text-[11px] text-muted-foreground uppercase font-semibold">Total Paid</span>
                                                <p className="text-sm font-semibold mt-0.5 text-emerald-600">
                                                    {formatCurrency(selectedReward.total_paid ?? 0, selectedReward.currency)}
                                                </p>
                                            </div>
                                            <div>
                                                <span className="text-[11px] text-muted-foreground uppercase font-semibold">Remaining Payable</span>
                                                <p className="text-sm font-semibold mt-0.5 text-blue-600">
                                                    {formatCurrency(selectedReward.remaining_payable ?? 0, selectedReward.currency)}
                                                </p>
                                            </div>
                                            {Number(selectedReward.rejected_amount) > 0 && (
                                                <div className="col-span-2 sm:col-span-4">
                                                    <span className="text-[11px] text-muted-foreground uppercase font-semibold">Rejected Amount: </span>
                                                    <span className="text-xs font-semibold text-rose-600">
                                                        {formatCurrency(selectedReward.rejected_amount ?? 0, selectedReward.currency)}
                                                    </span>
                                                </div>
                                            )}
                                        </div>
                                    )}
                                    <div className="sm:col-span-2">
                                        <span className="text-xs text-muted-foreground uppercase font-semibold">Description / Justification</span>
                                        <p className="text-sm text-foreground mt-0.5 whitespace-pre-line bg-card p-2.5 rounded border border-border/40">
                                            {selectedReward.description}
                                        </p>
                                    </div>
                                    {selectedReward.document_path && (
                                        <div className="sm:col-span-2 flex items-center justify-between bg-card p-3 rounded border border-border/40">
                                            <div className="flex items-center gap-2">
                                                <FileText className="size-4 text-primary" />
                                                <span className="text-xs font-medium">Supporting Proof Attached</span>
                                            </div>
                                            <a
                                                href={`/rewards/${selectedReward.id}/download-attachment`}
                                                target="_blank"
                                                rel="noreferrer"
                                                className="inline-flex items-center gap-1.5 text-xs font-semibold text-primary hover:underline"
                                            >
                                                <Download className="size-3.5" />
                                                Download Document
                                            </a>
                                        </div>
                                    )}
                                </div>

                                {/* Printable Claim Form Link */}
                                <div className="flex items-center justify-between rounded-lg border border-primary/20 bg-primary/5 p-3">
                                    <div className="flex items-center gap-2">
                                        <Printer className="size-4 text-primary" />
                                        <div>
                                            <p className="text-xs font-semibold text-foreground">Official Claim Form Voucher</p>
                                            <p className="text-[11px] text-muted-foreground">Download or print the formatted claim document with signature blocks</p>
                                        </div>
                                    </div>
                                    <a
                                        href={`/rewards/${selectedReward.id}/download-form`}
                                        target="_blank"
                                        rel="noreferrer"
                                    >
                                        <Button size="sm" variant="outline" className="gap-1.5 text-xs">
                                            <Printer className="size-3.5" />
                                            Print / Save Form
                                        </Button>
                                    </a>
                                </div>

                                {/* Approval Workflow Actions */}
                                {(selectedReward.status === 'pending' || (selectedReward.status === 'approved' && selectedReward.payment_status !== 'paid')) && (
                                    <div className="space-y-3 rounded-lg border border-border/60 bg-muted/20 p-4">
                                        <h4 className="text-xs font-semibold uppercase tracking-wider text-muted-foreground">
                                            Workflow Actions
                                        </h4>

                                        {selectedReward.status === 'pending' && (
                                            <div className="space-y-1.5">
                                                <Label htmlFor="action_approval_amount" className="text-xs">
                                                    Approval Amount ({selectedReward.currency || 'AED'})
                                                </Label>
                                                <Input
                                                    id="action_approval_amount"
                                                    type="number"
                                                    step="0.01"
                                                    min="0.01"
                                                    max={Number(selectedReward.amount)}
                                                    value={actionApprovalAmount}
                                                    onChange={(e) => setActionApprovalAmount(e.target.value)}
                                                />
                                                <p className="text-[11px] text-muted-foreground">
                                                    Defaults to Claim Amount ({formatCurrency(selectedReward.amount, selectedReward.currency)}). Claim amount remains unchanged.
                                                </p>
                                            </div>
                                        )}

                                        {selectedReward.status === 'approved' && selectedReward.payment_status !== 'paid' && (
                                            <div className="space-y-1.5">
                                                <Label htmlFor="action_paid_amount" className="text-xs">
                                                    Payment Amount ({selectedReward.currency || 'AED'})
                                                </Label>
                                                <Input
                                                    id="action_paid_amount"
                                                    type="number"
                                                    step="0.01"
                                                    min="0.01"
                                                    max={Number(selectedReward.remaining_payable) > 0 ? Number(selectedReward.remaining_payable) : Number(selectedReward.approval_amount || selectedReward.amount)}
                                                    value={actionPaidAmount}
                                                    onChange={(e) => setActionPaidAmount(e.target.value)}
                                                />
                                                <p className="text-[11px] text-muted-foreground">
                                                    Paying less than {formatCurrency(Number(selectedReward.remaining_payable) > 0 ? Number(selectedReward.remaining_payable) : Number(selectedReward.approval_amount || selectedReward.amount), selectedReward.currency)} saves the balance to Remaining Payable and sets payment status to {Number(selectedReward.total_deduction) > 0 ? 'OTPAD' : 'OTP'}.
                                                </p>
                                            </div>
                                        )}

                                        <div className="space-y-1.5">
                                            <Label htmlFor="action_comments" className="text-xs">
                                                Approval / Rejection Comments {selectedReward.status === 'pending' && <span className="text-muted-foreground">(<span className="text-destructive" aria-hidden="true">*</span> Required if rejecting)</span>}
                                            </Label>
                                            <Input
                                                id="action_comments"
                                                placeholder="Enter review notes or disbursement comments..."
                                                value={actionComment}
                                                onChange={(e) => setActionComment(e.target.value)}
                                            />
                                        </div>

                                        <div className="flex flex-wrap items-center justify-end gap-2 pt-2">
                                            {selectedReward.status === 'pending' && (
                                                <>
                                                    <Button
                                                        type="button"
                                                        variant="destructive"
                                                        size="sm"
                                                        disabled={isUpdatingStatus}
                                                        onClick={() => handleUpdateStatus('rejected')}
                                                        className="gap-1 text-xs"
                                                    >
                                                        <XCircle className="size-3.5" />
                                                        Reject Claim
                                                    </Button>
                                                    <Button
                                                        type="button"
                                                        size="sm"
                                                        disabled={isUpdatingStatus}
                                                        onClick={() => handleUpdateStatus('approved')}
                                                        className="gap-1 text-xs bg-blue-600 hover:bg-blue-700 text-white"
                                                    >
                                                        <CheckCircle2 className="size-3.5" />
                                                        Approve Claim
                                                    </Button>
                                                </>
                                            )}

                                            {selectedReward.status === 'approved' && selectedReward.payment_status !== 'paid' && (
                                                <>
                                                    <Button
                                                        type="button"
                                                        variant="outline"
                                                        size="sm"
                                                        disabled={isUpdatingStatus}
                                                        onClick={() => handleUpdateStatus('rejected')}
                                                        className="gap-1 text-xs text-destructive hover:bg-destructive/10"
                                                    >
                                                        <XCircle className="size-3.5" />
                                                        Revoke / Reject
                                                    </Button>
                                                    <Button
                                                        type="button"
                                                        size="sm"
                                                        disabled={isUpdatingStatus}
                                                        onClick={() => handleUpdateStatus('paid')}
                                                        className="gap-1 text-xs bg-emerald-600 hover:bg-emerald-700 text-white"
                                                    >
                                                        <DollarSign className="size-3.5" />
                                                        Mark as Paid
                                                    </Button>
                                                </>
                                            )}
                                        </div>
                                    </div>
                                )}

                                {/* Approval Status Audit History */}
                                <div className="space-y-3 pt-2">
                                    <div className="flex items-center gap-2">
                                        <History className="size-4 text-muted-foreground" />
                                        <h4 className="text-xs font-semibold uppercase tracking-wider text-muted-foreground">
                                            Reward Approval Status History
                                        </h4>
                                    </div>

                                    {selectedReward.approval_statuses && selectedReward.approval_statuses.length > 0 ? (
                                        <div className="relative pl-6 space-y-4 before:absolute before:left-2 before:top-2 before:bottom-2 before:w-0.5 before:bg-border/60">
                                            {selectedReward.approval_statuses.map((historyItem) => (
                                                <div key={historyItem.id} className="relative">
                                                    <div className="absolute -left-[1.625rem] top-1 size-3 rounded-full border-2 border-background bg-primary" />
                                                    <div className="flex flex-col gap-1 rounded-lg border border-border/50 bg-card p-3 shadow-xs">
                                                        <div className="flex items-center justify-between gap-2">
                                                            <div className="flex flex-wrap items-center gap-2">
                                                                {getStatusBadge(historyItem.status)}
                                                                {getPaymentStatusBadge(historyItem.payment_status)}
                                                                {Number(historyItem.amount) > 0 && (
                                                                    <span className="text-xs font-semibold text-foreground">
                                                                        {formatCurrency(historyItem.amount ?? 0, historyItem.currency || selectedReward.currency)}
                                                                    </span>
                                                                )}
                                                                <span className="text-xs font-medium text-muted-foreground">
                                                                    by {historyItem.done_by_user?.name || 'System / Manager'}
                                                                </span>
                                                            </div>
                                                            <span className="text-[11px] text-muted-foreground">
                                                                {historyItem.done_on}
                                                            </span>
                                                        </div>
                                                        {historyItem.comments && (
                                                            <p className="text-xs text-foreground/80 mt-1 italic">
                                                                "{historyItem.comments}"
                                                            </p>
                                                        )}
                                                    </div>
                                                </div>
                                            ))}
                                        </div>
                                    ) : (
                                        <p className="text-xs text-muted-foreground italic">
                                            No approval status transitions logged yet.
                                        </p>
                                    )}
                                </div>
                            </div>

                            <DialogFooter className="pt-3">
                                <Button
                                    type="button"
                                    variant="outline"
                                    onClick={() => setDetailDialogOpen(false)}
                                >
                                    Close
                                </Button>
                            </DialogFooter>
                        </>
                    )}
                </DialogContent>
            </Dialog>

            {/* Bulk Import Dialog */}
            <Dialog
                open={importDialogOpen}
                onOpenChange={(open) => (open ? setImportDialogOpen(true) : closeImportDialog())}
            >
                <DialogContent className="max-w-lg">
                    <DialogHeader>
                        <DialogTitle className="flex items-center gap-2">
                            <FileSpreadsheet className="size-5 text-emerald-600" />
                            Bulk Import Employee Rewards
                        </DialogTitle>
                        <DialogDescription>
                            Upload a completed Excel spreadsheet or CSV file to import rewards.
                        </DialogDescription>
                    </DialogHeader>

                    <form onSubmit={handleBulkImport} className="space-y-4 pt-2">
                        <div className="space-y-2">
                            <Label htmlFor="rewards-import-award-year">Award year (for month-only dates)</Label>
                            <Input
                                id="rewards-import-award-year"
                                type="number"
                                min={1900}
                                max={new Date().getFullYear()}
                                value={importForm.data.award_year}
                                onChange={(event) => importForm.setData('award_year', event.target.value)}
                            />
                            <InputError message={importForm.errors.award_year} />
                        </div>
                        <div className="rounded-lg border border-dashed border-border p-4 bg-muted/20 text-center">
                            <UploadCloud className="mx-auto size-8 text-muted-foreground/70 mb-2" />
                            <p className="text-sm font-medium">
                                Select Import File <span className="text-destructive" aria-hidden="true">*</span>
                            </p>
                            <p className="text-xs text-muted-foreground mt-0.5 mb-3">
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

                        <div className="rounded-md border bg-muted/40 p-3 text-xs space-y-1.5 text-muted-foreground">
                            <p className="font-semibold text-foreground flex items-center gap-1.5">
                                <Download className="size-3.5 text-primary" />
                                Instructions & Columns:
                            </p>
                            <p>• <strong>EMP ID</strong>: Employee code (e.g. Y1214-01), email, or numeric ID. Monthly workbooks use <strong>employee_identifier</strong>.</p>
                            <p>• <strong>MONTH</strong>: Use YYYY-MM or month name (with Award Year).</p>
                            <p>• <strong>STATUS</strong>: pending, approved, or paid (defaults to pending).</p>
                            <p>• Leave pending dues and deduction columns empty; rewards do not support these fields.</p>
                            <p>• Save as an Excel Workbook (.xlsx). Older .xls files are not supported.</p>
                            <div className="pt-2 flex flex-wrap items-center gap-3">
                                <a
                                    href="/rewards/template?format=excel"
                                    download="rewards_bulk_import_template.xlsx"
                                    className="text-emerald-600 hover:text-emerald-700 hover:underline font-semibold inline-flex items-center gap-1.5"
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
                                className="gap-2 bg-emerald-600 hover:bg-emerald-700 text-white"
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

            {/* Modal: Edit Reward Claim */}
            <Dialog open={editDialogOpen} onOpenChange={setEditDialogOpen}>
                <DialogContent className="max-w-2xl sm:max-w-2xl">
                    <DialogHeader>
                        <DialogTitle className="flex items-center gap-2">
                            <Pencil className="size-5 text-primary" />
                            Edit Reward {editingReward?.claim_no}
                        </DialogTitle>
                        <DialogDescription>
                            Update reward details. Changes and comments are logged to the reward history.
                        </DialogDescription>
                    </DialogHeader>

                    <form onSubmit={handleUpdateReward} className="space-y-4 pt-2">
                        <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                            <div className="min-w-0 space-y-1.5">
                                <Label htmlFor="edit_category_id">
                                    Reward Category <span className="text-destructive">*</span>
                                </Label>
                                <Select
                                    value={editCategoryId}
                                    onValueChange={setEditCategoryId}
                                    required
                                >
                                    <SelectTrigger className="w-full min-w-0" id="edit_category_id">
                                        <SelectValue className="min-w-0 truncate" placeholder="Select reward category" />
                                    </SelectTrigger>
                                    <SelectContent>
                                        {categories.map((cat) => (
                                            <SelectItem key={cat.id} value={String(cat.id)}>
                                                {cat.reward_name} ({cat.short_code})
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                            </div>

                            <div className="min-w-0 space-y-1.5">
                                <Label htmlFor="edit_submitted_by">Employee (Awarded To)</Label>
                                <EmployeeCombobox
                                    id="edit_submitted_by"
                                    value={editSubmittedBy === 'none' ? '' : editSubmittedBy}
                                    onChange={(value) => setEditSubmittedBy(value || 'none')}
                                    options={employees.map((emp) => ({
                                        value: String(emp.id),
                                        label: `${emp.user?.name || 'Employee'}${emp.emp_num ? ` (${emp.emp_num})` : ''}${emp.designation ? ` - ${emp.designation}` : ''}`,
                                    }))}
                                    placeholder="Select employee"
                                />
                            </div>
                        </div>

                        <div className="grid grid-cols-1 sm:grid-cols-3 gap-4">
                            <div className="space-y-1.5">
                                <Label htmlFor="edit_amount">Reward Amount (Claim)</Label>
                                <Input
                                    id="edit_amount"
                                    type="text"
                                    value={editAmount ? `${editCurrency} ${editAmount}` : '—'}
                                    readOnly
                                    className="bg-muted text-muted-foreground cursor-not-allowed"
                                />
                            </div>

                            {editingReward?.status === 'approved' && (
                                <div className="space-y-1.5">
                                    <Label htmlFor="edit_approval_amount">
                                        Approved Amount <span className="text-destructive">*</span>
                                    </Label>
                                    <div className="flex">
                                        <Select
                                            value={editCurrency}
                                            onValueChange={(val) => {
                                                setEditCurrency(val);
                                                syncEditAmountComment(editApprovalAmount, val);
                                            }}
                                        >
                                            <SelectTrigger id="edit_currency" className="w-[95px] rounded-r-none border-r-0 focus:z-10 shrink-0">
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
                                            id="edit_approval_amount"
                                            type="number"
                                            step="0.01"
                                            min="0.01"
                                            value={editApprovalAmount}
                                            onChange={(e) => {
                                                const val = e.target.value;
                                                setEditApprovalAmount(val);
                                                syncEditAmountComment(val, editCurrency);
                                            }}
                                            className="rounded-l-none focus:z-10 flex-1"
                                            required
                                        />
                                    </div>
                                </div>
                            )}

                            <div className="space-y-1.5">
                                <Label htmlFor="edit_submitted_date">
                                    Award / Granted Date <span className="text-destructive">*</span>
                                </Label>
                                <Input
                                    id="edit_submitted_date"
                                    type="date"
                                    value={editSubmittedDate}
                                    onChange={(e) => setEditSubmittedDate(e.target.value)}
                                    required
                                />
                            </div>
                        </div>

                        <div className="space-y-1.5">
                            <Label htmlFor="edit_document">Replace Supporting Document (Optional)</Label>
                            <Input
                                id="edit_document"
                                type="file"
                                accept=".pdf,.png,.jpg,.jpeg,.webp"
                                className="cursor-pointer file:cursor-pointer text-xs"
                                onChange={(e) => {
                                    if (e.target.files && e.target.files[0]) {
                                        setEditDocument(e.target.files[0]);
                                    }
                                }}
                            />
                        </div>

                        <div className="space-y-1.5">
                            <Label htmlFor="edit_description">
                                Justification / Nomination Details <span className="text-destructive">*</span>
                            </Label>
                            <Textarea
                                id="edit_description"
                                rows={2}
                                value={editDescription}
                                onChange={(e) => setEditDescription(e.target.value)}
                                className="resize-none"
                                required
                            />
                        </div>

                        <div className="space-y-1.5">
                            <Label htmlFor="edit_comments">Edit History Comment</Label>
                            <Textarea
                                id="edit_comments"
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
        </>
    );
}

RewardsIndex.layout = {
    breadcrumbs: [
        {
            title: 'Dashboard',
            href: dashboard(),
        },
        {
            title: 'Rewards',
            href: '/rewards',
        },
    ],
};
