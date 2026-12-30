import DeductionsCreate from './create';

type Option = { id: number; name: string; code: string | null };

type Deduction = {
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
};

type Props = {
    deduction: Deduction;
    deductionTypes: Option[];
    employees: Option[];
};

export default function DeductionsEdit({ deduction, deductionTypes, employees }: Props) {
    return (
        <DeductionsCreate
            deduction={deduction}
            deductionTypes={deductionTypes}
            employees={employees}
        />
    );
}
