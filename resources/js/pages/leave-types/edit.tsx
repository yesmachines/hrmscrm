import { Head, setLayoutProps } from '@inertiajs/react';
import LeaveTypeController from '@/actions/App/Http/Controllers/Leave/LeaveTypeController';
import Heading from '@/components/heading';
import { dashboard } from '@/routes';
import LeaveTypeForm from './leave-type-form';
import type {
    ExclusionRuleOptions,
    LeaveTypeRecord,
    Option,
    OrganisationOption,
} from './types';

export default function LeaveTypesEdit({
    leaveType,
    genderOptions,
    religionOptions,
    organisations,
    exclusionRuleOptions,
}: {
    leaveType: LeaveTypeRecord;
    genderOptions: Option[];
    religionOptions: Option[];
    organisations: OrganisationOption[];
    exclusionRuleOptions: ExclusionRuleOptions;
}) {
    setLayoutProps({
        breadcrumbs: [
            { title: 'Dashboard', href: dashboard() },
            {
                title: 'Leave types',
                href: LeaveTypeController.index.url(),
            },
            {
                title: leaveType.leave_name,
                href: LeaveTypeController.show.url(leaveType.id),
            },
            {
                title: 'Edit',
                href: LeaveTypeController.edit.url(leaveType.id),
            },
        ],
    });

    return (
        <>
            <Head title={`Edit ${leaveType.leave_name}`} />

            <div className="mx-auto flex w-full max-w-full flex-1 flex-col gap-6 p-6 md:p-8 2xl:max-w-[1600px]">
                <Heading
                    title="Edit leave type"
                    description="Update leave type details and per-organisation policies"
                />

                <LeaveTypeForm
                    mode="edit"
                    leaveType={leaveType}
                    genderOptions={genderOptions}
                    religionOptions={religionOptions}
                    organisations={organisations}
                    exclusionRuleOptions={exclusionRuleOptions}
                    cancelHref={LeaveTypeController.show.url(leaveType.id)}
                    submitLabel="Update leave type"
                />
            </div>
        </>
    );
}
