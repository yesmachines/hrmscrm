import { Head, Link, router } from '@inertiajs/react';
import { Pencil, Plus, Trash2 } from 'lucide-react';
import { useState } from 'react';
import Heading from '@/components/heading';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { dashboard } from '@/routes';

type DeductionRow = {
    id: number;
    deduction_type: string | null;
    deduction_type_code: string | null;
    employee_name: string | null;
    employee_code: string | null;
    total_amount: string;
    currency: string;
    paid_back: 'installment' | 'one_time';
    deduction_start: string | null;
    through_months: number | null;
    installment_amount: string;
    status: 'pending' | 'active' | 'completed' | 'cancelled';
    remark: string | null;
};

type Props = {
    deductions: {
        data: DeductionRow[];
        links: { url: string | null; label: string; active: boolean }[];
    };
    filters: {
        search: string;
        status: string;
        per_page: number;
    };
};

export default function DeductionsIndex({ deductions, filters }: Props) {
    const [search, setSearch] = useState(filters.search);
    const [status, setStatus] = useState(filters.status);

    const applyFilters = () => {
        router.get(
            '/deductions',
            { search, status, per_page: filters.per_page },
            { preserveState: true, preserveScroll: true, replace: true },
        );
    };

    return (
        <>
            <Head title="Deductions" />
            <div className="mx-auto flex w-full max-w-full flex-1 flex-col gap-6 p-6 md:p-8 2xl:max-w-[1600px]">
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <Heading
                        title="Deductions"
                        description="View and manage employee deductions"
                    />
                    <Button asChild>
                        <Link href="/deductions/create" prefetch>
                            <Plus className="size-4" />
                            Add deduction
                        </Link>
                    </Button>
                    <Button variant="outline" asChild>
                        <Link href="/deductions/apply" prefetch>
                            Apply deductions
                        </Link>
                    </Button>
                </div>

                <div className="flex flex-wrap gap-3">
                    <Input
                        value={search}
                        onChange={(event) => setSearch(event.target.value)}
                        onKeyDown={(event) => {
                            if (event.key === 'Enter') applyFilters();
                        }}
                        placeholder="Search deductions..."
                        className="max-w-sm"
                    />
                    <Select value={status || 'all'} onValueChange={(value) => setStatus(value === 'all' ? '' : value)}>
                        <SelectTrigger className="w-44">
                            <SelectValue placeholder="All statuses" />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value="all">All statuses</SelectItem>
                            <SelectItem value="pending">Pending</SelectItem>
                            <SelectItem value="active">Active</SelectItem>
                            <SelectItem value="completed">Completed</SelectItem>
                            <SelectItem value="cancelled">Cancelled</SelectItem>
                        </SelectContent>
                    </Select>
                    <Button variant="outline" onClick={applyFilters}>Apply</Button>
                </div>

                <div className="overflow-x-auto rounded-xl border">
                    <table className="w-full text-sm">
                        <thead className="bg-muted/50">
                            <tr>
                                <th className="px-4 py-3 text-left">Employee</th>
                                <th className="px-4 py-3 text-left">Type</th>
                                <th className="px-4 py-3 text-left">Amount</th>
                                <th className="px-4 py-3 text-left">Payment</th>
                                <th className="px-4 py-3 text-left">EMI</th>
                                <th className="px-4 py-3 text-left">Status</th>
                                <th className="px-4 py-3 text-right">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            {deductions.data.map((deduction) => (
                                <tr key={deduction.id} className="border-t">
                                    <td className="px-4 py-3">
                                        {deduction.employee_name ?? 'Employee'}
                                        <div className="text-xs text-muted-foreground">{deduction.employee_code}</div>
                                    </td>
                                    <td className="px-4 py-3">
                                        {deduction.deduction_type ?? '—'}
                                        <div className="text-xs text-muted-foreground">{deduction.deduction_type_code}</div>
                                    </td>
                                    <td className="px-4 py-3">{deduction.currency} {deduction.total_amount}</td>
                                    <td className="px-4 py-3">
                                        {deduction.paid_back === 'one_time' ? 'One time' : `Installment: ${deduction.installment_amount} / month`}
                                    </td>
                                    <td className="px-4 py-3">
                                        <div>{deduction.deduction_start ? `Start: ${deduction.deduction_start}` : '—'}</div>
                                        <div>
                                            {deduction.through_months && deduction.through_months > 0
                                                ? `Months: ${deduction.through_months}`
                                                : '—'}
                                        </div>
                                    </td>
                                    <td className="px-4 py-3 capitalize">{deduction.status}</td>
                                    <td className="px-4 py-3">
                                        <div className="flex justify-end gap-2">
                                            <Button variant="outline" size="sm" asChild>
                                                <Link href={`/deductions/${deduction.id}/edit`}>
                                                    <Pencil className="size-4" />
                                                    
                                                </Link>
                                            </Button>
                                            <Button
                                                variant="destructive"
                                                size="sm"
                                                onClick={() => {
                                                    if (confirm('Delete this deduction and its recovery/history records?')) {
                                                        router.delete(`/deductions/${deduction.id}`);
                                                    }
                                                }}
                                            >
                                                <Trash2 className="size-4" />
                                                
                                            </Button>
                                        </div>
                                    </td>
                                </tr>
                            ))}
                            {deductions.data.length === 0 && (
                                <tr><td colSpan={7} className="px-4 py-10 text-center text-muted-foreground">No deductions found.</td></tr>
                            )}
                        </tbody>
                    </table>
                </div>

                <div className="flex flex-wrap gap-2">
                    {deductions.links.map((link, index) => (
                        <Button
                            key={`${link.label}-${index}`}
                            variant={link.active ? 'default' : 'outline'}
                            size="sm"
                            disabled={!link.url}
                            onClick={() => link.url && router.get(link.url)}
                        >
                            <span dangerouslySetInnerHTML={{ __html: link.label }} />
                        </Button>
                    ))}
                </div>
            </div>
        </>
    );
}

DeductionsIndex.layout = {
    breadcrumbs: [
        { title: 'Dashboard', href: dashboard() },
        { title: 'Deductions', href: '/deductions' },
    ],
};
