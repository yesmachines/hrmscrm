import { Head, Link, useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { Textarea } from '@/components/ui/textarea';
import { dashboard } from '@/routes';

type Option = { id: number; name: string; code: string | null };

type Props = {
    deductionTypes: Option[];
    employees: Option[];
    deduction?: {
        id: number;
        deduction_type_id: number;
        employee_id: number;
        total_amount: string;
        currency: string;
        paid_back: 'installment' | 'one_time';
        deduction_start: string | null;
        through_months: number | null;
        installment_amount: string;
        remark: string | null;
        status: 'pending' | 'active' | 'completed' | 'cancelled';
    } | null;
};

export default function DeductionsCreate({ deductionTypes, employees, deduction = null }: Props) {
    const { data, setData, post, put, processing, errors } = useForm({
        deduction_type_id: deduction ? String(deduction.deduction_type_id) : '',
        employee_id: deduction ? String(deduction.employee_id) : '',
        total_amount: deduction?.total_amount ?? '',
        currency: deduction?.currency ?? 'AED',
        paid_back: deduction?.paid_back ?? 'installment',
        deduction_start: deduction?.deduction_start ?? '',
        through_months: deduction?.through_months ? String(deduction.through_months) : '',
        installment_amount: deduction?.installment_amount ?? '',
        remark: deduction?.remark ?? '',
        status: deduction?.status ?? 'pending',
    });

    const submit = (event: FormEvent) => {
        event.preventDefault();
        if (deduction) {
            put(`/deductions/${deduction.id}`);
        } else {
            post('/deductions');
        }
    };

    return (
        <>
            <Head title={deduction ? 'Edit deduction' : 'Add deduction'} />
            <div className="mx-auto flex w-full max-w-full flex-1 flex-col gap-6 p-6 md:p-8 2xl:max-w-[1200px]">
                <Heading title={deduction ? 'Edit deduction' : 'Add deduction'} description={deduction ? 'Update deduction details' : 'Create a deduction for an employee'} />
                <form onSubmit={submit} className="grid gap-5 rounded-xl border p-6 md:grid-cols-2">
                    <div>
                        <Label>Deduction type</Label>
                        <Select value={data.deduction_type_id} onValueChange={(value) => setData('deduction_type_id', value)}>
                            <SelectTrigger><SelectValue placeholder="Select type" /></SelectTrigger>
                            <SelectContent>
                                {deductionTypes.map((type) => (
                                    <SelectItem key={type.id} value={String(type.id)}>{type.name} ({type.code})</SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                        <InputError message={errors.deduction_type_id} />
                    </div>
                    <div>
                        <Label>Employee</Label>
                        <Select value={data.employee_id} onValueChange={(value) => setData('employee_id', value)}>
                            <SelectTrigger><SelectValue placeholder="Select employee" /></SelectTrigger>
                            <SelectContent>
                                {employees.map((employee) => (
                                    <SelectItem key={employee.id} value={String(employee.id)}>{employee.name} ({employee.code})</SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                        <InputError message={errors.employee_id} />
                    </div>
                    <div>
                        <Label htmlFor="total_amount">Total amount</Label>
                        <Input id="total_amount" value={data.total_amount} onChange={(event) => setData('total_amount', event.target.value)} />
                        <InputError message={errors.total_amount} />
                    </div>
                    <div>
                        <Label htmlFor="currency">Currency</Label>
                        <Input id="currency" value={data.currency} maxLength={3} onChange={(event) => setData('currency', event.target.value.toUpperCase())} />
                        <InputError message={errors.currency} />
                    </div>
                    <div>
                        <Label>Payment type</Label>
                        <Select value={data.paid_back} onValueChange={(value) => setData('paid_back', value)}>
                            <SelectTrigger><SelectValue /></SelectTrigger>
                            <SelectContent>
                                <SelectItem value="installment">Installment</SelectItem>
                                <SelectItem value="one_time">One time</SelectItem>
                            </SelectContent>
                        </Select>
                        <InputError message={errors.paid_back} />
                    </div>
                    {data.paid_back === 'installment' && (
                        <>
                            <div>
                                <Label htmlFor="deduction_start">Deduction start</Label>
                                <Input id="deduction_start" type="date" value={data.deduction_start} onChange={(event) => setData('deduction_start', event.target.value)} />
                                <InputError message={errors.deduction_start} />
                            </div>
                            <div>
                                <Label htmlFor="through_months">Through months</Label>
                                <Input id="through_months" type="number" value={data.through_months} onChange={(event) => setData('through_months', event.target.value)} />
                                <InputError message={errors.through_months} />
                            </div>
                            <div>
                                <Label htmlFor="installment_amount">Installment amount</Label>
                                <Input id="installment_amount" value={data.installment_amount} onChange={(event) => setData('installment_amount', event.target.value)} />
                                <InputError message={errors.installment_amount} />
                            </div>
                        </>
                    )}
                    <div>
                        <Label>Status</Label>
                        <Select value={data.status} onValueChange={(value) => setData('status', value)}>
                            <SelectTrigger><SelectValue /></SelectTrigger>
                            <SelectContent>
                                <SelectItem value="pending">Pending</SelectItem>
                                <SelectItem value="active">Active</SelectItem>
                                <SelectItem value="completed">Completed</SelectItem>
                                <SelectItem value="cancelled">Cancelled</SelectItem>
                            </SelectContent>
                        </Select>
                        <InputError message={errors.status} />
                    </div>
                    <div className="md:col-span-2">
                        <Label htmlFor="remark">Remark</Label>
                        <Textarea id="remark" value={data.remark} onChange={(event) => setData('remark', event.target.value)} />
                        <InputError message={errors.remark} />
                    </div>
                    <div className="flex gap-3 md:col-span-2">
                        <Button type="submit" disabled={processing}>{deduction ? 'Update deduction' : 'Save deduction'}</Button>
                        <Button type="button" variant="outline" asChild><Link href="/deductions">Cancel</Link></Button>
                    </div>
                </form>
            </div>
        </>
    );
}

DeductionsCreate.layout = {
    breadcrumbs: [
        { title: 'Dashboard', href: dashboard() },
        { title: 'Deductions', href: '/deductions' },
        { title: 'Add', href: '/deductions/create' },
    ],
};
