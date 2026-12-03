import { Form, Head, Link } from '@inertiajs/react';
import Heading from '@/components/heading';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { dashboard } from '@/routes';
import BenefitTypeFormFields from './form-fields';

type OrganisationOption = {
    id: number;
    name: string;
};

export default function BenefitTypesCreate({
    organisations,
}: {
    organisations: OrganisationOption[];
}) {
    return (
        <>
            <Head title="Add benefit type" />

            <div className="mx-auto flex w-full max-w-full 2xl:max-w-[1600px] flex-1 flex-col gap-6 p-6 md:p-8">
                <Heading
                    title="Add benefit type"
                    description="Configure a benefit employees can claim"
                />

                <Form action="/benefit-types" method="post" className="space-y-6">
                    {({ processing, errors }) => (
                        <>
                            <BenefitTypeFormFields
                                errors={errors}
                                organisations={organisations}
                            />

                            <div className="flex items-center justify-end gap-3">
                                <Button type="submit" disabled={processing}>
                                    {processing && <Spinner />}
                                    Save benefit type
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

BenefitTypesCreate.layout = {
    breadcrumbs: [
        { title: 'Dashboard', href: dashboard() },
        { title: 'Benefit types', href: '/benefit-types' },
        { title: 'Add' },
    ],
};
