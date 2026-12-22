export type Option = {
    value: string;
    label: string;
};

export type OrganisationOption = {
    id: number;
    name: string;
    status: number;
};

export type ExclusionRuleOptions = Record<
    string,
    { label: string; description: string; implemented: boolean }
>;

export type PolicyTierValue = {
    id?: number;
    from_day: number | string;
    to_day: number | string;
    pay_percentage: number | string;
};

export type LeavePolicyItem = {
    id?: number;
    leave_type_id?: number;
    organisation_id: number;
    annual_limit: number | null;
    allow_once: number;
    allow_balance: number;
    requires_document_after_days: number | null;
    requires_weekend_document: number;
    requires_handover: number;
    carry_forward_weeks: number | null;
    encashment: number;
    remarks: string | null;
    requires_attachment: number;
    probation_applicable: number;
    minimum_service_months: number | null;
    exclude_rules: Record<string, unknown> | unknown[] | null;
    tiers: PolicyTierValue[];
    organisation?: { id: number; name: string } | null;
};

export type LeaveTypeRecord = {
    id: number;
    leave_name: string;
    code: string;
    is_paid: number;
    requires_approval: number;
    gender: string | null;
    religion: string | null;
    status: number;
    policies?: LeavePolicyItem[];
};
