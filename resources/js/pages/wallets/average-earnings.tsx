import { useState } from 'react';
import { Head, Link, router } from '@inertiajs/react';
import {
    Award,
    Briefcase,
    Calendar,
    DollarSign,
    Search,
    TrendingUp,
    Users,
    Wallet,
} from 'lucide-react';
import Heading from '@/components/heading';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { dashboard } from '@/routes';

interface WalletEmployeeRecord {
    employee_id: number;
    emp_num: string;
    name: string;
    designation?: string | null;
    currency: string;
    cutoff_month: string;
    cutoff_label: string;
    completed_months: number;
    salary_total: number;
    latest_net_salary: number;
    rewards_total: number;
    rewards_count: number;
    benefits_total: number;
    benefits_count: number;
    combined_total: number;
    combined_total_with_benefits: number;
    average_per_month: number;
    average_per_month_with_benefits: number;
}

interface Props {
    records: {
        data: WalletEmployeeRecord[];
        current_page: number;
        last_page: number;
        total: number;
        per_page: number;
        links: Array<{ url: string | null; label: string; active: boolean }>;
    };
    cutoffMonth: string;
    cutoffLabel: string;
    completedMonths: number;
    organisations: Array<{ id: number; org_name: string }>;
    filters: {
        search: string;
        organisation_id: string;
    };
}

