import { Head, router } from '@inertiajs/react';
import { MonthPicker } from '@/components/month-picker';
import {
    money,
    salaryFields,
    SalaryNavigation,
} from '@/components/salary-list';
import type { Amounts } from '@/components/salary-list';
import { Button } from '@/components/ui/button';
import { dashboard } from '@/routes';
import { comparison, index as salariesIndex } from '@/routes/salaries';

interface Props {
    month: string;
    compareMonth: string;
    totals: { currency: string; current: Amounts; comparison: Amounts }[];
}

export default function SalaryComparison({
    month,
    compareMonth,
    totals,
}: Props) {
    return (
        <div className="space-y-6 p-4 md:p-8">
            <Head title="Salary comparison" />
            <header>
                <h1 className="text-2xl font-semibold">Salary comparison</h1>
                <p className="mt-1 text-sm text-muted-foreground">
                    Compare salary totals for any two months. Currencies are
                    shown separately.
                </p>
            </header>
            <SalaryNavigation current="comparison" month={month} />
            <section className="space-y-4 rounded-lg border bg-card p-4 sm:p-6">
                <form
                    className="flex flex-wrap items-end gap-3"
                    key={`${month}:${compareMonth}`}
                    onSubmit={(event) => {
                        event.preventDefault();
                        const data = new FormData(event.currentTarget);
                        router.get(comparison.url(), {
                            month: String(data.get('month')),
                            compare_month: String(data.get('compare_month')),
                        });
                    }}
                >
                    <div className="grid gap-1 text-sm">
                        <label htmlFor="salary-comparison-month">
                            Salary month
                        </label>
                        <MonthPicker
                            defaultValue={month}
                            id="salary-comparison-month"
                            name="month"
                            required
                        />
                    </div>
                    <div className="grid gap-1 text-sm">
                        <label htmlFor="salary-comparison-other-month">
                            Compare with
                        </label>
                        <MonthPicker
                            defaultValue={compareMonth}
                            id="salary-comparison-other-month"
                            name="compare_month"
                            required
                        />
                    </div>
                    <Button type="submit">Compare months</Button>
                </form>
                <div className="overflow-x-auto">
                    <table className="w-full min-w-96 text-left text-sm">
                        <thead>
                            <tr className="border-b text-muted-foreground">
                                <th className="p-3">Salary total</th>
                                <th className="p-3">{month}</th>
                                <th className="p-3">{compareMonth}</th>
                            </tr>
                        </thead>
                        <tbody>
                            {totals.flatMap(
                                ({ currency, current, comparison: other }) =>
                                    salaryFields.map(({ key, label }) => (
                                        <tr
                                            className="border-b last:border-0"
                                            key={`${currency}-${key}`}
                                        >
                                            <th
                                                className="p-3 font-medium"
                                                scope="row"
                                            >
                                                {label} ({currency})
                                            </th>
                                            <td className="p-3">
                                                {money(current[key], currency)}
                                            </td>
                                            <td className="p-3">
                                                {money(other[key], currency)}
                                            </td>
                                        </tr>
                                    )),
                            )}
                        </tbody>
                    </table>
                </div>
            </section>
        </div>
    );
}

SalaryComparison.layout = {
    breadcrumbs: [
        { title: 'Dashboard', href: dashboard() },
        { title: 'Salaries', href: salariesIndex.url() },
        { title: 'Comparison', href: comparison.url() },
    ],
};
