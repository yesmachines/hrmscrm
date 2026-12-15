import { Head, Link, router, useForm } from '@inertiajs/react';
import { useMemo } from 'react';
import type { FormEvent } from 'react';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { Textarea } from '@/components/ui/textarea';
import { dashboard } from '@/routes';

type EmployeeOption = {
    id: number;
    name: string;
    code: string | null;
};

type BenefitTypeOption = {
    id: number;
    name: string;
    code: string;
    applies_to: 'employee' | 'dependent';
    allowed_relationships: string[];
    allowed_documents: string[];
    claim_form_url: string | null;
};

type BenefitDocumentInput = {
    name: string;
    file: File | null;
};

type BenefitRequestFormData = {
    employee_id: string;
    benefit_type_id: string;
    relationship: string;
    description: string;
    documents: BenefitDocumentInput[];
};

type Props = {
    employees: EmployeeOption[];
    selectedEmployeeId: number | null;
    benefitTypes: BenefitTypeOption[];
};

const fieldClass =
    'h-10 w-full rounded-lg border border-input bg-white px-3 text-sm shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/30';

export default function BenefitRequestCreate({
    employees,
    selectedEmployeeId,
    benefitTypes,
}: Props) {
    const {
        data,
        setData,
        post,
        processing,
        errors,
        clearErrors,
    } = useForm<BenefitRequestFormData>({
        employee_id: selectedEmployeeId ? String(selectedEmployeeId) : '',
        benefit_type_id: '',
        relationship: '',
        description: '',
        documents: [],
    });

    const selectedBenefit = useMemo(
        () =>
            benefitTypes.find(
                (benefitType) => String(benefitType.id) === data.benefit_type_id,
            ),
        [benefitTypes, data.benefit_type_id],
    );

    const selectEmployee = (employeeId: string) => {
        setData((currentData) => ({
            ...currentData,
            employee_id: employeeId,
            benefit_type_id: '',
            relationship: '',
            documents: [],
        }));
        clearErrors();
        router.get(
            '/benefit-requests/create',
            employeeId ? { employee_id: employeeId } : {},
            { preserveState: true, preserveScroll: true, replace: true },
        );
    };

    const selectBenefitType = (benefitTypeId: string) => {
        const benefitType = benefitTypes.find(
            (option) => String(option.id) === benefitTypeId,
        );

        setData((currentData) => ({
            ...currentData,
            benefit_type_id: benefitTypeId,
            relationship: '',
            documents:
                benefitType?.allowed_documents.map((name) => ({
                    name,
                    file: null,
                })) ?? [],
        }));
        clearErrors();
    };

    const setDocumentFile = (index: number, file: File | null) => {
        setData(
            'documents',
            data.documents.map((document, documentIndex) =>
                documentIndex === index ? { ...document, file } : document,
            ),
        );
    };

    const documentFileError = (index: number) =>
        Object.entries(errors).find(
            ([key]) => key === `documents.${index}.file`,
        )?.[1];

    const submit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        post('/benefit-requests', { forceFormData: true });
    };

    return (
        <>
            <Head title="Apply for employee benefit" />

            <div className="mx-auto flex w-full max-w-full 2xl:max-w-[1200px] flex-1 flex-col gap-6 p-6 md:p-8">
                <Heading
                    title="Apply for an employee benefit"
                    description="Submit a claim on behalf of an eligible employee. The request will be sent for normal HR review."
                />

                <form
                    onSubmit={submit}
                    className="space-y-6 rounded-2xl border border-border bg-white p-5 shadow-sm"
                >
                    <div className="grid gap-4 sm:grid-cols-2">
                        <div className="grid gap-2">
                            <Label htmlFor="employee_id">
                                Employee <span className="text-destructive" aria-hidden="true">*</span>
                            </Label>
                            <select
                                id="employee_id"
                                name="employee_id"
                                value={data.employee_id}
                                required
                                onChange={(event) =>
                                    selectEmployee(event.target.value)
                                }
                                className={fieldClass}
                            >
                                <option value="">Select an employee</option>
                                {employees.map((employee) => (
                                    <option
                                        key={employee.id}
                                        value={employee.id}
                                    >
                                        {employee.name} (
                                        {employee.code ?? 'No employee code'})
                                    </option>
                                ))}
                            </select>
                            <InputError message={errors.employee_id} />
                        </div>

                        <div className="grid gap-2">
                            <Label htmlFor="benefit_type_id">
                                Benefit type <span className="text-destructive" aria-hidden="true">*</span>
                            </Label>
                            <select
                                id="benefit_type_id"
                                name="benefit_type_id"
                                value={data.benefit_type_id}
                                required
                                disabled={
                                    !data.employee_id ||
                                    benefitTypes.length === 0
                                }
                                onChange={(event) =>
                                    selectBenefitType(event.target.value)
                                }
                                className={fieldClass}
                            >
                                <option value="">
                                    {data.employee_id
                                        ? 'Select an eligible benefit'
                                        : 'Select an employee first'}
                                </option>
                                {benefitTypes.map((benefitType) => (
                                    <option
                                        key={benefitType.id}
                                        value={benefitType.id}
                                    >
                                        {benefitType.name} ({benefitType.code})
                                    </option>
                                ))}
                            </select>
                            <InputError message={errors.benefit_type_id} />
                            {data.employee_id &&
                                benefitTypes.length === 0 && (
                                    <p className="text-sm text-muted-foreground">
                                        This employee has no currently eligible
                                        benefits.
                                    </p>
                                )}
                        </div>

                        {selectedBenefit?.applies_to === 'dependent' && (
                            <div className="grid gap-2">
                                <Label htmlFor="relationship">
                                    Relationship <span className="text-destructive" aria-hidden="true">*</span>
                                </Label>
                                <select
                                    id="relationship"
                                    name="relationship"
                                    value={data.relationship}
                                    required
                                    onChange={(event) =>
                                        setData(
                                            'relationship',
                                            event.target.value,
                                        )
                                    }
                                    className={fieldClass}
                                >
                                    <option value="">
                                        Select a relationship
                                    </option>
                                    {selectedBenefit.allowed_relationships.map(
                                        (relationship) => (
                                            <option
                                                key={relationship}
                                                value={relationship}
                                            >
                                                {relationship
                                                    .charAt(0)
                                                    .toUpperCase() +
                                                    relationship.slice(1)}
                                            </option>
                                        ),
                                    )}
                                </select>
                                <InputError message={errors.relationship} />
                            </div>
                        )}

                        <div className="grid gap-2 sm:col-span-2">
                            <Label htmlFor="description">
                                Description <span className="text-destructive" aria-hidden="true">*</span>
                            </Label>
                            <Textarea
                                id="description"
                                name="description"
                                value={data.description}
                                required
                                rows={4}
                                onChange={(event) =>
                                    setData('description', event.target.value)
                                }
                                placeholder="Describe the employee's benefit claim"
                            />
                            <InputError message={errors.description} />
                        </div>
                    </div>

                    {selectedBenefit?.claim_form_url && (
                        <a
                            href={selectedBenefit.claim_form_url}
                            className="text-sm font-medium text-primary hover:underline"
                        >
                            Download the current claim form
                        </a>
                    )}

                    {selectedBenefit && (
                        <section className="space-y-4 rounded-xl border border-border p-4">
                            <div>
                                <h2 className="text-sm font-semibold">
                                    Required documents
                                </h2>
                                <p className="mt-1 text-xs text-muted-foreground">
                                    Upload each configured document as a PDF,
                                    JPG, JPEG, or PNG (maximum 10 MB per file).
                                </p>
                            </div>

                            <div className="grid gap-4 sm:grid-cols-2">
                                {data.documents.map((document, index) => (
                                    <div
                                        key={document.name}
                                        className="grid gap-2"
                                    >
                                        <Label htmlFor={`document-${index}`}>
                                            {document.name}{' '}
                                            <span className="text-destructive" aria-hidden="true">*</span>
                                        </Label>
                                        <Input
                                            id={`document-${index}`}
                                            type="file"
                                            accept=".pdf,.jpg,.jpeg,.png"
                                            required
                                            onChange={(event) =>
                                                setDocumentFile(
                                                    index,
                                                    event.target.files?.[0] ??
                                                        null,
                                                )
                                            }
                                            className="h-auto cursor-pointer py-2 file:mr-3 file:rounded-md file:border-0 file:bg-muted file:px-3 file:py-1.5 file:text-sm file:font-medium"
                                        />
                                        <InputError
                                            message={documentFileError(index)}
                                        />
                                    </div>
                                ))}
                            </div>
                            <InputError message={errors.documents} />
                        </section>
                    )}

                    <div className="flex items-center justify-end gap-3">
                        <Button
                            type="submit"
                            disabled={processing || !selectedBenefit}
                        >
                            {processing && <Spinner />}
                            Submit benefit request
                        </Button>
                        <Button variant="outline" asChild>
                            <Link href="/benefit-requests">Cancel</Link>
                        </Button>
                    </div>
                </form>
            </div>
        </>
    );
}

BenefitRequestCreate.layout = {
    breadcrumbs: [
        { title: 'Dashboard', href: dashboard() },
        { title: 'Benefit requests', href: '/benefit-requests' },
        { title: 'Apply on behalf' },
    ],
};
