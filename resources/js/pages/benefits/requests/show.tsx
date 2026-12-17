import { useForm, Head, Link, router, setLayoutProps } from '@inertiajs/react';
import { ArrowLeft, CheckCircle2, FileText } from 'lucide-react';
import DeleteConfirmDialog from '@/components/delete-confirm-dialog';
import InputError from '@/components/input-error';
import Heading from '@/components/heading';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import { dashboard } from '@/routes';
import { destroy } from '@/routes/benefit-requests';

type BenefitRequest = {
    id: number;
    request_no: string;
    request_date: string;
    remarks: string;
    status: string;
    amount: string | null;
    currency: string | null;
    relationship: string | null;
    is_imported: boolean;
    imported_by: string | null;
    benefit_type: { name: string | null; code: string | null };
    employee: {
        name: string;
        code: string | null;
        designation: string | null;
        email: string | null;
    };
    documents: {
        id: number;
        name: string;
        status: string;
        expiry_date: string | null;
        download_url: string;
    }[];
    history: {
        status: string;
        comments: string | null;
        done_on: string | null;
        done_by: string;
    }[];
};

export default function BenefitRequestShow({
    benefitRequest,
}: {
    benefitRequest: BenefitRequest;
}) {
    const approvalForm = useForm({
        amount: '',
        currency: '',
        comments: '',
    });
    const rejectionForm = useForm({ comments: '' });

    setLayoutProps({
        breadcrumbs: [
            { title: 'Dashboard', href: dashboard() },
            { title: 'Benefit requests', href: '/benefit-requests' },
            {
                title: benefitRequest.request_no,
                href: `/benefit-requests/${benefitRequest.id}`,
            },
        ],
    });

    const approve = (event: React.FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        approvalForm.post(`/benefit-requests/${benefitRequest.id}/approve`);
    };

    const reject = (event: React.FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        rejectionForm.post(`/benefit-requests/${benefitRequest.id}/reject`);
    };

    const complete = () => {
        router.post(`/benefit-requests/${benefitRequest.id}/complete`);
    };

    return (
        <>
            <Head title={`Benefit request ${benefitRequest.request_no}`} />

            <div className="mx-auto flex w-full max-w-full 2xl:max-w-[1600px] flex-1 flex-col gap-6 p-6 md:p-8">
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <Heading
                        title={benefitRequest.request_no}
                        description={`${benefitRequest.benefit_type.name ?? 'Benefit'} · submitted ${benefitRequest.request_date}`}
                    />
                    <div className="flex flex-wrap gap-2">
                        <Button variant="outline" asChild>
                            <Link href="/benefit-requests">
                                <ArrowLeft className="mr-2 size-4" />
                                Back to requests
                            </Link>
                        </Button>
                        <DeleteConfirmDialog
                            form={destroy.form(benefitRequest.id)}
                            title="Permanently delete this benefit request?"
                            description="This deletes the request, its attachments, and its approval history. This cannot be undone."
                            triggerLabel="Delete request"
                        />
                    </div>
                </div>

                {benefitRequest.is_imported && (
                    <p className="rounded-lg border border-border bg-muted/40 p-3 text-sm text-muted-foreground">
                        Legacy claim history imported
                        {benefitRequest.imported_by
                            ? ` by ${benefitRequest.imported_by}`
                            : ''}
                        . No attachments were created during import.
                    </p>
                )}

                <div className="grid gap-6 xl:grid-cols-[minmax(0,1.3fr)_minmax(320px,0.7fr)]">
                    <section className="space-y-5 rounded-2xl border border-border bg-white p-5 shadow-sm">
                        <div className="grid gap-4 sm:grid-cols-2">
                            <div>
                                <p className="text-xs font-medium uppercase text-muted-foreground">
                                    Employee
                                </p>
                                <p className="mt-1 font-medium">
                                    {benefitRequest.employee.name}
                                </p>
                                <p className="text-sm text-muted-foreground">
                                    {benefitRequest.employee.code ?? '—'}
                                </p>
                                {benefitRequest.employee.email && (
                                    <p className="text-sm text-muted-foreground">
                                        {benefitRequest.employee.email}
                                    </p>
                                )}
                            </div>
                            <div>
                                <p className="text-xs font-medium uppercase text-muted-foreground">
                                    Current status
                                </p>
                                <p className="mt-1 font-semibold capitalize">
                                    {benefitRequest.status}
                                </p>
                                {benefitRequest.amount && (
                                    <p className="text-sm text-muted-foreground">
                                        Approved amount: {benefitRequest.currency}{' '}
                                        {benefitRequest.amount}
                                    </p>
                                )}
                            </div>
                            {benefitRequest.relationship && (
                                <div>
                                    <p className="text-xs font-medium uppercase text-muted-foreground">
                                        Relationship
                                    </p>
                                    <p className="mt-1 capitalize">
                                        {benefitRequest.relationship}
                                    </p>
                                </div>
                            )}
                            <div className="sm:col-span-2">
                                <p className="text-xs font-medium uppercase text-muted-foreground">
                                    Employee description
                                </p>
                                <p className="mt-1 whitespace-pre-wrap text-sm">
                                    {benefitRequest.remarks}
                                </p>
                            </div>
                        </div>

                        <div className="border-t border-border pt-5">
                            <h2 className="font-semibold">Required documents</h2>
                            <div className="mt-3 divide-y divide-border">
                                {benefitRequest.documents.length === 0 ? (
                                    <p className="py-3 text-sm text-muted-foreground">
                                        No documents were uploaded.
                                    </p>
                                ) : (
                                    benefitRequest.documents.map((document) => (
                                        <div
                                            key={document.id}
                                            className="flex flex-wrap items-center justify-between gap-3 py-3"
                                        >
                                            <div className="flex items-center gap-2">
                                                <FileText className="size-4 text-muted-foreground" />
                                                <div>
                                                    <p className="text-sm font-medium">
                                                        {document.name}
                                                    </p>
                                                    <p className="text-xs capitalize text-muted-foreground">
                                                        {document.status}
                                                        {document.expiry_date
                                                            ? ` · expires ${document.expiry_date}`
                                                            : ''}
                                                    </p>
                                                </div>
                                            </div>
                                            <a
                                                href={document.download_url}
                                                className="text-sm font-medium text-primary hover:underline"
                                            >
                                                Download
                                            </a>
                                        </div>
                                    ))
                                )}
                            </div>
                        </div>

                        <div className="border-t border-border pt-5">
                            <h2 className="font-semibold">Review history</h2>
                            <div className="mt-3 space-y-3">
                                {benefitRequest.history.length === 0 ? (
                                    <p className="text-sm text-muted-foreground">
                                        No review actions yet.
                                    </p>
                                ) : (
                                    benefitRequest.history.map((item, index) => (
                                        <div
                                            key={`${item.status}-${index}`}
                                            className="rounded-lg bg-muted/40 p-3"
                                        >
                                            <div className="flex flex-wrap justify-between gap-2">
                                                <p className="text-sm font-medium capitalize">
                                                    {item.status} by {item.done_by}
                                                </p>
                                                <p className="text-xs text-muted-foreground">
                                                    {item.done_on}
                                                </p>
                                            </div>
                                            {item.comments && (
                                                <p className="mt-1 whitespace-pre-wrap text-sm text-muted-foreground">
                                                    {item.comments}
                                                </p>
                                            )}
                                        </div>
                                    ))
                                )}
                            </div>
                        </div>
                    </section>

                    {benefitRequest.status === 'submitted' && (
                        <div className="space-y-6">
                            <form
                                onSubmit={approve}
                                className="space-y-4 rounded-2xl border border-border bg-white p-5 shadow-sm"
                            >
                                <h2 className="font-semibold">Approve request</h2>
                                <div className="grid gap-4 sm:grid-cols-2">
                                    <div className="grid gap-2">
                                        <Label htmlFor="amount">
                                            Approved amount <span className="text-destructive" aria-hidden="true">*</span>
                                        </Label>
                                        <Input
                                            id="amount"
                                            type="number"
                                            min="0.01"
                                            step="0.01"
                                            value={approvalForm.data.amount}
                                            onChange={(event) =>
                                                approvalForm.setData(
                                                    'amount',
                                                    event.target.value,
                                                )
                                            }
                                            required
                                        />
                                        <InputError
                                            message={approvalForm.errors.amount}
                                        />
                                    </div>
                                    <div className="grid gap-2">
                                        <Label htmlFor="currency">
                                            Currency <span className="text-destructive" aria-hidden="true">*</span>
                                        </Label>
                                        <Input
                                            id="currency"
                                            maxLength={3}
                                            placeholder="AED"
                                            value={approvalForm.data.currency}
                                            onChange={(event) =>
                                                approvalForm.setData(
                                                    'currency',
                                                    event.target.value.toUpperCase(),
                                                )
                                            }
                                            required
                                        />
                                        <InputError
                                            message={approvalForm.errors.currency}
                                        />
                                    </div>
                                </div>
                                <div className="grid gap-2">
                                    <Label htmlFor="approval-comments">
                                        Comments (optional)
                                    </Label>
                                    <Textarea
                                        id="approval-comments"
                                        value={approvalForm.data.comments}
                                        onChange={(event) =>
                                            approvalForm.setData(
                                                'comments',
                                                event.target.value,
                                            )
                                        }
                                        rows={3}
                                    />
                                    <InputError
                                        message={approvalForm.errors.comments}
                                    />
                                </div>
                                <Button
                                    type="submit"
                                    disabled={approvalForm.processing}
                                >
                                    <CheckCircle2 className="mr-2 size-4" />
                                    Approve and watermark claim
                                </Button>
                                <InputError
                                    message={approvalForm.errors.status}
                                />
                                <InputError
                                    message={approvalForm.errors.documents}
                                />
                            </form>

                            <form
                                onSubmit={reject}
                                className="space-y-4 rounded-2xl border border-border bg-white p-5 shadow-sm"
                            >
                                <h2 className="font-semibold">Reject request</h2>
                                <div className="grid gap-2">
                                    <Label htmlFor="rejection-comments">
                                        Reason <span className="text-destructive" aria-hidden="true">*</span>
                                    </Label>
                                    <Textarea
                                        id="rejection-comments"
                                        value={rejectionForm.data.comments}
                                        onChange={(event) =>
                                            rejectionForm.setData(
                                                'comments',
                                                event.target.value,
                                            )
                                        }
                                        rows={3}
                                        required
                                    />
                                    <InputError
                                        message={rejectionForm.errors.comments}
                                    />
                                </div>
                                <Button
                                    type="submit"
                                    variant="destructive"
                                    disabled={rejectionForm.processing}
                                >
                                    Reject request
                                </Button>
                            </form>
                        </div>
                    )}

                    {benefitRequest.status === 'approved' && (
                        <section className="space-y-4 rounded-2xl border border-border bg-white p-5 shadow-sm">
                            <h2 className="font-semibold">Payment</h2>
                            <p className="text-sm text-muted-foreground">
                                Mark this approved benefit as paid.
                            </p>
                            <Button onClick={complete}>
                                Mark as paid
                            </Button>
                        </section>
                    )}
                </div>
            </div>
        </>
    );
}