export default function WalletsAverageEarnings({
    records,
    cutoffLabel,
    completedMonths,
    organisations,
    filters,
}: Props) {
    const [search, setSearch] = useState(filters.search || '');
    const [organisationId, setOrganisationId] = useState(filters.organisation_id || 'all');

    const applyFilters = (nextSearch = search, nextOrg = organisationId) => {
        router.get(
            '/wallets/average-earnings',
            {
                search: nextSearch || undefined,
                organisation_id: nextOrg !== 'all' ? nextOrg : undefined,
            },
            { preserveState: true, preserveScroll: true },
        );
    };

    const formatMoney = (amount: number, currency = 'AED') => {
        return `${currency} ${amount.toLocaleString('en-US', {
            minimumFractionDigits: 2,
            maximumFractionDigits: 2,
        })}`;
    };

    const pageCombinedTotal = records.data.reduce((sum, r) => sum + r.combined_total, 0);
    const pageAvg = records.data.length > 0
        ? records.data.reduce((sum, r) => sum + r.average_per_month, 0) / records.data.length
        : 0;
    const pageAvgWithBenefits = records.data.length > 0
        ? records.data.reduce((sum, r) => sum + r.average_per_month_with_benefits, 0) / records.data.length
        : 0;

    return (
        <>
            <Head title="Wallets - Net Average Earnings" />

            <div className="mx-auto flex w-full max-w-full 2xl:max-w-[1600px] flex-1 flex-col gap-6 p-6 md:p-8">
                <div className="flex flex-col sm:flex-row items-start sm:items-center justify-between gap-4">
                    <div>
                        <Heading
                            title="Net Average Earning per Month"
                            description={`Per-employee monthly average of Paid & Approved Salary and Rewards (${cutoffLabel})`}
                        />
                    </div>
                    <Badge variant="outline" className="gap-1.5 px-3 py-1.5 text-sm border-primary/30 bg-primary/5 text-primary">
                        <Calendar className="size-4" />
                        {cutoffLabel} ({completedMonths} Completed Months)
                    </Badge>
                </div>

                {/* Summary Cards */}
                <div className="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-5">
                    <Card className="border-border/60 shadow-sm">
                        <CardHeader className="flex flex-row items-center justify-between pb-2">
                            <CardTitle className="text-sm font-medium text-muted-foreground">Active Employees</CardTitle>
                            <div className="rounded-xl bg-primary/10 p-2 text-primary">
                                <Users className="size-4" />
                            </div>
                        </CardHeader>
                        <CardContent>
                            <div className="text-2xl font-bold">{records.total}</div>
                            <p className="text-xs text-muted-foreground mt-1">Included in wallet calculation</p>
                        </CardContent>
                    </Card>

                    <Card className="border-border/60 shadow-sm">
                        <CardHeader className="flex flex-row items-center justify-between pb-2">
                            <CardTitle className="text-sm font-medium text-muted-foreground">Completed Months</CardTitle>
                            <div className="rounded-xl bg-blue-500/10 p-2 text-blue-600">
                                <Calendar className="size-4" />
                            </div>
                        </CardHeader>
                        <CardContent>
                            <div className="text-2xl font-bold">{completedMonths} Months</div>
                            <p className="text-xs text-muted-foreground mt-1">{cutoffLabel}</p>
                        </CardContent>
                    </Card>

                    <Card className="border-border/60 shadow-sm">
                        <CardHeader className="flex flex-row items-center justify-between pb-2">
                            <CardTitle className="text-sm font-medium text-muted-foreground">Page Combined Net</CardTitle>
                            <div className="rounded-xl bg-emerald-500/10 p-2 text-emerald-600">
                                <Wallet className="size-4" />
                            </div>
                        </CardHeader>
                        <CardContent>
                            <div className="text-2xl font-bold">{formatMoney(pageCombinedTotal)}</div>
                            <p className="text-xs text-muted-foreground mt-1">Salary + Rewards</p>
                        </CardContent>
                    </Card>

                    <Card className="border-border/60 shadow-sm">
                        <CardHeader className="flex flex-row items-center justify-between pb-2">
                            <CardTitle className="text-sm font-medium text-muted-foreground">Net Avg (Excl. Benefits)</CardTitle>
                            <div className="rounded-xl bg-amber-500/10 p-2 text-amber-600">
                                <TrendingUp className="size-4" />
                            </div>
                        </CardHeader>
                        <CardContent>
                            <div className="text-2xl font-bold">{formatMoney(pageAvg)}</div>
                            <p className="text-xs text-muted-foreground mt-1">Salary + Rewards / mo</p>
                        </CardContent>
                    </Card>

                    <Card className="border-border/60 shadow-sm">
                        <CardHeader className="flex flex-row items-center justify-between pb-2">
                            <CardTitle className="text-sm font-medium text-muted-foreground">Net Avg (With Benefits)</CardTitle>
                            <div className="rounded-xl bg-violet-500/10 p-2 text-violet-600">
                                <Briefcase className="size-4" />
                            </div>
                        </CardHeader>
                        <CardContent>
                            <div className="text-2xl font-bold">{formatMoney(pageAvgWithBenefits)}</div>
                            <p className="text-xs text-muted-foreground mt-1">Salary + Rewards + Benefits / mo</p>
                        </CardContent>
                    </Card>
                </div>

                {/* Filters */}
                <Card className="border-border/60 shadow-sm">
                    <CardContent className="pt-6">
                        <form
                            onSubmit={(e) => {
                                e.preventDefault();
                                applyFilters(search, organisationId);
                            }}
                            className="flex flex-col sm:flex-row gap-3"
                        >
                            <div className="relative flex-1">
                                <Search className="absolute left-3 top-1/2 -translate-y-1/2 size-4 text-muted-foreground" />
                                <Input
                                    value={search}
                                    onChange={(e) => setSearch(e.target.value)}
                                    placeholder="Search by employee name, code, or designation..."
                                    className="pl-9"
                                />
                            </div>
                            <Select
                                value={organisationId}
                                onValueChange={(val) => {
                                    setOrganisationId(val);
                                    applyFilters(search, val);
                                }}
                            >
                                <SelectTrigger className="w-full sm:w-64">
                                    <SelectValue placeholder="All Organisations" />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="all">All Organisations</SelectItem>
                                    {organisations.map((org) => (
                                        <SelectItem key={org.id} value={String(org.id)}>
                                            {org.org_name}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                            <Button type="submit">Filter</Button>
                        </form>
                    </CardContent>
                </Card>

                {/* Table */}
                <Card className="border-border/60 shadow-sm overflow-hidden">
                    <div className="overflow-x-auto">
                        <table className="w-full text-sm">
                            <thead className="bg-muted/50 border-b text-xs uppercase text-muted-foreground">
                                <tr>
                                    <th className="px-4 py-3 text-left font-medium">Employee</th>
                                    <th className="px-4 py-3 text-right font-medium">
                                        <span className="inline-flex items-center gap-1"><DollarSign className="size-3.5" />Salary</span>
                                    </th>
                                    <th className="px-4 py-3 text-right font-medium">
                                        <span className="inline-flex items-center gap-1"><Award className="size-3.5" />Rewards</span>
                                    </th>
                                    <th className="px-4 py-3 text-right font-medium">
                                        <span className="inline-flex items-center gap-1"><Briefcase className="size-3.5" />Benefits</span>
                                    </th>
                                    <th className="px-4 py-3 text-right font-medium">Combined Total</th>
                                    <th className="px-4 py-3 text-right font-medium">Net Avg (Excl. Benefits)</th>
                                    <th className="px-4 py-3 text-right font-medium">Net Avg (With Benefits)</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y">
                                {records.data.length === 0 ? (
                                    <tr>
                                        <td colSpan={7} className="px-4 py-10 text-center text-muted-foreground">
                                            No employees found matching your filters.
                                        </td>
                                    </tr>
                                ) : (
                                    records.data.map((row) => (
                                        <tr key={row.employee_id} className="hover:bg-muted/30 transition-colors">
                                            <td className="px-4 py-3">
                                                <div className="font-medium text-foreground">{row.name}</div>
                                                <div className="text-xs text-muted-foreground">
                                                    {row.emp_num}{row.designation ? ` • ${row.designation}` : ''}
                                                </div>
                                            </td>
                                            <td className="px-4 py-3 text-right tabular-nums">
                                                {formatMoney(row.salary_total, row.currency)}
                                            </td>
                                            <td className="px-4 py-3 text-right tabular-nums">
                                                <div>{formatMoney(row.rewards_total, row.currency)}</div>
                                                <div className="text-[11px] text-muted-foreground">{row.rewards_count} claims</div>
                                            </td>
                                            <td className="px-4 py-3 text-right tabular-nums">
                                                <div>{formatMoney(row.benefits_total, row.currency)}</div>
                                                <div className="text-[11px] text-muted-foreground">{row.benefits_count} claims</div>
                                            </td>
                                            <td className="px-4 py-3 text-right font-medium tabular-nums">
                                                {formatMoney(row.combined_total, row.currency)}
                                            </td>
                                            <td className="px-4 py-3 text-right tabular-nums">
                                                <Badge variant="secondary" className="font-semibold text-primary bg-primary/10">
                                                    {formatMoney(row.average_per_month, row.currency)} / mo
                                                </Badge>
                                            </td>
                                            <td className="px-4 py-3 text-right tabular-nums">
                                                <Badge variant="secondary" className="font-semibold text-violet-700 bg-violet-500/10">
                                                    {formatMoney(row.average_per_month_with_benefits, row.currency)} / mo
                                                </Badge>
                                            </td>
                                        </tr>
                                    ))
                                )}
                            </tbody>
                        </table>
                    </div>

                    {records.last_page > 1 && (
                        <div className="flex items-center justify-between border-t px-4 py-3 text-xs text-muted-foreground">
                            <span>
                                Page {records.current_page} of {records.last_page} ({records.total} employees)
                            </span>
                            <div className="flex gap-1.5">
                                {records.links.map((link, idx) =>
                                    link.url ? (
                                        <Link
                                            key={idx}
                                            href={link.url}
                                            preserveScroll
                                            className={`rounded-md border px-2.5 py-1 ${
                                                link.active
                                                    ? 'bg-primary text-primary-foreground border-primary'
                                                    : 'hover:bg-muted'
                                            }`}
                                            dangerouslySetInnerHTML={{ __html: link.label }}
                                        />
                                    ) : (
                                        <span
                                            key={idx}
                                            className="rounded-md border px-2.5 py-1 opacity-40"
                                            dangerouslySetInnerHTML={{ __html: link.label }}
                                        />
                                    ),
                                )}
                            </div>
                        </div>
                    )}
                </Card>
            </div>
        </>
    );
}

WalletsAverageEarnings.layout = {
    breadcrumbs: [
        { title: 'Dashboard', href: dashboard() },
        { title: 'Wallets', href: '/wallets/average-earnings' },
        { title: 'Net Average Earnings', href: '/wallets/average-earnings' },
    ],
};
