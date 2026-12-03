import { Form, Head, Link, setLayoutProps } from '@inertiajs/react';
import Heading from '@/components/heading';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { dashboard } from '@/routes';
import BenefitTypeFormFields from './form-fields';

type OrganisationOption = {
    id: number;
    name: string;
};

type BenefitType = {
    id: number;
    organisation_id: number;
    name: string;
    code: string;
    applies_to: string;
    claim_count: number;
    minimum_service_year: number;
    marital_status: string;
    allowed_relationships: string[];
    allowed_documents: string[];
    status: number;
    claim_form_url: string | null;
};

export default function BenefitTypesEdit({
    benefitType,
    organisations,
}: {
    benefitType: BenefitType;
    organisations: OrganisationOption[];
}) {
    setLayoutProps({
        breadcrumbs: [
            { title: 'Dashboard', href: dashboard() },
            { title: 'Benefit types', href: '/benefit-types' },
            { title: benefitType.name, href: `/benefit-types/${benefitType.id}/edit` },
            { title: 'Edit' },
        ],
    });

    return (
        <>
            <Head title={`Edit ${benefitType.name}`} />

            <div className="mx-auto flex w-full max-w-full 2xl:max-w-[1600px] flex-1 flex-col gap-6 p-6 md:p-8">
                <Heading
                    title="Edit benefit type"
                    description="Update eligibility, required documents, or the claim form"
                />

                <Form
                    action={`/benefit-types/${benefitType.id}`}
                    method="post"
                    className="space-y-6"
                >
                    {({ processing, errors }) => (
                        <>
                            <input type="hidden" name="_method" value="put" />
                            <BenefitTypeFormFields
                                errors={errors}
                                defaults={benefitType}
                                organisations={organisations}
                            />

                            <div className="flex items-center justify-end gap-3">
                                <Button type="submit" disabled={processing}>
                                    {processing && <Spinner />}
                                    Update benefit type
                                </Button>
                                <Button variant="outline" asChild>
                                    <Link href="/benefit-types">Cancel</Link>
                                </Button>
                            </div>
                        </>
                    )}
                </Form>
            </div>
        </>
    );
}
