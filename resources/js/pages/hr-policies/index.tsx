import { Head, router, useForm } from '@inertiajs/react';
import { Eye, FileText, Plus, Shield, Trash2 } from 'lucide-react';
import { useState } from 'react';
import DeleteConfirmDialog from '@/components/delete-confirm-dialog';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { PaginationFooter } from '@/components/pagination';
import SearchInput from '@/components/search-input';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { formatDateTime } from '@/lib/date-format';
import { dashboard } from '@/routes';

type PolicyItem = {
    id: number;
    policy_name: string;
    document_code: string;
    version: string;
    remarks: string | null;
    updated_at: string | null;
    file_url: string | null;
    files: {
        id: number;
        version_no: string;
        file_url: string;
        uploaded_date: string;
        change_notes: string | null;
    }[];
};

type PolicyType = {
    id: number;
    document_name: string;
    document_code: string;
};

type PaginatedPolicies = {
    data: PolicyItem[];
    links: { url: string | null; label: string; active: boolean }[];
};

type Props = {
    policies: PaginatedPolicies;
    policyTypes: PolicyType[];
    filters?: { search?: string };
};

export default function HrPoliciesIndex({
    policies,
    policyTypes,
    filters = {},
}: Props) {
    const [uploadOpen, setUploadOpen] = useState(false);
    const [search, setSearch] = useState(filters.search ?? '');

    const { data, setData, post, processing, errors, reset } = useForm({
        document_type_id: '',
        policy_name: '',
        version: '1.0',
        remarks: '',
        file: null as File | null,
    });

    const handleUpload = (e: React.FormEvent) => {
        e.preventDefault();
        post('/hr-policies', {
            onSuccess: () => {
                reset();
                setUploadOpen(false);
            },
        });
    };

    const getPolicyColor = (code: string) => {
        if (code.includes('leave')) {
            return {
                bg: 'bg-emerald-50 text-emerald-600 border-emerald-100',
                btn: 'bg-emerald-600 hover:bg-emerald-700',
            };
        }

        if (code.includes('wfh')) {
            return {
                bg: 'bg-amber-50 text-amber-600 border-amber-100',
                btn: 'bg-amber-600 hover:bg-amber-700',
            };
        }

        return {
            bg: 'bg-blue-50 text-blue-600 border-blue-100',
            btn: 'bg-blue-600 hover:bg-blue-700',
        };
    };

    return (
        <>
            <Head title="Company HR Policies" />

            <div className="mx-auto flex w-full max-w-full flex-1 flex-col gap-6 p-6 md:p-8 2xl:max-w-[1600px]">
                <div className="flex flex-col items-start justify-between gap-4 sm:flex-row sm:items-center">
                    <Heading
                        title="Company HR Policies"
                        description="Official HR, Leave, and Workplace Policies with Version Control"
                    />

                    <div className="flex w-full flex-wrap items-center gap-3 sm:w-auto">
                        <SearchInput
                            value={search}
                            onChange={setSearch}
                            onSearch={(value) => {
                                router.get(
                                    '/hr-policies',
                                    value ? { search: value } : {},
                                    { preserveState: true, replace: true },
                                );
                            }}
                            placeholder="Search policies..."
                        />

                        <Dialog open={uploadOpen} onOpenChange={setUploadOpen}>
                            <DialogTrigger asChild>
                                <Button className="gap-1.5 bg-primary text-white shadow-sm hover:bg-primary/90">
                                    <Plus className="size-4" />
                                    Upload New Policy Version
                                </Button>
                            </DialogTrigger>
                            <DialogContent className="sm:max-w-md">
                                <DialogHeader>
                                    <DialogTitle className="flex items-center gap-2">
                                        <Shield className="size-5 text-primary" />
                                        Upload Policy Document
                                    </DialogTitle>
                                    <DialogDescription>
                                        Publish a new company-wide policy
                                        document or revision.
                                    </DialogDescription>
                                </DialogHeader>
                                <form
                                    onSubmit={handleUpload}
                                    className="space-y-4 py-2"
                                >
                                    <div className="space-y-1.5">
                                        <Label htmlFor="document_type_id">
                                            Policy Type *
                                        </Label>
                                        <Select
                                            value={data.document_type_id}
                                            onValueChange={(val) => {
                                                const type = policyTypes.find(
                                                    (t) =>
                                                        t.id.toString() === val,
                                                );
                                                setData((prev) => ({
                                                    ...prev,
                                                    document_type_id: val,
                                                    policy_name: type
                                                        ? `${type.document_name} ${new Date().getFullYear()}`
                                                        : '',
                                                }));
                                            }}
                                        >
                                            <SelectTrigger id="document_type_id">
                                                <SelectValue placeholder="Select type" />
                                            </SelectTrigger>
                                            <SelectContent>
                                                {policyTypes.map((t) => (
                                                    <SelectItem
                                                        key={t.id}
                                                        value={t.id.toString()}
                                                    >
                                                        {t.document_name}
                                                    </SelectItem>
                                                ))}
                                            </SelectContent>
                                        </Select>
                                        <InputError
                                            message={errors.document_type_id}
                                        />
                                    </div>

                                    <div className="space-y-1.5">
                                        <Label htmlFor="policy_name">
                                            Policy Name *
                                        </Label>
                                        <Input
                                            id="policy_name"
                                            value={data.policy_name}
                                            onChange={(e) =>
                                                setData(
                                                    'policy_name',
                                                    e.target.value,
                                                )
                                            }
                                            placeholder="e.g. HR Policy 2026"
                                        />
                                        <InputError
                                            message={errors.policy_name}
                                        />
                                    </div>

                                    <div className="space-y-1.5">
                                        <Label htmlFor="version">
                                            Version Number *
                                        </Label>
                                        <Input
                                            id="version"
                                            value={data.version}
                                            onChange={(e) =>
                                                setData(
                                                    'version',
                                                    e.target.value,
                                                )
                                            }
                                            placeholder="e.g. 1.0 or 1.1"
                                        />
                                        <InputError message={errors.version} />
                                    </div>

                                    <div className="space-y-1.5">
                                        <Label htmlFor="remarks">
                                            Revision Notes / Remarks
                                        </Label>
                                        <textarea
                                            id="remarks"
                                            rows={2}
                                            value={data.remarks}
                                            onChange={(e) =>
                                                setData(
                                                    'remarks',
                                                    e.target.value,
                                                )
                                            }
                                            placeholder="Summary of policy updates..."
                                            className="w-full rounded-lg border border-input bg-background p-2.5 text-sm ring-offset-background placeholder:text-muted-foreground focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                                        />
                                        <InputError message={errors.remarks} />
                                    </div>

                                    <div className="space-y-1.5">
                                        <Label htmlFor="file">
                                            Policy PDF File *
                                        </Label>
                                        <Input
                                            id="file"
                                            type="file"
                                            accept=".pdf"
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
                                        />
                                        <InputError message={errors.file} />
                                    </div>

                                    <DialogFooter className="pt-3">
                                        <Button
                                            variant="outline"
                                            type="button"
                                            onClick={() => setUploadOpen(false)}
                                        >
                                            Cancel
                                        </Button>
                                        <Button
                                            type="submit"
                                            disabled={processing}
                                            className="bg-primary text-white hover:bg-primary/90"
                                        >
                                            {processing
                                                ? 'Publishing...'
                                                : 'Publish Policy'}
                                        </Button>
                                    </DialogFooter>
                                </form>
                            </DialogContent>
                        </Dialog>
                    </div>
                </div>

                {/* Policies Cards Grid (Matching Figma iPhone 16 Plus - 11) */}
                <div className="grid grid-cols-1 gap-6 md:grid-cols-2 lg:grid-cols-3">
                    {policies.data.length === 0 ? (
                        <div className="col-span-full rounded-xl border border-dashed border-border bg-card p-12 text-center text-muted-foreground">
                            <FileText className="mx-auto mb-3 size-12 text-muted-foreground/40" />
                            <p className="text-base font-semibold">
                                No Policy Documents Yet
                            </p>
                            <p className="mt-1 text-sm">
                                Click "Upload New Policy Version" to publish
                                company policies.
                            </p>
                        </div>
                    ) : (
                        policies.data.map((policy) => {
                            const colors = getPolicyColor(policy.document_code);

                            return (
                                <div
                                    key={policy.id}
                                    className="flex flex-col justify-between rounded-xl border border-border/60 bg-card p-6 shadow-sm transition-shadow hover:shadow-md"
                                >
                                    <div className="space-y-4">
                                        <div className="flex items-start gap-4">
                                            <div
                                                className={`flex size-14 items-center justify-center rounded-xl border ${colors.bg}`}
                                            >
                                                <FileText className="size-7" />
                                            </div>
                                            <div>
                                                <h3 className="text-lg font-bold text-foreground">
                                                    {policy.policy_name}
                                                </h3>
                                                <div className="mt-1 flex items-center gap-2 text-xs text-muted-foreground">
                                                    <span className="font-semibold text-foreground">
                                                        {policy.version}
                                                    </span>
                                                    <span>•</span>
                                                    {policy.updated_at && (
                                                        <span>
                                                            Updated:{' '}
                                                            {formatDateTime(
                                                                policy.updated_at,
                                                            )}
                                                        </span>
                                                    )}
                                                </div>
                                            </div>
                                        </div>

                                        {policy.remarks && (
                                            <p className="rounded-xl border border-border/50 bg-neutral-50 p-2.5 text-xs text-muted-foreground">
                                                {policy.remarks}
                                            </p>
                                        )}
                                    </div>

                                    <div className="mt-6 flex items-center gap-2 border-t border-border/60 pt-4">
                                        {policy.file_url ? (
                                            <Button
                                                asChild
                                                className="h-11 flex-1 gap-2 rounded-xl bg-blue-600 font-semibold text-white shadow-sm hover:bg-blue-700"
                                            >
                                                <a
                                                    href={policy.file_url}
                                                    target="_blank"
                                                    rel="noopener noreferrer"
                                                >
                                                    <Eye className="size-4" />
                                                    VIEW DOCUMENT
                                                </a>
                                            </Button>
                                        ) : (
                                            <Button
                                                disabled
                                                variant="outline"
                                                className="h-11 flex-1 rounded-xl font-semibold"
                                            >
                                                No PDF Attached
                                            </Button>
                                        )}

                                        <DeleteConfirmDialog
                                            form={{
                                                action: `/hr-policies/${policy.id}`,
                                                method: 'delete',
                                            }}
                                            title="Delete Policy Document"
                                            description={`Are you sure you want to delete "${policy.policy_name}" (${policy.version})? It will be removed from active policy listings.`}
                                            confirmLabel="Delete Policy"
                                            trigger={
                                                <Button
                                                    type="button"
                                                    variant="outline"
                                                    size="icon"
                                                    aria-label={`Delete ${policy.policy_name}`}
                                                    className="h-11 w-11 shrink-0 rounded-xl border-rose-200 text-rose-600 hover:bg-rose-50 hover:text-rose-700"
                                                >
                                                    <Trash2 className="size-4" />
                                                </Button>
                                            }
                                        />
                                    </div>
                                </div>
                            );
                        })
                    )}

                    <PaginationFooter
                        currentPage={policies.current_page}
                        lastPage={policies.last_page}
                        total={policies.total}
                        itemLabel="policies"
                        links={policies.links}
                    />
                </div>
            </div>
        </>
    );
}

HrPoliciesIndex.layout = {
    breadcrumbs: [
        {
            title: 'Dashboard',
            href: dashboard(),
        },
        {
            title: 'HR Policies',
            href: '/hr-policies',
        },
    ],
};
