import { Form, Head, Link } from '@inertiajs/react';
import { Download, FileSpreadsheet, Upload } from 'lucide-react';
import EmployeeController from '@/actions/App/Http/Controllers/Employees/EmployeeController';
import {
    confirm,
    discard,
    errors as downloadErrors,
    store,
    template,
} from '@/actions/App/Http/Controllers/Employees/EmployeeProfileImportController';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { dashboard } from '@/routes';

type Preview = {
    token: string;
    valid: { row: number; number: string; name: string }[];
    errors: { row: number; number: string; message: string }[];
    warnings: {
        row: number;
        number: string;
        name: string;
        column: string;
        reason: string;
    }[];
};

export default function EmployeeProfileImport({
    preview,
    previewExpired,
}: {
    preview: Preview | null;
    previewExpired: boolean;
}) {
    return (
        <>
            <Head title="Import employee profiles" />

            <div className="mx-auto flex w-full max-w-3xl flex-col gap-6 p-6 md:p-8">
                <Heading
                    title="Import employee profiles"
                    description="Add new employees from a spreadsheet. Existing employees are not changed."
                />

                <section className="space-y-4 rounded-xl border border-border p-6">
                    <ul className="list-disc space-y-2 pl-5 text-sm text-muted-foreground">
                        <li>
                            Enter each employee number once and keep any leading
                            zeros. The office mobile number must also be unique
                            for each employee.
                        </li>
                        <li>
                            Enter the name, department, designation and office
                            mobile number. Include the country code, for example
                            +971501234567. Work email is optional.
                        </li>
                        <li>
                            Upload the completed Excel template or save your own
                            spreadsheet as CSV UTF-8. Use DD/MM/YYYY for dates.
                            Limit: 2,000 rows and 5 MB per file.
                        </li>
                    </ul>
                    <div className="flex flex-wrap gap-3">
                        <Button variant="outline" asChild>
                            <a
                                href={template.url({
                                    query: { format: 'xls' },
                                })}
                            >
                                <FileSpreadsheet className="size-4 text-emerald-600" />
                                Excel template (.xls)
                            </a>
                        </Button>
                        <Button variant="outline" asChild>
                            <a href={template.url()}>
                                <Download className="size-4" />
                                CSV template (.csv)
                            </a>
                        </Button>
                    </div>
                </section>

                {previewExpired && (
                    <p role="status" className="text-sm text-muted-foreground">
                        This preview has expired. Upload the spreadsheet again.
                    </p>
                )}

                <Form {...store.form()} className="space-y-4" resetOnSuccess>
                    {({ errors, processing }) => (
                        <>
                            <div className="space-y-2">
                                <Label htmlFor="file">Spreadsheet</Label>
                                <Input
                                    id="file"
                                    name="file"
                                    type="file"
                                    accept=".csv,.xls,.xml"
                                    required
                                />
                                <InputError
                                    message={errors.file}
                                    className="whitespace-pre-line"
                                />
                            </div>
                            <div className="flex items-center gap-3">
                                <Button type="submit" disabled={processing}>
                                    <Upload className="size-4" />
                                    {processing
                                        ? 'Checking...'
                                        : 'Preview import'}
                                </Button>
                                <Button variant="outline" asChild>
                                    <Link href={EmployeeController.index.url()}>
                                        Back to employees
                                    </Link>
                                </Button>
                            </div>
                        </>
                    )}
                </Form>

                {preview && (
                    <section
                        key={preview.token}
                        aria-labelledby="employee-import-preview"
                        className="space-y-4 rounded-xl border border-border p-6"
                    >
                        <div className="flex flex-wrap items-start justify-between gap-3">
                            <div>
                                <h2
                                    id="employee-import-preview"
                                    className="font-semibold"
                                >
                                    Import preview
                                </h2>
                                <p className="text-sm text-muted-foreground">
                                    {preview.valid.length} ready to import ·{' '}
                                    {preview.errors.length} with errors
                                    {preview.warnings.length > 0 &&
                                        ` · ${preview.warnings.length} with fields left blank`}
                                </p>
                            </div>
                            {preview.errors.length > 0 && (
                                <Button variant="outline" asChild>
                                    <a
                                        href={downloadErrors.url({
                                            query: { token: preview.token },
                                        })}
                                    >
                                        <Download className="size-4" />
                                        Download errors (.csv)
                                    </a>
                                </Button>
                            )}
                        </div>
                        <div className="max-h-80 overflow-auto">
                            <table className="w-full text-left text-sm">
                                <thead>
                                    <tr>
                                        <th className="p-2">Row</th>
                                        <th className="p-2">Employee Number</th>
                                        <th className="p-2">Result</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {preview.errors.map((row) => (
                                        <tr key={row.row} className="border-t">
                                            <td className="p-2">{row.row}</td>
                                            <td className="p-2">
                                                {row.number}
                                            </td>
                                            <td className="p-2 text-destructive">
                                                {row.message}
                                            </td>
                                        </tr>
                                    ))}
                                    {preview.valid.map((row) => (
                                        <tr key={row.row} className="border-t">
                                            <td className="p-2">{row.row}</td>
                                            <td className="p-2">
                                                {row.number}
                                            </td>
                                            <td className="p-2">
                                                Ready: {row.name}
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                        {preview.warnings.length > 0 && (
                            <section
                                aria-labelledby="employee-import-warnings"
                                className="space-y-3 rounded-lg border border-amber-300 p-4 dark:border-amber-700"
                                role="status"
                            >
                                <div>
                                    <h3
                                        id="employee-import-warnings"
                                        className="font-semibold"
                                    >
                                        Fields not saved
                                    </h3>
                                    <p className="text-sm text-muted-foreground">
                                        These employees can still be imported.
                                        The listed fields will be left blank.
                                    </p>
                                </div>
                                <div className="max-h-60 overflow-auto">
                                    <table className="w-full text-left text-sm">
                                        <thead>
                                            <tr>
                                                <th className="p-2">Row</th>
                                                <th className="p-2">
                                                    Employee Number
                                                </th>
                                                <th className="p-2">Name</th>
                                                <th className="p-2">
                                                    Column not saved
                                                </th>
                                                <th className="p-2">Reason</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            {preview.warnings.map((warning) => (
                                                <tr
                                                    key={`${warning.row}-${warning.column}`}
                                                    className="border-t"
                                                >
                                                    <td className="p-2">
                                                        {warning.row}
                                                    </td>
                                                    <td className="p-2">
                                                        {warning.number}
                                                    </td>
                                                    <td className="p-2">
                                                        {warning.name}
                                                    </td>
                                                    <td className="p-2">
                                                        {warning.column}
                                                    </td>
                                                    <td className="p-2">
                                                        {warning.reason}
                                                    </td>
                                                </tr>
                                            ))}
                                        </tbody>
                                    </table>
                                </div>
                            </section>
                        )}
                        <div className="flex flex-wrap items-start gap-3">
                            <Form {...confirm.form()} className="space-y-2">
                                {({ errors, processing }) => (
                                    <>
                                        <input
                                            type="hidden"
                                            name="token"
                                            value={preview.token}
                                        />
                                        <Button
                                            type="submit"
                                            disabled={
                                                processing ||
                                                preview.valid.length === 0
                                            }
                                        >
                                            {processing
                                                ? 'Importing...'
                                                : 'Import valid rows'}
                                        </Button>
                                        <InputError
                                            message={
                                                errors.file || errors.token
                                            }
                                        />
                                    </>
                                )}
                            </Form>
                            <Form {...discard.form()}>
                                {({ processing }) => (
                                    <>
                                        <input
                                            type="hidden"
                                            name="token"
                                            value={preview.token}
                                        />
                                        <Button
                                            type="submit"
                                            variant="outline"
                                            disabled={processing}
                                        >
                                            Discard preview
                                        </Button>
                                    </>
                                )}
                            </Form>
                        </div>
                    </section>
                )}
            </div>
        </>
    );
}

EmployeeProfileImport.layout = {
    breadcrumbs: [
        { title: 'Dashboard', href: dashboard() },
        { title: 'Employees', href: EmployeeController.index.url() },
        { title: 'Import profiles', href: '' },
    ],
};
