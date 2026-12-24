import { Head, Link, router, useForm } from '@inertiajs/react';
import {
    Building2,
    CheckCircle2,
    Filter,
    Pencil,
    Plus,
    Search,
    Shield,
    Trash2,
    UserCheck,
    UserMinus,
    UserPlus,
    Users,
    X,
} from 'lucide-react';
import type { FormEvent } from 'react';
import { useMemo, useState } from 'react';
import EmployeeController from '@/actions/App/Http/Controllers/Employees/EmployeeController';
import EmployeeManagerController from '@/actions/App/Http/Controllers/Employees/EmployeeManagerController';
import { DeleteConfirmDialog } from '@/components/delete-confirm-dialog';
import EmployeeCombobox from '@/components/employee-combobox';
import SearchInput from '@/components/search-input';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { dashboard } from '@/routes';

type EmployeeSummary = {
    id: number;
    name: string;
    email?: string | null;
    emp_num: string;
    employee_code?: string | null;
    designation: string;
    image_url?: string | null;
};

type DepartmentOption = {
    id: number;
    name: string;
    code?: string | null;
};

type RelatedEmployeeInfo = {
    id: number;
    user_id: number;
    emp_num: string;
    employee_code?: string | null;
    designation: string;
    division?: string | null;
    image_url?: string | null;
    user?: {
        id: number;
        name: string;
        email: string;
    } | null;
    department?: DepartmentOption | null;
};

type ReportingManagerMapping = {
    id: number;
    employee_id: number;
    manager_id: number;
    department_id: number | null;
    priority: number;
    manager?: RelatedEmployeeInfo | null;
    department?: DepartmentOption | null;
};

type ReportingSubordinateMapping = {
    id: number;
    employee_id: number;
    manager_id: number;
    department_id: number | null;
    priority: number;
    employee?: RelatedEmployeeInfo | null;
    department?: DepartmentOption | null;
};

type EmployeeRow = {
    id: number;
    user_id: number;
    emp_num: string;
    employee_code?: string | null;
    designation: string;
    division?: string | null;
    image_url?: string | null;
    user?: {
        id: number;
        name: string;
        email: string;
    } | null;
    department?: DepartmentOption | null;
    reporting_managers: ReportingManagerMapping[];
};

type ManagerRow = {
    id: number;
    user_id: number;
    emp_num: string;
    employee_code?: string | null;
    designation: string;
    division?: string | null;
    image_url?: string | null;
    user?: {
        id: number;
        name: string;
        email: string;
    } | null;
    department?: DepartmentOption | null;
    reporting_subordinates: ReportingSubordinateMapping[];
    active_subordinates_count?: number;
};

type Paginated<T> = {
    data: T[];
    links: { url: string | null; label: string; active: boolean }[];
    total: number;
    from: number | null;
    to: number | null;
};

type PageProps = {
    employees: Paginated<EmployeeRow> | null;
    managers: Paginated<ManagerRow> | null;
    allEmployees: EmployeeSummary[];
    departments: DepartmentOption[];
    filters: {
        search: string;
        department_id: string;
        manager_id: string;
        priority: string;
        tab: string;
    };
    stats: {
        total_assignments: number;
        assigned_employees: number;
        active_managers: number;
        total_employees: number;
        unassigned_employees: number;
    };
};

function getInitials(name?: string | null): string {
    if (!name) {
        return 'EM';
    }

    const parts = name.trim().split(/\s+/);

    if (parts.length === 1) {
        return parts[0].substring(0, 2).toUpperCase();
    }

    return (parts[0][0] + parts[parts.length - 1][0]).toUpperCase();
}

function DepartmentBadge({
    department,
}: {
    department?: DepartmentOption | null;
}) {
    if (!department) {
        return (
            <span className="text-xs text-muted-foreground italic">
                Default / Direct
            </span>
        );
    }

    return (
        <span className="inline-flex items-center gap-1.5 rounded-md bg-secondary/80 px-2 py-0.5 text-xs font-medium text-secondary-foreground">
            <Building2 className="h-3 w-3 text-muted-foreground" />
            {department.name}
            {department.code && (
                <span className="text-muted-foreground">
                    ({department.code})
                </span>
            )}
        </span>
    );
}

function PriorityBadge({ priority }: { priority: number }) {
    if (priority === 1) {
        return (
            <span className="inline-flex items-center gap-1 rounded-full bg-emerald-50 px-2.5 py-0.5 text-xs font-semibold text-emerald-700 dark:bg-emerald-950/40 dark:text-emerald-400">
                <CheckCircle2 className="h-3 w-3" />
                Priority 1 (Primary)
            </span>
        );
    }

    if (priority === 2) {
        return (
            <span className="inline-flex items-center gap-1 rounded-full bg-blue-50 px-2.5 py-0.5 text-xs font-semibold text-blue-700 dark:bg-blue-950/40 dark:text-blue-400">
                Priority 2 (Secondary)
            </span>
        );
    }

    return (
        <span className="inline-flex items-center gap-1 rounded-full bg-muted px-2.5 py-0.5 text-xs font-medium text-muted-foreground">
            Priority {priority}
        </span>
    );
}

