import { Head } from '@inertiajs/react';
import LeaveTypeController from '@/actions/App/Http/Controllers/Leave/LeaveTypeController';
import Heading from '@/components/heading';
import { dashboard } from '@/routes';
import LeaveTypeForm from './leave-type-form';
import type { ExclusionRuleOptions, Option, OrganisationOption } from './types';

export default function LeaveTypesCreate({
    genderOptions,
    religionOptions,
    organisations,
    exclusionRuleOptions,
}: {
    genderOptions: Option[];
    religionOptions: Option[];
    organisations: OrganisationOption[];
    exclusionRuleOptions: ExclusionRuleOptions;
}) {
    return (
        <>
            <Head title="Add leave type" />

            <div className="mx-auto flex w-full max-w-full flex-1 flex-col gap-6 p-6 md:p-8 2xl:max-w-[1600px]">
                <Heading
                    title="Add leave type"
                    description="Create a new leave type and configure its policies per organisation"
                />

                <LeaveTypeForm
                    mode="create"
                    genderOptions={genderOptions}
                    religionOptions={religionOptions}
                    organisations={organisations}
                    exclusionRuleOptions={exclusionRuleOptions}
                    cancelHref={LeaveTypeController.index.url()}
                    submitLabel="Save leave type"
                />
            </div>
        </>
    );
}

LeaveTypesCreate.layout = {
    breadcrumbs: [
        { title: 'Dashboard', href: dashboard() },
        {
            title: 'Leave types',
            href: LeaveTypeController.index.url(),
        },
        { title: 'Add', href: LeaveTypeController.create.url() },
    ],
};
