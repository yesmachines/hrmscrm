import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { useState } from 'react';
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

type Option = { id: number; name: string; code: string | null };
type Deduction = {
    id: number;
    deduction_type: string | null;
    total_amount: number;
    remaining_amount: number;
    apply_amount: number;
    currency: string;
    paid_back: 'installment' | 'one_time';
    installment_amount: number;
    status: 'pending' | 'active';
};
type Source = { id: number; label: string; amount: number; currency: string };

type Props = {
    employeeOptions: Option[];
    selectedEmployeeId: number | null;
    deductions: Deduction[];
    totalDeductionAmount: number;
    outstandingDeductionAmount: number;
    sources: { reward: Source[]; benefits: Source[]; salary: Source[] };
    sourceTotals: { reward: number; benefits: number; salary: number };
};

export default function DeductionsApply({
    employeeOptions,
    selectedEmployeeId,
    deductions,
    totalDeductionAmount,
    outstandingDeductionAmount,
    sources,
    sourceTotals,
}: Props) {
    const [sourceType, setSourceType] = useState<'reward' | 'benefits' | 'salary'>('salary');
    const [selectedSourceIds, setSelectedSourceIds] = useState<number[]>([]);
    const [amounts, setAmounts] = useState<Record<number, string>>({});
    const [selectedDeductionIds, setSelectedDeductionIds] = useState<number[]>([]);
    const pageErrors = usePage().props.errors as Record<string, string>;
    const { data, setData, transform, post, processing, errors } = useForm({
        employee_id: selectedEmployeeId ? String(selectedEmployeeId) : '',
        source_type: sourceType,
        source_ids: [] as number[],
        applications: [] as { deduction_id: number; amount: string }[],
        remark: '',
    });

    const sourceRows = sources[sourceType];
    const defaultAmount = (deduction: Deduction) =>
        String(deduction.apply_amount);

    const submit = () => {
        const applications = deductions
            .filter((deduction) => selectedDeductionIds.includes(deduction.id))
            .map((deduction) => ({
                deduction_id: deduction.id,
                amount: amounts[deduction.id] ?? defaultAmount(deduction),
            }))
            .filter((application) => Number(application.amount) > 0);
        transform((formData) => ({
            ...formData,
            employee_id: String(selectedEmployeeId ?? ''),
            source_type: sourceType,
            source_ids: sourceRows
                .filter((source) => selectedSourceIds.includes(source.id))
                .map((source) => source.id),
            applications,
        }));
        post('/deductions/apply');
    };

    return (
        <>
            <Head title="Apply deductions" />
            <div className="mx-auto flex w-full max-w-full flex-1 flex-col gap-6 p-6 md:p-8 2xl:max-w-[1500px]">
                <Heading title="Apply deductions" description="Apply pending or active deductions against rewards, benefits, or salary" />
                <div className="flex flex-wrap gap-3">
                    <Select value={selectedEmployeeId ? String(selectedEmployeeId) : ''} onValueChange={(value) => router.get('/deductions/apply', { employee_id: value })}>
                        <SelectTrigger className="w-80"><SelectValue placeholder="Select employee" /></SelectTrigger>
                        <SelectContent>
                            {employeeOptions.map((employee) => (
                                <SelectItem key={employee.id} value={String(employee.id)}>{employee.name} ({employee.code})</SelectItem>
                            ))}
                        </SelectContent>
                    </Select>
                    <Button variant="outline" asChild><Link href="/deductions">Back to deductions</Link></Button>
                </div>

                {selectedEmployeeId && (
                    <>
                        <div className="grid gap-4 md:grid-cols-3">
                            <div className="rounded-xl border p-4"><div className="text-sm text-muted-foreground">Active + pending total</div><div className="text-2xl font-semibold">{totalDeductionAmount.toFixed(2)}</div></div>
                            <div className="rounded-xl border p-4"><div className="text-sm text-muted-foreground">Outstanding deduction</div><div className="text-2xl font-semibold">{outstandingDeductionAmount.toFixed(2)}</div></div>
                            <div className="rounded-xl border p-4"><div className="text-sm text-muted-foreground">{sourceType === 'reward' ? 'Approved reward total' : sourceType === 'benefits' ? 'Approved benefit total' : 'Active salary total'}</div><div className="text-2xl font-semibold">{sourceTotals[sourceType].toFixed(2)}</div></div>
                        </div>

                        <div className="flex gap-2">
                            {(['salary', 'reward', 'benefits'] as const).map((type) => (
                                <Button key={type} variant={sourceType === type ? 'default' : 'outline'} onClick={() => { setSourceType(type); setSelectedSourceIds([]); }}>
                                    {type === 'reward' ? 'Rewards' : type === 'benefits' ? 'Benefits' : 'Salary'}
                                </Button>
                            ))}
                        </div>

                        <div>
                            <Label>Select {sourceType === 'reward' ? 'rewards' : sourceType === 'benefits' ? 'benefits' : 'salary records'}</Label>
                            <div className="grid gap-2 md:grid-cols-2">
                                {sourceRows.map((source) => (
                                    <label key={source.id} className="flex items-center gap-3 rounded-lg border p-3">
                                        <input
                                            type="checkbox"
                                            checked={selectedSourceIds.includes(source.id)}
                                            onChange={(event) => setSelectedSourceIds(event.target.checked
                                                ? [...selectedSourceIds, source.id]
                                                : selectedSourceIds.filter((id) => id !== source.id))}
                                        />
                                        <span>{source.label} — {source.currency} {source.amount.toFixed(2)}</span>
                                    </label>
                                ))}
                                {sourceRows.length === 0 && <div className="text-sm text-muted-foreground">No available sources.</div>}
                            </div>
                        </div>

                        <div className="overflow-x-auto rounded-xl border">
                            <table className="w-full text-sm">
                                <thead className="bg-muted/50"><tr><th className="px-4 py-3 text-left">Select</th><th className="px-4 py-3 text-left">Deduction</th><th className="px-4 py-3 text-left">Status</th><th className="px-4 py-3 text-left">Remaining</th><th className="px-4 py-3 text-left">Apply amount</th></tr></thead>
                                <tbody>
                                    {deductions.map((deduction) => (
                                        <tr key={deduction.id} className="border-t">
                                            <td className="px-4 py-3"><input type="checkbox" checked={selectedDeductionIds.includes(deduction.id)} onChange={(event) => setSelectedDeductionIds(event.target.checked ? [...selectedDeductionIds, deduction.id] : selectedDeductionIds.filter((id) => id !== deduction.id))} /></td>
                                            <td className="px-4 py-3">{deduction.deduction_type ?? 'Deduction'}<div className="text-xs text-muted-foreground">{deduction.currency} {deduction.total_amount.toFixed(2)}</div></td>
                                            <td className="px-4 py-3 capitalize">{deduction.status}</td>
                                            <td className="px-4 py-3">{deduction.currency} {deduction.remaining_amount.toFixed(2)}</td>
                                            <td className="px-4 py-3"><Input type="number" step="0.01" value={amounts[deduction.id] ?? defaultAmount(deduction)} onChange={(event) => setAmounts({ ...amounts, [deduction.id]: event.target.value })} /></td>
                                        </tr>
                                    ))}
                                    {deductions.length === 0 && <tr><td colSpan={5} className="px-4 py-10 text-center text-muted-foreground">No pending or active deductions.</td></tr>}
                                </tbody>
                            </table>
                        </div>
                        {Object.entries(pageErrors).length > 0 && (
                            <div className="rounded-lg border border-destructive/30 bg-destructive/5 p-3 text-sm text-destructive">
                                {Object.entries(pageErrors).map(([key, message]) => (
                                    <div key={key}>{message}</div>
                                ))}
                            </div>
                        )}

                        <div>
                            <Label>Remark</Label>
                            <Input value={data.remark} onChange={(event) => setData('remark', event.target.value)} />
                            <InputError message={errors.remark} />
                        </div>
                        <Button disabled={processing || selectedSourceIds.length === 0 || selectedDeductionIds.length === 0} onClick={submit}>Apply deductions</Button>
                    </>
                )}
            </div>
        </>
    );
}