export default function EmployeeManagersIndex({
    employees,
    managers,
    allEmployees = [],
    departments = [],
    filters,
    stats,
}: PageProps) {
    const [search, setSearch] = useState(filters.search || '');
    const [departmentFilter, setDepartmentFilter] = useState(
        filters.department_id || '',
    );
    const [managerFilter, setManagerFilter] = useState(
        filters.manager_id || '',
    );
    const [priorityFilter, setPriorityFilter] = useState(
        filters.priority || '',
    );
    const currentTab = filters.tab || 'all';
    const isManagersView = currentTab === 'managers';

    const [isAssignOpen, setIsAssignOpen] = useState(false);
    const [selectedEmployeeForAssign, setSelectedEmployeeForAssign] =
        useState<EmployeeRow | null>(null);
    const [selectedManagerForAssign, setSelectedManagerForAssign] =
        useState<ManagerRow | null>(null);

    const [editingMapping, setEditingMapping] = useState<{
        mapping: ReportingManagerMapping | ReportingSubordinateMapping;
        employeeName: string;
    } | null>(null);

    // Assign Form
    const assignForm = useForm({
        employee_id: '',
        manager_id: '',
        department_id: '',
        priority: 1,
    });

    // Edit Form
    const editForm = useForm({
        manager_id: '',
        department_id: '',
        priority: 1,
    });

    const applyFilters = (overrides: {
        search?: string;
        department_id?: string;
        manager_id?: string;
        priority?: string;
        tab?: string;
    } = {}) => {
        router.get(
            EmployeeManagerController.index.url(),
            {
                search: overrides.search ?? search,
                department_id: overrides.department_id ?? departmentFilter,
                manager_id: overrides.manager_id ?? managerFilter,
                priority: overrides.priority ?? priorityFilter,
                tab: overrides.tab ?? currentTab,
            },
            { preserveState: true, preserveScroll: true, replace: true },
        );
    };

    const handleTabChange = (newTab: string) => {
        router.get(
            EmployeeManagerController.index.url(),
            {
                search,
                department_id: departmentFilter,
                manager_id: managerFilter,
                priority: priorityFilter,
                tab: newTab,
            },
            { preserveState: true },
        );
    };

    const handleClearFilters = () => {
        setSearch('');
        setDepartmentFilter('');
        setManagerFilter('');
        setPriorityFilter('');
        router.get(
            EmployeeManagerController.index.url(),
            { tab: currentTab },
            { preserveState: true },
        );
    };

    const hasActiveFilters =
        Boolean(search) ||
        Boolean(departmentFilter) ||
        Boolean(managerFilter) ||
        Boolean(priorityFilter);

    const openAssignForEmployee = (employee?: EmployeeRow) => {
        assignForm.clearErrors();
        setSelectedManagerForAssign(null);

        if (employee) {
            setSelectedEmployeeForAssign(employee);
            // Default priority: if employee already has managers, default to next priority
            const nextPriority = (employee.reporting_managers?.length ?? 0) + 1;
            assignForm.setData({
                employee_id: String(employee.id),
                manager_id: '',
                department_id: employee.department?.id
                    ? String(employee.department.id)
                    : '',
                priority: nextPriority,
            });
        } else {
            setSelectedEmployeeForAssign(null);
            assignForm.setData({
                employee_id: '',
                manager_id: '',
                department_id: '',
                priority: 1,
            });
        }

        setIsAssignOpen(true);
    };

    const openAssignForManager = (manager: ManagerRow) => {
        assignForm.clearErrors();
        setSelectedEmployeeForAssign(null);
        setSelectedManagerForAssign(manager);
        assignForm.setData({
            employee_id: '',
            manager_id: String(manager.id),
            department_id: manager.department?.id
                ? String(manager.department.id)
                : '',
            priority: 1,
        });
        setIsAssignOpen(true);
    };

    const openEditModal = (
        mapping: ReportingManagerMapping | ReportingSubordinateMapping,
        employeeName: string,
    ) => {
        editForm.clearErrors();
        setEditingMapping({ mapping, employeeName });
        editForm.setData({
            manager_id: String(mapping.manager_id),
            department_id: mapping.department_id
                ? String(mapping.department_id)
                : '',
            priority: mapping.priority || 1,
        });
    };

    const submitAssign = (e: FormEvent) => {
        e.preventDefault();
        assignForm.post(EmployeeManagerController.store.url(), {
            preserveScroll: true,
            onSuccess: () => {
                setIsAssignOpen(false);
                assignForm.reset();
                setSelectedEmployeeForAssign(null);
                setSelectedManagerForAssign(null);
            },
        });
    };

    const submitEdit = (e: FormEvent) => {
        e.preventDefault();

        if (!editingMapping) {
            return;
        }

        editForm.put(
            EmployeeManagerController.update.url(editingMapping.mapping.id),
            {
                preserveScroll: true,
                onSuccess: () => {
                    setEditingMapping(null);
                },
            },
        );
    };

    // Filter available employees/managers so an employee cannot report to themselves
    const availableEmployeesForAssign = useMemo(() => {
        const mgrId = Number(assignForm.data.manager_id);

        if (!mgrId) {
            return allEmployees;
        }

        return allEmployees.filter((e) => e.id !== mgrId);
    }, [allEmployees, assignForm.data.manager_id]);

    const availableManagersForAssign = useMemo(() => {
        const empId = Number(assignForm.data.employee_id);

        if (!empId) {
            return allEmployees;
        }

        return allEmployees.filter((e) => e.id !== empId);
    }, [allEmployees, assignForm.data.employee_id]);

    const availableManagersForEdit = useMemo(() => {
        if (!editingMapping) {
            return allEmployees;
        }

        const filtered = allEmployees.filter(
            (e) => e.id !== editingMapping.mapping.employee_id,
        );

        const currentManager =
            'manager' in editingMapping.mapping
                ? editingMapping.mapping.manager
                : null;

        if (
            currentManager &&
            currentManager.id !== editingMapping.mapping.employee_id &&
            !filtered.some((e) => e.id === currentManager.id)
        ) {
            return [
                {
                    id: currentManager.id,
                    name:
                        currentManager.user?.name ??
                        `Emp #${currentManager.emp_num}`,
                    email: currentManager.user?.email,
                    emp_num: currentManager.emp_num,
                    employee_code: currentManager.employee_code,
                    designation: currentManager.designation,
                    image_url: currentManager.image_url,
                },
                ...filtered,
            ];
        }

        return filtered;
    }, [allEmployees, editingMapping]);

    const employeeList = employees?.data ?? [];
    const managerList = managers?.data ?? [];
    const activePaginator = isManagersView ? managers : employees;
    const paginationLinks = activePaginator?.links ?? [];

    return (
        <>
            <Head title="Assign Employees to Manager" />

            <div className="mx-auto flex w-full max-w-full 2xl:max-w-[1600px] flex-1 flex-col gap-6 p-6 md:p-8">
                {/* Header */}
                <div className="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                    <div>
                        <div className="flex items-center gap-2.5">
                            <div className="flex h-10 w-10 items-center justify-center rounded-xl bg-primary/10 text-primary">
                                <UserCheck className="h-5 w-5" />
                            </div>
                            <div>
                                <h1 className="text-2xl font-bold tracking-tight text-foreground">
                                    Assign Employees to Manager
                                </h1>
                                <p className="text-sm text-muted-foreground">
                                    Assign employees to reporting managers,
                                    select department hierarchies, and define
                                    priority levels.
                                </p>
                            </div>
                        </div>
                    </div>

                    <div className="flex items-center gap-3">
                        <Button
                            onClick={() => openAssignForEmployee()}
                            className="shadow-sm"
                        >
                            <Plus className="mr-1.5 h-4 w-4" />
                            Assign Manager
                        </Button>
                    </div>
                </div>

                {/* KPI Metrics */}
                <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                    <Card
                        onClick={() => handleTabChange('all')}
                        className={`cursor-pointer border-border/80 shadow-xs transition-all hover:border-primary/50 ${
                            currentTab === 'all'
                                ? 'bg-primary/5 ring-2 ring-primary/20'
                                : ''
                        }`}
                    >
                        <CardHeader className="flex flex-row items-center justify-between pb-2">
                            <CardTitle className="text-xs font-semibold tracking-wider text-muted-foreground uppercase">
                                Total Employees
                            </CardTitle>
                            <Users className="h-4 w-4 text-primary" />
                        </CardHeader>
                        <CardContent>
                            <div className="text-2xl font-bold">
                                {stats.total_employees}
                            </div>
                            <p className="mt-1 text-xs text-muted-foreground">
                                {stats.total_assignments} active reporting
                                connections
                            </p>
                        </CardContent>
                    </Card>

                    <Card
                        onClick={() => handleTabChange('assigned')}
                        className={`cursor-pointer border-border/80 shadow-xs transition-all hover:border-emerald-500/50 ${
                            currentTab === 'assigned'
                                ? 'bg-emerald-50/20 ring-2 ring-emerald-500/20 dark:bg-emerald-950/20'
                                : ''
                        }`}
                    >
                        <CardHeader className="flex flex-row items-center justify-between pb-2">
                            <CardTitle className="text-xs font-semibold tracking-wider text-muted-foreground uppercase">
                                Assigned Employees
                            </CardTitle>
                            <UserCheck className="h-4 w-4 text-emerald-600" />
                        </CardHeader>
                        <CardContent>
                            <div className="text-2xl font-bold text-emerald-600 dark:text-emerald-400">
                                {stats.assigned_employees}
                            </div>
                            <p className="mt-1 text-xs text-muted-foreground">
                                Reporting to {stats.active_managers} managers
                            </p>
                        </CardContent>
                    </Card>

                    <Card
                        onClick={() => handleTabChange('unassigned')}
                        className={`cursor-pointer border-border/80 shadow-xs transition-all hover:border-amber-500/50 ${
                            currentTab === 'unassigned'
                                ? 'bg-amber-50/20 ring-2 ring-amber-500/20 dark:bg-amber-950/20'
                                : ''
                        }`}
                    >
                        <CardHeader className="flex flex-row items-center justify-between pb-2">
                            <CardTitle className="text-xs font-semibold tracking-wider text-muted-foreground uppercase">
                                Unassigned Employees
                            </CardTitle>
                            <UserMinus className="h-4 w-4 text-amber-600" />
                        </CardHeader>
                        <CardContent>
                            <div className="text-2xl font-bold text-amber-600 dark:text-amber-400">
                                {stats.unassigned_employees}
                            </div>
                            <p className="mt-1 text-xs text-muted-foreground">
                                Awaiting manager assignment
                            </p>
                        </CardContent>
                    </Card>

                    <Card
                        onClick={() => handleTabChange('managers')}
                        className={`cursor-pointer border-border/80 shadow-xs transition-all hover:border-blue-500/50 ${
                            currentTab === 'managers'
                                ? 'bg-blue-50/20 ring-2 ring-blue-500/20 dark:bg-blue-950/20'
                                : ''
                        }`}
                    >
                        <CardHeader className="flex flex-row items-center justify-between pb-2">
                            <CardTitle className="text-xs font-semibold tracking-wider text-muted-foreground uppercase">
                                Active Managers
                            </CardTitle>
                            <Shield className="h-4 w-4 text-blue-600" />
                        </CardHeader>
                        <CardContent>
                            <div className="text-2xl font-bold text-blue-600 dark:text-blue-400">
                                {stats.active_managers}
                            </div>
                            <p className="mt-1 text-xs text-muted-foreground">
                                Leading reporting departments
                            </p>
                        </CardContent>
                    </Card>
                </div>

                {/* Tabs & Filter Bar */}
                <div className="space-y-3">
                    {/* View Tabs */}
                    <div className="flex flex-wrap items-center gap-2 border-b border-border/80 pb-2">
                        <button
                            type="button"
                            onClick={() => handleTabChange('all')}
                            className={`flex items-center gap-2 rounded-lg px-3.5 py-1.5 text-xs font-semibold transition-colors ${
                                currentTab === 'all'
                                    ? 'bg-primary text-primary-foreground'
                                    : 'text-muted-foreground hover:bg-muted'
                            }`}
                        >
                            <Users className="h-3.5 w-3.5" />
                            All Employees ({stats.total_employees})
                        </button>

                        <button
                            type="button"
                            onClick={() => handleTabChange('assigned')}
                            className={`flex items-center gap-2 rounded-lg px-3.5 py-1.5 text-xs font-semibold transition-colors ${
                                currentTab === 'assigned'
                                    ? 'bg-emerald-600 text-white'
                                    : 'text-muted-foreground hover:bg-muted'
                            }`}
                        >
                            <CheckCircle2 className="h-3.5 w-3.5 text-emerald-300" />
                            Assigned ({stats.assigned_employees})
                        </button>

                        <button
                            type="button"
                            onClick={() => handleTabChange('unassigned')}
                            className={`flex items-center gap-2 rounded-lg px-3.5 py-1.5 text-xs font-semibold transition-colors ${
                                currentTab === 'unassigned'
                                    ? 'bg-amber-600 text-white'
                                    : 'text-muted-foreground hover:bg-muted'
                            }`}
                        >
                            <UserMinus className="h-3.5 w-3.5 text-amber-300" />
                            Unassigned ({stats.unassigned_employees})
                        </button>

                        <button
                            type="button"
                            onClick={() => handleTabChange('managers')}
                            className={`flex items-center gap-2 rounded-lg px-3.5 py-1.5 text-xs font-semibold transition-colors ${
                                currentTab === 'managers'
                                    ? 'bg-blue-600 text-white'
                                    : 'text-muted-foreground hover:bg-muted'
                            }`}
                        >
                            <Shield
                                className={`h-3.5 w-3.5 ${
                                    currentTab === 'managers'
                                        ? 'text-blue-100'
                                        : 'text-blue-600'
                                }`}
                            />
                            Active Managers ({stats.active_managers})
                        </button>
                    </div>

                    {/* Filter and Search Bar */}
                    <div className="rounded-xl border border-border/60 bg-card p-4 shadow-sm">
                        <div className="flex flex-col gap-3 lg:flex-row lg:items-center lg:justify-between">
                            <SearchInput
                                value={search}
                                onChange={setSearch}
                                onSearch={(val) => applyFilters({ search: val })}
                                placeholder="Search by employee name, manager name, designation, or department..."
                                className="relative flex-1"
                            />

                            <div className="flex flex-wrap items-center gap-2.5">
                                <Select
                                    value={departmentFilter || 'all'}
                                    onValueChange={(val) => {
                                        const next = val === 'all' ? '' : val;
                                        setDepartmentFilter(next);
                                        applyFilters({ department_id: next });
                                    }}
                                >
                                    <SelectTrigger aria-label="Department" className="w-48">
                                        <SelectValue placeholder="All Departments" />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="all">All Departments</SelectItem>
                                        {departments.map((d) => (
                                            <SelectItem key={d.id} value={String(d.id)}>
                                                {d.name}{' '}
                                                {d.code ? `(${d.code})` : ''}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>

                                <Select
                                    value={priorityFilter || 'all'}
                                    onValueChange={(val) => {
                                        const next = val === 'all' ? '' : val;
                                        setPriorityFilter(next);
                                        applyFilters({ priority: next });
                                    }}
                                >
                                    <SelectTrigger aria-label="Priority" className="w-44">
                                        <SelectValue placeholder="All Priorities" />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="all">All Priorities</SelectItem>
                                        <SelectItem value="1">
                                            Priority 1 (Primary)
                                        </SelectItem>
                                        <SelectItem value="2">
                                            Priority 2 (Secondary)
                                        </SelectItem>
                                        <SelectItem value="3">Priority 3</SelectItem>
                                    </SelectContent>
                                </Select>

                                {hasActiveFilters && (
                                    <Button
                                        type="button"
                                        variant="outline"
                                        onClick={handleClearFilters}
                                    >
                                        Reset Filters
                                    </Button>
                                )}
                            </div>
                        </div>
                    </div>
                </div>

                {/* Employees & Manager Assignments Table */}
                <div className="overflow-hidden rounded-xl border border-border/60 bg-card shadow-xs">
                    <div className="overflow-x-auto">
                        {isManagersView ? (
                            <table className="w-full text-left text-sm">
                                <thead className="border-b border-border/70 bg-muted/40 text-xs font-semibold tracking-wider text-muted-foreground ">
                                    <tr>
                                        <th className="px-6 py-3.5">
                                            Reporting Manager
                                        </th>
                                        <th className="px-6 py-3.5">
                                            Employees Under Manager
                                        </th>
                                        <th className="px-6 py-3.5">
                                            Reporting Department
                                        </th>
                                        <th className="px-6 py-3.5">
                                            Priority
                                        </th>
                                        <th className="px-6 py-3.5 text-right">
                                            Actions
                                        </th>
                                    </tr>
                                </thead>
                                {managerList.length === 0 ? (
                                    <tbody>
                                        <tr>
                                            <td
                                                colSpan={5}
                                                className="px-6 py-12 text-center text-sm text-muted-foreground"
                                            >
                                                <div className="flex flex-col items-center justify-center gap-2">
                                                    <Shield className="h-8 w-8 text-muted-foreground/50" />
                                                    <p className="font-medium text-foreground">
                                                        No active managers found
                                                    </p>
                                                    <p className="text-xs text-muted-foreground">
                                                        {hasActiveFilters
                                                            ? 'Try clearing search filters or broadening criteria.'
                                                            : 'Assign employees to managers to see reporting teams here.'}
                                                    </p>
                                                </div>
                                            </td>
                                        </tr>
                                    </tbody>
                                ) : (
                                    managerList.map((mgr) => {
                                        const mgrName =
                                            mgr.user?.name ??
                                            `Emp #${mgr.emp_num}`;
                                        const subordinates =
                                            mgr.reporting_subordinates ?? [];

                                        if (subordinates.length === 0) {
                                            return null;
                                        }

                                        return (
                                            <tbody
                                                key={mgr.id}
                                                className="border-b border-border/70 last:border-b-0"
                                            >
                                                {subordinates.map((m, idx) => {
                                                    const subName =
                                                        m.employee?.user
                                                            ?.name ??
                                                        `Emp #${m.employee?.emp_num ?? m.employee_id}`;

                                                    return (
                                                        <tr
                                                            key={m.id}
                                                            className={`transition-colors hover:bg-muted/30 ${
                                                                idx > 0
                                                                    ? 'border-t border-border/40'
                                                                    : ''
                                                            }`}
                                                        >
                                                            {idx === 0 && (
                                                                <td
                                                                    rowSpan={
                                                                        subordinates.length
                                                                    }
                                                                    className="border-r border-border/50 bg-muted/10 px-6 py-4 align-top"
                                                                >
                                                                    <div className="flex flex-col gap-3">
                                                                        <div className="flex items-start gap-3">
                                                                            <div className="flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-blue-500/10 text-xs font-bold text-blue-600 dark:text-blue-400">
                                                                                {getInitials(
                                                                                    mgrName,
                                                                                )}
                                                                            </div>
                                                                            <div className="min-w-0">
                                                                                <Link
                                                                                    href={EmployeeController.show.url(
                                                                                        mgr.id,
                                                                                    )}
                                                                                    className="font-medium text-foreground hover:underline"
                                                                                >
                                                                                    {
                                                                                        mgrName
                                                                                    }
                                                                                </Link>
                                                                                <div className="flex flex-wrap items-center gap-x-2 gap-y-0.5 text-xs text-muted-foreground">
                                                                                    <span>
                                                                                        {mgr.designation ||
                                                                                            'Manager'}
                                                                                    </span>
                                                                                    <span>
                                                                                        •
                                                                                    </span>
                                                                                    <span>
                                                                                        #
                                                                                        {
                                                                                            mgr.emp_num
                                                                                        }
                                                                                    </span>
                                                                                    {mgr.department && (
                                                                                        <>
                                                                                            <span>
                                                                                                •
                                                                                            </span>
                                                                                            <span className="font-medium text-foreground/80">
                                                                                                {
                                                                                                    mgr
                                                                                                        .department
                                                                                                        .name
                                                                                                }
                                                                                            </span>
                                                                                        </>
                                                                                    )}
                                                                                </div>
                                                                            </div>
                                                                        </div>

                                                                        <div className="flex flex-wrap items-center gap-2 pl-12">
                                                                            <Badge
                                                                                variant="secondary"
                                                                                className="text-[11px] font-semibold"
                                                                            >
                                                                                <Users className="mr-1 h-3 w-3" />
                                                                                {
                                                                                    subordinates.length
                                                                                }{' '}
                                                                                {subordinates.length ===
                                                                                1
                                                                                    ? 'employee'
                                                                                    : 'employees'}
                                                                            </Badge>
                                                                            <Button
                                                                                type="button"
                                                                                variant="ghost"
                                                                                size="sm"
                                                                                className="h-6 px-2 text-[11px] text-primary hover:text-primary"
                                                                                onClick={() =>
                                                                                    openAssignForManager(
                                                                                        mgr,
                                                                                    )
                                                                                }
                                                                            >
                                                                                <UserPlus className="mr-1 h-3 w-3" />
                                                                                Add
                                                                                Employee
                                                                            </Button>
                                                                        </div>
                                                                    </div>
                                                                </td>
                                                            )}

                                                            {/* Subordinate Employee */}
                                                            <td className="px-6 py-3.5">
                                                                <div className="flex items-center gap-2.5">
                                                                    <div className="flex h-7 w-7 shrink-0 items-center justify-center rounded-full bg-primary/10 text-[10px] font-bold text-primary">
                                                                        {getInitials(
                                                                            subName,
                                                                        )}
                                                                    </div>
                                                                    <div>
                                                                        <Link
                                                                            href={EmployeeController.show.url(
                                                                                m.employee_id,
                                                                            )}
                                                                            className="text-xs font-medium text-foreground hover:underline"
                                                                        >
                                                                            {
                                                                                subName
                                                                            }
                                                                        </Link>
                                                                        <span className="block text-[11px] text-muted-foreground">
                                                                            {m
                                                                                .employee
                                                                                ?.designation ??
                                                                                'Employee'}{' '}
                                                                            (#
                                                                            {
                                                                                m
                                                                                    .employee
                                                                                    ?.emp_num
                                                                            }
                                                                            )
                                                                            {m
                                                                                .employee
                                                                                ?.department && (
                                                                                <>
                                                                                    {' '}
                                                                                    •{' '}
                                                                                    {
                                                                                        m
                                                                                            .employee
                                                                                            .department
                                                                                            .name
                                                                                    }
                                                                                </>
                                                                            )}
                                                                        </span>
                                                                    </div>
                                                                </div>
                                                            </td>

                                                            {/* Reporting Department */}
                                                            <td className="px-6 py-3.5">
                                                                <DepartmentBadge
                                                                    department={
                                                                        m.department
                                                                    }
                                                                />
                                                            </td>

                                                            {/* Priority */}
                                                            <td className="px-6 py-3.5">
                                                                <PriorityBadge
                                                                    priority={
                                                                        m.priority
                                                                    }
                                                                />
                                                            </td>

                                                            {/* Actions */}
                                                            <td className="px-6 py-3.5 text-right">
                                                                <div className="flex items-center justify-end gap-1">
                                                                    <Button
                                                                        variant="ghost"
                                                                        size="icon"
                                                                        className="h-8 w-8 text-muted-foreground hover:text-foreground"
                                                                        onClick={() =>
                                                                            openEditModal(
                                                                                m,
                                                                                subName,
                                                                            )
                                                                        }
                                                                        title="Edit manager, department or priority"
                                                                    >
                                                                        <Pencil className="h-3.5 w-3.5" />
                                                                    </Button>

                                                                    <DeleteConfirmDialog
                                                                        title="Remove Manager Assignment?"
                                                                        description={`Are you sure you want to remove ${subName} from reporting to ${mgrName}?`}
                                                                        confirmLabel="Remove Assignment"
                                                                        form={{
                                                                            action: EmployeeManagerController.destroy.url(
                                                                                m.id,
                                                                            ),
                                                                            method: 'delete',
                                                                        }}
                                                                        trigger={
                                                                            <Button
                                                                                variant="ghost"
                                                                                size="icon"
                                                                                className="h-8 w-8 text-muted-foreground hover:text-destructive"
                                                                                title="Remove assignment"
                                                                            >
                                                                                <Trash2 className="h-3.5 w-3.5" />
                                                                            </Button>
                                                                        }
                                                                    />
                                                                </div>
                                                            </td>
                                                        </tr>
                                                    );
                                                })}
                                            </tbody>
                                        );
                                    })
                                )}
                            </table>
                        ) : (
                            <table className="w-full text-left text-sm">
                                <thead className="border-b border-border/70 bg-muted/40 text-xs font-semibold tracking-wider text-muted-foreground ">
                                    <tr>
                                        <th className="px-6 py-3.5">
                                            Employee
                                        </th>
                                        <th className="px-6 py-3.5">
                                            Reporting Manager
                                        </th>
                                        <th className="px-6 py-3.5">
                                            Reporting Department
                                        </th>
                                        <th className="px-6 py-3.5">
                                            Priority
                                        </th>
                                        <th className="px-6 py-3.5 text-right">
                                            Actions
                                        </th>
                                    </tr>
                                </thead>
                                {employeeList.length === 0 ? (
                                    <tbody>
                                        <tr>
                                            <td
                                                colSpan={5}
                                                className="px-6 py-12 text-center text-sm text-muted-foreground"
                                            >
                                                <div className="flex flex-col items-center justify-center gap-2">
                                                    <Users className="h-8 w-8 text-muted-foreground/50" />
                                                    <p className="font-medium text-foreground">
                                                        No employees found
                                                    </p>
                                                    <p className="text-xs text-muted-foreground">
                                                        {hasActiveFilters
                                                            ? 'Try clearing search filters or broadening criteria.'
                                                            : 'No employees matched the selected view.'}
                                                    </p>
                                                </div>
                                            </td>
                                        </tr>
                                    </tbody>
                                ) : (
                                    employeeList.map((emp) => {
                                        const empName =
                                            emp.user?.name ??
                                            `Emp #${emp.emp_num}`;
                                        const mappings =
                                            emp.reporting_managers ?? [];
                                        const isAssigned = mappings.length > 0;

                                        const employeeCell = (
                                            <td
                                                rowSpan={
                                                    isAssigned
                                                        ? mappings.length
                                                        : 1
                                                }
                                                className={`px-6 py-4 align-top ${
                                                    isAssigned
                                                        ? 'border-r border-border/50 bg-muted/10'
                                                        : ''
                                                }`}
                                            >
                                                <div className="flex flex-col gap-2.5">
                                                    <div className="flex items-center gap-3">
                                                        <div className="flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-primary/10 text-xs font-bold text-primary">
                                                            {getInitials(
                                                                empName,
                                                            )}
                                                        </div>
                                                        <div>
                                                            <Link
                                                                href={EmployeeController.show.url(
                                                                    emp.id,
                                                                )}
                                                                className="font-medium text-foreground hover:underline"
                                                            >
                                                                {empName}
                                                            </Link>
                                                            <div className="flex flex-wrap items-center gap-x-2 gap-y-0.5 text-xs text-muted-foreground">
                                                                <span>
                                                                    {emp.designation ||
                                                                        'Employee'}
                                                                </span>
                                                                <span>•</span>
                                                                <span>
                                                                    #
                                                                    {
                                                                        emp.emp_num
                                                                    }
                                                                </span>
                                                                {emp.department && (
                                                                    <>
                                                                        <span>
                                                                            •
                                                                        </span>
                                                                        <span className="font-medium text-foreground/80">
                                                                            {
                                                                                emp
                                                                                    .department
                                                                                    .name
                                                                            }
                                                                        </span>
                                                                    </>
                                                                )}
                                                            </div>
                                                        </div>
                                                    </div>

                                                    {isAssigned && (
                                                        <div className="pl-12">
                                                            <Button
                                                                type="button"
                                                                variant="ghost"
                                                                size="sm"
                                                                className="h-6 px-2 text-[11px] text-primary hover:text-primary"
                                                                onClick={() =>
                                                                    openAssignForEmployee(
                                                                        emp,
                                                                    )
                                                                }
                                                            >
                                                                <UserPlus className="mr-1 h-3 w-3" />
                                                                Add Manager
                                                            </Button>
                                                        </div>
                                                    )}
                                                </div>
                                            </td>
                                        );

                                        if (!isAssigned) {
                                            return (
                                                <tbody
                                                    key={emp.id}
                                                    className="border-b border-border/70 last:border-b-0"
                                                >
                                                    <tr className="transition-colors hover:bg-muted/30">
                                                        {employeeCell}
                                                        <td className="px-6 py-4">
                                                            <span className="inline-flex items-center gap-1 rounded-full bg-amber-50 px-2.5 py-0.5 text-xs font-semibold text-amber-700 dark:bg-amber-950/40 dark:text-amber-400">
                                                                <UserMinus className="h-3 w-3" />
                                                                Not Assigned
                                                            </span>
                                                        </td>
                                                        <td className="px-6 py-4">
                                                            <span className="text-xs text-muted-foreground italic">
                                                                -
                                                            </span>
                                                        </td>
                                                        <td className="px-6 py-4">
                                                            <span className="text-xs text-muted-foreground italic">
                                                                -
                                                            </span>
                                                        </td>
                                                        <td className="px-6 py-4 text-right">
                                                            <Button
                                                                size="sm"
                                                                variant="default"
                                                                onClick={() =>
                                                                    openAssignForEmployee(
                                                                        emp,
                                                                    )
                                                                }
                                                                className="h-8 gap-1 text-xs"
                                                            >
                                                                <Plus className="h-3.5 w-3.5" />
                                                                Assign Manager
                                                            </Button>
                                                        </td>
                                                    </tr>
                                                </tbody>
                                            );
                                        }

                                        return (
                                            <tbody
                                                key={emp.id}
                                                className="border-b border-border/70 last:border-b-0"
                                            >
                                                {mappings.map((m, idx) => {
                                                    const mgrName =
                                                        m.manager?.user?.name ??
                                                        `Emp #${m.manager?.emp_num ?? m.manager_id}`;

                                                    return (
                                                        <tr
                                                            key={m.id}
                                                            className={`transition-colors hover:bg-muted/30 ${
                                                                idx > 0
                                                                    ? 'border-t border-border/40'
                                                                    : ''
                                                            }`}
                                                        >
                                                            {idx === 0 &&
                                                                employeeCell}

                                                            {/* Reporting Manager */}
                                                            <td className="px-6 py-3.5">
                                                                <div className="flex items-center gap-2">
                                                                    <div className="flex h-6 w-6 shrink-0 items-center justify-center rounded-full bg-blue-500/10 text-[10px] font-bold text-blue-600 dark:text-blue-400">
                                                                        {getInitials(
                                                                            mgrName,
                                                                        )}
                                                                    </div>
                                                                    <div>
                                                                        <Link
                                                                            href={EmployeeController.show.url(
                                                                                m.manager_id,
                                                                            )}
                                                                            className="text-xs font-medium text-foreground hover:underline"
                                                                        >
                                                                            {
                                                                                mgrName
                                                                            }
                                                                        </Link>
                                                                        <span className="block text-[11px] text-muted-foreground">
                                                                            {m
                                                                                .manager
                                                                                ?.designation ??
                                                                                'Manager'}{' '}
                                                                            (#
                                                                            {
                                                                                m
                                                                                    .manager
                                                                                    ?.emp_num
                                                                            }
                                                                            )
                                                                        </span>
                                                                    </div>
                                                                </div>
                                                            </td>

                                                            {/* Reporting Department */}
                                                            <td className="px-6 py-3.5">
                                                                <DepartmentBadge
                                                                    department={
                                                                        m.department
                                                                    }
                                                                />
                                                            </td>

                                                            {/* Priority */}
                                                            <td className="px-6 py-3.5">
                                                                <PriorityBadge
                                                                    priority={
                                                                        m.priority
                                                                    }
                                                                />
                                                            </td>

                                                            {/* Actions */}
                                                            <td className="px-6 py-3.5 text-right">
                                                                <div className="flex items-center justify-end gap-1">
                                                                    <Button
                                                                        variant="ghost"
                                                                        size="icon"
                                                                        className="h-8 w-8 text-muted-foreground hover:text-foreground"
                                                                        onClick={() =>
                                                                            openEditModal(
                                                                                m,
                                                                                empName,
                                                                            )
                                                                        }
                                                                        title="Edit manager, department or priority"
                                                                    >
                                                                        <Pencil className="h-3.5 w-3.5" />
                                                                    </Button>

                                                                    <DeleteConfirmDialog
                                                                        title="Remove Manager Assignment?"
                                                                        description={`Are you sure you want to remove ${mgrName} as reporting manager for ${empName}?`}
                                                                        confirmLabel="Remove Assignment"
                                                                        form={{
                                                                            action: EmployeeManagerController.destroy.url(
                                                                                m.id,
                                                                            ),
                                                                            method: 'delete',
                                                                        }}
                                                                        trigger={
                                                                            <Button
                                                                                variant="ghost"
                                                                                size="icon"
                                                                                className="h-8 w-8 text-muted-foreground hover:text-destructive"
                                                                                title="Delete assignment"
                                                                            >
                                                                                <Trash2 className="h-3.5 w-3.5" />
                                                                            </Button>
                                                                        }
                                                                    />
                                                                </div>
                                                            </td>
                                                        </tr>
                                                    );
                                                })}
                                            </tbody>
                                        );
                                    })
                                )}
                            </table>
                        )}
                    </div>

                    {/* Pagination */}
                    {activePaginator && paginationLinks.length > 3 && (
                        <div className="flex items-center justify-between border-t border-border/70 px-6 py-3.5">
                            <p className="text-xs text-muted-foreground">
                                Showing {activePaginator.from ?? 0} to{' '}
                                {activePaginator.to ?? 0} of{' '}
                                {activePaginator.total}{' '}
                                {isManagersView ? 'managers' : 'employees'}
                            </p>
                            <div className="flex items-center gap-1">
                                {paginationLinks.map((link, index) => (
                                    <Link
                                        key={index}
                                        href={link.url || '#'}
                                        dangerouslySetInnerHTML={{
                                            __html: link.label,
                                        }}
                                        className={`rounded-md px-3 py-1.5 text-xs font-semibold ${
                                            link.active
                                                ? 'bg-primary text-primary-foreground'
                                                : link.url
                                                  ? 'text-muted-foreground hover:bg-muted'
                                                  : 'cursor-not-allowed opacity-40'
                                        }`}
                                    />
                                ))}
                            </div>
                        </div>
                    )}
                </div>
            </div>

            {/* Assign Manager Modal */}
            <Dialog open={isAssignOpen} onOpenChange={setIsAssignOpen}>
                <DialogContent
                    className="sm:max-w-[500px]"
                    onOpenAutoFocus={(e) => e.preventDefault()}
                >
                    <DialogHeader>
                        <DialogTitle className="flex items-center gap-2">
                            <UserCheck className="h-5 w-5 text-primary" />
                            {selectedEmployeeForAssign
                                ? `Assign Manager to ${selectedEmployeeForAssign.user?.name ?? `Emp #${selectedEmployeeForAssign.emp_num}`}`
                                : selectedManagerForAssign
                                  ? `Assign Employee to ${selectedManagerForAssign.user?.name ?? `Emp #${selectedManagerForAssign.emp_num}`}`
                                  : 'Assign Employee to Manager'}
                        </DialogTitle>
                        <DialogDescription>
                            Select the reporting manager, department, and
                            priority level.
                        </DialogDescription>
                    </DialogHeader>

                    <form onSubmit={submitAssign} className="space-y-4 py-2">
                        {/* Employee Selector (Locked if opened from row, or dropdown) */}
                        <div className="space-y-1.5">
                            <Label htmlFor="assign-employee">
                                Employee{' '}
                                <span className="text-destructive">*</span>
                            </Label>
                            {selectedEmployeeForAssign ? (
                                <div className="flex items-center justify-between rounded-md border border-border bg-muted/40 px-3 py-2 text-xs">
                                    <div>
                                        <span className="font-semibold text-foreground">
                                            {
                                                selectedEmployeeForAssign.user
                                                    ?.name
                                            }
                                        </span>
                                        <span className="ml-2 text-muted-foreground">
                                            (
                                            {
                                                selectedEmployeeForAssign.designation
                                            }{' '}
                                            - #
                                            {selectedEmployeeForAssign.emp_num})
                                        </span>
                                    </div>
                                    <Button
                                        type="button"
                                        variant="ghost"
                                        size="sm"
                                        className="h-6 text-[11px] text-muted-foreground"
                                        onClick={() =>
                                            setSelectedEmployeeForAssign(null)
                                        }
                                    >
                                        Change
                                    </Button>
                                </div>
                            ) : (
                                <EmployeeCombobox
                                    id="assign-employee"
                                    required
                                    value={assignForm.data.employee_id}
                                    onChange={(value) =>
                                        assignForm.setData('employee_id', value)
                                    }
                                    options={availableEmployeesForAssign.map(
                                        (employee) => ({
                                            value: String(employee.id),
                                            label: `${employee.name} (${employee.designation} - #${employee.emp_num})`,
                                        }),
                                    )}
                                />
                            )}
                            {assignForm.errors.employee_id && (
                                <p className="text-xs text-destructive">
                                    {assignForm.errors.employee_id}
                                </p>
                            )}
                        </div>

                        {/* Manager Select */}
                        <div className="space-y-1.5">
                            <Label htmlFor="assign-manager">
                                Reporting Manager{' '}
                                <span className="text-destructive">*</span>
                            </Label>
                            {selectedManagerForAssign ? (
                                <div className="flex items-center justify-between rounded-md border border-border bg-muted/40 px-3 py-2 text-xs">
                                    <div>
                                        <span className="font-semibold text-foreground">
                                            {selectedManagerForAssign.user
                                                ?.name ??
                                                `Emp #${selectedManagerForAssign.emp_num}`}
                                        </span>
                                        <span className="ml-2 text-muted-foreground">
                                            (
                                            {
                                                selectedManagerForAssign.designation
                                            }{' '}
                                            - #
                                            {selectedManagerForAssign.emp_num})
                                        </span>
                                    </div>
                                    <Button
                                        type="button"
                                        variant="ghost"
                                        size="sm"
                                        className="h-6 text-[11px] text-muted-foreground"
                                        onClick={() =>
                                            setSelectedManagerForAssign(null)
                                        }
                                    >
                                        Change
                                    </Button>
                                </div>
                            ) : (
                                <EmployeeCombobox
                                    id="assign-manager"
                                    label="Reporting manager"
                                    placeholder="Search and select a manager..."
                                    required
                                    value={assignForm.data.manager_id}
                                    onChange={(value) =>
                                        assignForm.setData('manager_id', value)
                                    }
                                    options={availableManagersForAssign.map(
                                        (manager) => ({
                                            value: String(manager.id),
                                            label: `${manager.name} (${manager.designation} - #${manager.emp_num})`,
                                        }),
                                    )}
                                />
                            )}
                            {assignForm.errors.manager_id && (
                                <p className="text-xs text-destructive">
                                    {assignForm.errors.manager_id}
                                </p>
                            )}
                        </div>

                        {/* Department Select */}
                        <div className="space-y-1.5">
                            <Label htmlFor="assign-department">
                                Reporting Department{' '}
                                <span className="text-xs text-muted-foreground">
                                    (Optional)
                                </span>
                            </Label>
                            <select
                                id="assign-department"
                                value={assignForm.data.department_id}
                                onChange={(e) =>
                                    assignForm.setData(
                                        'department_id',
                                        e.target.value,
                                    )
                                }
                                className="h-9 w-full rounded-md border border-input bg-background px-3 text-xs text-foreground focus:ring-1 focus:ring-ring focus:outline-hidden"
                            >
                                <option value="">
                                    Default / Same as Employee
                                </option>
                                {departments.map((d) => (
                                    <option key={d.id} value={d.id}>
                                        {d.name} {d.code ? `(${d.code})` : ''}
                                    </option>
                                ))}
                            </select>
                            {assignForm.errors.department_id && (
                                <p className="text-xs text-destructive">
                                    {assignForm.errors.department_id}
                                </p>
                            )}
                        </div>

                        {/* Priority Select */}
                        <div className="space-y-1.5">
                            <Label htmlFor="assign-priority">
                                Priority Level
                            </Label>
                            <select
                                id="assign-priority"
                                value={assignForm.data.priority}
                                onChange={(e) =>
                                    assignForm.setData(
                                        'priority',
                                        Number(e.target.value),
                                    )
                                }
                                className="h-9 w-full rounded-md border border-input bg-background px-3 text-xs text-foreground focus:ring-1 focus:ring-ring focus:outline-hidden"
                            >
                                <option value={1}>1</option>
                                <option value={2}>2</option>
                                <option value={3}>3</option>
                                <option value={4}>4</option>
                                <option value={5}>5</option>
                            </select>
                            {assignForm.errors.priority && (
                                <p className="text-xs text-destructive">
                                    {assignForm.errors.priority}
                                </p>
                            )}
                        </div>

                        <DialogFooter className="pt-3">
                            <Button
                                type="button"
                                variant="outline"
                                onClick={() => setIsAssignOpen(false)}
                            >
                                Cancel
                            </Button>
                            <Button
                                type="submit"
                                disabled={assignForm.processing}
                            >
                                {assignForm.processing
                                    ? 'Assigning...'
                                    : 'Assign Manager'}
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>

            {/* Edit Assignment Modal */}
            <Dialog
                open={Boolean(editingMapping)}
                onOpenChange={(open) => {
                    if (!open) {
                        setEditingMapping(null);
                    }
                }}
            >
                <DialogContent
                    className="sm:max-w-[500px]"
                    onOpenAutoFocus={(e) => e.preventDefault()}
                >
                    <DialogHeader>
                        <DialogTitle className="flex items-center gap-2">
                            <Pencil className="h-5 w-5 text-primary" />
                            Edit Manager Assignment
                        </DialogTitle>
                        <DialogDescription>
                            Update reporting manager, department, or priority
                            for{' '}
                            <span className="font-semibold text-foreground">
                                {editingMapping?.employeeName}
                            </span>
                            .
                        </DialogDescription>
                    </DialogHeader>

                    <form onSubmit={submitEdit} className="space-y-4 py-2">
                        {/* Manager Select */}
                        <div className="space-y-1.5">
                            <Label htmlFor="edit-manager">
                                Reporting Manager{' '}
                                <span className="text-destructive">*</span>
                            </Label>
                            <EmployeeCombobox
                                id="edit-manager"
                                label="Reporting manager"
                                placeholder="Search and select a manager..."
                                required
                                value={editForm.data.manager_id}
                                onChange={(value) =>
                                    editForm.setData('manager_id', value)
                                }
                                options={availableManagersForEdit.map(
                                    (manager) => ({
                                        value: String(manager.id),
                                        label: `${manager.name} (${manager.designation} - #${manager.emp_num})`,
                                    }),
                                )}
                            />
                            {editForm.errors.manager_id && (
                                <p className="text-xs text-destructive">
                                    {editForm.errors.manager_id}
                                </p>
                            )}
                        </div>

                        {/* Department Select */}
                        <div className="space-y-1.5">
                            <Label htmlFor="edit-department">
                                Reporting Department{' '}
                                <span className="text-xs text-muted-foreground">
                                    (Optional)
                                </span>
                            </Label>
                            <select
                                id="edit-department"
                                value={editForm.data.department_id}
                                onChange={(e) =>
                                    editForm.setData(
                                        'department_id',
                                        e.target.value,
                                    )
                                }
                                className="h-9 w-full rounded-md border border-input bg-background px-3 text-xs text-foreground focus:ring-1 focus:ring-ring focus:outline-hidden"
                            >
                                <option value="">
                                    Default / Same as Employee
                                </option>
                                {departments.map((d) => (
                                    <option key={d.id} value={d.id}>
                                        {d.name} {d.code ? `(${d.code})` : ''}
                                    </option>
                                ))}
                            </select>
                            {editForm.errors.department_id && (
                                <p className="text-xs text-destructive">
                                    {editForm.errors.department_id}
                                </p>
                            )}
                        </div>

                        {/* Priority Select */}
                        <div className="space-y-1.5">
                            <Label htmlFor="edit-priority">
                                Priority Level
                            </Label>
                            <select
                                id="edit-priority"
                                value={editForm.data.priority}
                                onChange={(e) =>
                                    editForm.setData(
                                        'priority',
                                        Number(e.target.value),
                                    )
                                }
                                className="h-9 w-full rounded-md border border-input bg-background px-3 text-xs text-foreground focus:ring-1 focus:ring-ring focus:outline-hidden"
                            >
                                <option value={1}>1</option>
                                <option value={2}>2</option>
                                <option value={3}>3</option>
                                <option value={4}>4</option>
                                <option value={5}>5</option>
                            </select>
                            {editForm.errors.priority && (
                                <p className="text-xs text-destructive">
                                    {editForm.errors.priority}
                                </p>
                            )}
                        </div>

                        <DialogFooter className="pt-3">
                            <Button
                                type="button"
                                variant="outline"
                                onClick={() => setEditingMapping(null)}
                            >
                                Cancel
                            </Button>
                            <Button
                                type="submit"
                                disabled={editForm.processing}
                            >
                                {editForm.processing
                                    ? 'Saving...'
                                    : 'Save Changes'}
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>
        </>
    );
}

EmployeeManagersIndex.layout = {
    breadcrumbs: [
        { title: 'Dashboard', href: dashboard() },
        { title: 'Employees', href: EmployeeController.index.url() },
        {
            title: 'Assign to Manager',
            href: EmployeeManagerController.index.url(),
        },
    ],
};
