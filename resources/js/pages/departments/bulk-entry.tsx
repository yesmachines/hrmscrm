import { Head, Link, useForm } from '@inertiajs/react';
import { ArrowLeft, Briefcase, Building2 } from 'lucide-react';
import type { FormEvent } from 'react';
import { useState } from 'react';
import DepartmentDesignationBulkEntryController from '@/actions/App/Http/Controllers/Organisation/DepartmentDesignationBulkEntryController';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { dashboard } from '@/routes';

type DepartmentRow = {
    name: string;
    code: string;
};

type DesignationRow = {
    department: string;
    title: string;
    shortcode: string;
};

function parseTabSeparatedRows(value: string, columns: number): string[][] {
    return value
        .split(/\r?\n/)
        .filter((line) => line.trim() !== '')
        .map((line) => {
            const cells = line.split('\t');

            return Array.from({ length: columns }, (_, index) =>
                (cells[index] ?? '').trim(),
            );
        });
}

function FormErrors({ errors }: { errors: Record<string, string> }) {
    const messages = Object.values(errors);

    if (messages.length === 0) {
        return null;
    }

    return (
        <div className="space-y-1 rounded-lg border border-destructive/30 bg-destructive/5 p-3 text-sm text-destructive">
            {messages.map((message, index) => (
                <div key={`${index}-${message}`}>
                    <InputError message={message} />
                </div>
            ))}
        </div>
    );
}

export default function DepartmentDesignationBulkEntry() {
    const [departmentText, setDepartmentText] = useState('');
    const [designationText, setDesignationText] = useState('');
    const departmentsForm = useForm<{ rows: DepartmentRow[] }>({ rows: [] });
    const designationsForm = useForm<{ rows: DesignationRow[] }>({ rows: [] });

    function submitDepartments(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        departmentsForm
            .transform(() => ({
                rows: parseTabSeparatedRows(departmentText, 2).map(
                    ([name, code]) => ({ name, code }),
                ),
            }));
        departmentsForm.post(
            DepartmentDesignationBulkEntryController.storeDepartments.url(),
            {
                preserveScroll: true,
                onSuccess: () => setDepartmentText(''),
            },
        );
    }

    function submitDesignations(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        designationsForm
            .transform(() => ({
                rows: parseTabSeparatedRows(designationText, 3).map(
                    ([department, title, shortcode]) => ({
                        department,
                        title,
                        shortcode,
                    }),
                ),
            }));
        designationsForm.post(
            DepartmentDesignationBulkEntryController.storeDesignations.url(),
            {
                preserveScroll: true,
                onSuccess: () => setDesignationText(''),
            },
        );
    }

    return (
        <>
            <Head title="Bulk department and designation entry" />

            <div className="mx-auto flex w-full max-w-5xl flex-1 flex-col gap-6 p-4 sm:p-6 md:p-8">
                <div className="flex items-center gap-3">
                    <Button variant="outline" size="icon" asChild>
                        <Link href={dashboard()} aria-label="Back to dashboard">
                            <ArrowLeft className="size-4" />
                        </Link>
                    </Button>
                    <div>
                        <h1 className="text-2xl font-bold tracking-tight text-foreground">
                            Bulk department and designation entry
                        </h1>
                        <p className="text-sm text-muted-foreground">
                            Paste rows copied directly from the entry workbook.
                            New records are saved as Active.
                        </p>
                    </div>
                </div>

                <section className="space-y-4 rounded-2xl border border-border/80 bg-card p-5 shadow-xs sm:p-6">
                    <div className="flex items-center gap-2">
                        <Building2 className="size-5 text-primary" />
                        <h2 className="text-lg font-semibold">Departments</h2>
                    </div>
                    <p className="text-sm text-muted-foreground">
                        Copy the Department Name and Department Code columns
                        (skip the header). Department Code is required. Paste
                        one row per line with tab-separated columns.
                    </p>
                    <form className="space-y-4" onSubmit={submitDepartments}>
                        <textarea
                            value={departmentText}
                            onChange={(event) =>
                                setDepartmentText(event.target.value)
                            }
                            placeholder={'Operations\tOPS\nFinance\tFIN'}
                            rows={8}
                            className="w-full rounded-lg border border-input bg-background px-3 py-2 font-mono text-sm shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/30"
                            aria-label="Department names and codes"
                        />
                        <FormErrors errors={departmentsForm.errors} />
                        <Button
                            type="submit"
                            disabled={
                                departmentsForm.processing ||
                                departmentText.trim() === ''
                            }
                        >
                            {departmentsForm.processing
                                ? 'Saving departments…'
                                : 'Save departments'}
                        </Button>
                    </form>
                </section>

                <section className="space-y-4 rounded-2xl border border-border/80 bg-card p-5 shadow-xs sm:p-6">
                    <div className="flex items-center gap-2">
                        <Briefcase className="size-5 text-primary" />
                        <h2 className="text-lg font-semibold">Designations</h2>
                    </div>
                    <p className="text-sm text-muted-foreground">
                        Save departments first. Then copy the Department,
                        Designation, and Designation Code columns (skip the
                        header).
                        The same designation title can belong to different
                        departments.
                    </p>
                    <form className="space-y-4" onSubmit={submitDesignations}>
                        <textarea
                            value={designationText}
                            onChange={(event) =>
                                setDesignationText(event.target.value)
                            }
                            placeholder={
                                'Operations\tOperations Manager\tOM\nFinance\tAccountant\tACC'
                            }
                            rows={12}
                            className="w-full rounded-lg border border-input bg-background px-3 py-2 font-mono text-sm shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/30"
                            aria-label="Department, designation, and designation code rows"
                        />
                        <FormErrors errors={designationsForm.errors} />
                        <Button
                            type="submit"
                            disabled={
                                designationsForm.processing ||
                                designationText.trim() === ''
                            }
                        >
                            {designationsForm.processing
                                ? 'Saving designations…'
                                : 'Save designations'}
                        </Button>
                    </form>

                    <p className="text-xs text-muted-foreground">
                        Existing departments/designation pairs and repeated
                        rows are left unchanged and counted in the confirmation.
                        Invalid or inactive department names are reported before
                        any designations are saved.
                    </p>
                </section>
            </div>
        </>
    );
}

DepartmentDesignationBulkEntry.layout = {
    breadcrumbs: [
        { title: 'Dashboard', href: dashboard() },
        {
            title: 'Bulk department and designation entry',
            href: DepartmentDesignationBulkEntryController.create.url(),
        },
    ],
};
