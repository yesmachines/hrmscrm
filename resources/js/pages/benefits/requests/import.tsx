import { Head, Link, useForm } from '@inertiajs/react';
import { ArrowLeft, Download, UploadCloud } from 'lucide-react';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { dashboard } from '@/routes';

export default function BenefitRequestImport() {
    const form = useForm<{ file: File | null }>({ file: null });

    const submit = (event: React.FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        form.post('/benefit-requests/import');
    };

    return (
        <>
            <Head title="Import benefit history" />

            <div className="mx-auto flex w-full max-w-full 2xl:max-w-[1600px] flex-1 flex-col gap-6 p-6 md:p-8">
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <Heading
                        title="Import benefit history"
                        description="Upload current-year employee benefit claims from CSV or the Excel template"
                    />
                    <Button variant="outline" asChild>
                        <Link href="/benefit-requests">
                            <ArrowLeft className="mr-2 size-4" />
                            Back to requests
                        </Link>
                    </Button>
                </div>

                <section className="space-y-5 rounded-2xl border border-border bg-white p-5 shadow-sm">
                    <div className="space-y-3">
                        <h2 className="font-semibold">CSV / Excel format</h2>
                        <p className="text-sm text-muted-foreground">
                            The first row must contain these headers. Keep the
                            relationship cell blank for employee benefits and use
                            a configured relationship for dependent benefits.
                        </p>
                        <code className="block overflow-x-auto rounded-lg bg-muted/50 p-3 text-xs">
                            employee_code,benefit_code,request_date,relationship,description,status,amount,currency,request_no
                        </code>
                        <p className="text-sm text-muted-foreground">
                            Use a current-year date in YYYY-MM-DD format and one
                            of these statuses: submitted, approved, rejected,
                            completed, or cancelled. Approved and completed
                            claims require an amount and three-letter currency.
                            Leave request_no blank to generate one.
                        </p>
                        <p className="text-sm text-muted-foreground">
                            Attachments are not imported. The whole file is
                            rejected if any row is invalid or duplicates an
                            existing claim or another row; no partial records
                            are created.
                        </p>
                        <p className="text-sm text-muted-foreground">
                            The XLS template uses Excel 2003 XML format and can
                            be uploaded directly. If you save it in another
                            Excel format, export it as CSV before importing.
                        </p>
                        <div className="flex flex-wrap items-center gap-4">
                            <a
                                href="/benefit-requests/import/template"
                                download="benefit_requests_import_template.xls"
                                className="inline-flex items-center gap-2 text-sm font-medium text-primary hover:underline"
                            >
                                <Download className="size-4" />
                                Download sample XLS
                            </a>
                            <a
                                href="/benefit-requests/import/template?format=csv"
                                download="benefit_requests_import_template.csv"
                                className="inline-flex items-center gap-2 text-sm font-medium text-primary hover:underline"
                            >
                                <Download className="size-4" />
                                Download sample CSV
                            </a>
                        </div>
                        <p className="text-xs text-muted-foreground">
                            Replace the example EMP001 and BEN001 codes with
                            employee and benefit codes that exist in the system.
                        </p>
                    </div>

                    <form onSubmit={submit} className="grid gap-4 border-t border-border pt-5">
                        <div className="grid gap-2">
                            <Label htmlFor="benefit-import-file">CSV or XLS file</Label>
                            <Input
                                id="benefit-import-file"
                                type="file"
                                accept=".csv,.txt,.xls,text/csv,application/vnd.ms-excel,application/xml,text/xml"
                                onChange={(event) =>
                                    form.setData('file', event.target.files?.[0] ?? null)
                                }
                                required
                            />
                            <InputError message={form.errors.file} />
                        </div>

                        <div>
                            <Button
                                type="submit"
                                disabled={form.processing || form.data.file === null}
                            >
                                <UploadCloud className="mr-2 size-4" />
                                {form.processing ? 'Importing...' : 'Import benefit history'}
                            </Button>
                        </div>
                    </form>
                </section>
            </div>
        </>
    );
}

BenefitRequestImport.layout = {
    breadcrumbs: [
        { title: 'Dashboard', href: dashboard() },
        { title: 'Benefit requests', href: '/benefit-requests' },
        { title: 'Import benefit history', href: '/benefit-requests/import' },
    ],
};
