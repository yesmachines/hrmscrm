import { Head, Link, useForm } from '@inertiajs/react';
import { ArrowLeft, FileSpreadsheet, UploadCloud } from 'lucide-react';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { dashboard } from '@/routes';

export default function BenefitRequestImport() {
    const form = useForm<{ file: File | null }>({ file: null });

    const submit = (event: React.FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        form.post('/benefit-requests/import');
    };

    return (
        <>
            <Head title="Import" />

            <div className="mx-auto flex w-full max-w-full 2xl:max-w-[1600px] flex-1 flex-col gap-6 p-6 md:p-8">
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <Heading
                        title="Import"
                        description="Upload benefit claims using the Excel template"
                    />
                    <Button variant="outline" asChild>
                        <Link href="/benefit-requests">
                            <ArrowLeft className="mr-2 size-4" />
                            Back to requests
                        </Link>
                    </Button>
                </div>

                <section className="max-w-lg rounded-2xl border border-border bg-white p-5 shadow-sm">
                    <form onSubmit={submit} className="space-y-4">
                        <div className="rounded-lg border border-dashed border-border bg-muted/20 p-4 text-center">
                            <UploadCloud className="mx-auto mb-2 size-8 text-muted-foreground/70" />
                            <p className="text-sm font-medium">
                                Select Excel Spreadsheet <span className="text-destructive" aria-hidden="true">*</span>
                            </p>
                            <p className="mb-3 mt-0.5 text-xs text-muted-foreground">
                                Maximum file size: 5MB (.xls)
                            </p>
                            <Input
                                id="benefit-import-file"
                                type="file"
                                accept=".xls,application/vnd.ms-excel,application/xml,text/xml"
                                onChange={(event) =>
                                    form.setData('file', event.target.files?.[0] ?? null)
                                }
                                required
                                className="cursor-pointer"
                            />
                            <InputError message={form.errors.file} className="mt-2" />
                        </div>

                        <div className="space-y-1.5 rounded-md border bg-muted/40 p-3 text-xs text-muted-foreground">
                            <p>• Use the sample file columns. Leave <strong>benefit_code</strong> blank to match by <strong>Category</strong>.</p>
                            <p>• Dates: DD-MM-YYYY, within the current year.</p>
                            <p>• Save as XML Spreadsheet 2003 (.xls).</p>
                            <div className="pt-2">
                                <a
                                    href="/benefit-requests/import/template"
                                    download="benefit_requests_import_template.xls"
                                    className="inline-flex items-center gap-1.5 font-semibold text-emerald-600 hover:text-emerald-700 hover:underline"
                                >
                                    <FileSpreadsheet className="size-3.5" />
                                    Download Sample Excel (.xls) &rarr;
                                </a>
                            </div>
                        </div>

                        <Button
                            type="submit"
                            disabled={form.processing || form.data.file === null}
                        >
                            <UploadCloud className="mr-2 size-4" />
                            {form.processing ? 'Importing...' : 'Import'}
                        </Button>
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
        { title: 'Import', href: '/benefit-requests/import' },
    ],
};
