import { Head, router } from '@inertiajs/react';
import { EmployeePicker, SalaryNavigation, SalaryTable } from '@/components/salary-list';
import type { EmployeeOption, SalaryList } from '@/components/salary-list';
import { dashboard } from '@/routes';
import { employeeHistory, index as salariesIndex } from '@/routes/salaries';

interface Props {
    month: string;
    employee: string;
    employees: EmployeeOption[];
    salaries: SalaryList | null;
}

export default function EmployeeSalaryHistory({ month, employee, employees, salaries }: Props) {
    return (
        <div className="space-y-6 p-4 md:p-8">
            <Head title="Employee salary history" />
            <header>
                <h1 className="text-2xl font-semibold">Employee salary history</h1>
                <p className="mt-1 text-sm text-muted-foreground">Review one employee’s salary records across months.</p>
            </header>
            <SalaryNavigation current="history" month={month} />
            <section className="space-y-4 rounded-lg border bg-card p-4 sm:p-6">
                <EmployeePicker employees={employees} value={employee} onChange={(code) => router.get(employeeHistory.url({ query: { month, employee: code || null } }))} />
                {salaries ? (
                    <SalaryTable
                        list={salaries}
                        onPerPageChange={(per_page) =>
                            router.get(
                                employeeHistory.url({ query: { month, employee, per_page } }),
                                {},
                                { preserveScroll: true },
                            )
                        }
                    />
                ) : (
                    <p className="text-sm text-muted-foreground">Select an employee to see their salary history.</p>
                )}
            </section>
        </div>
    );
}

EmployeeSalaryHistory.layout = {
    breadcrumbs: [
        { title: 'Dashboard', href: dashboard() },
        { title: 'Salaries', href: salariesIndex.url() },
        { title: 'Employee history', href: employeeHistory.url() },
    ],
};
