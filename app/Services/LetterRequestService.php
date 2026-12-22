<?php

namespace App\Services;

use App\Models\EmployeeDocument;
use App\Models\EmployeeDocumentFile;
use App\Models\EmployeeDocumentHistory;
use App\Models\MonthlySalary;
use App\Models\SalesCrm\Employee;
use App\Services\Notifications\NotificationService;
use App\Support\LetterRequestApprovalFields;
use App\Support\NotificationModule;
use App\Support\NotificationType;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class LetterRequestService
{
    public function usesMonthlySalary(EmployeeDocument $document): bool
    {
        $document->loadMissing('documentType.category');

        return $document->documentType?->category?->short_code === 'letter_requests'
            && in_array($document->documentType->document_code, ['pay_slip', 'salary_certificate'], true);
    }

    public function listForHr(Request $request): LengthAwarePaginator
    {
        $query = EmployeeDocument::query()
            ->with([
                'employee.user:id,name,email',
                'documentType.category',
                'requestDetails',
            ])
            ->whereHas('documentType.category', function (Builder $builder): void {
                $builder->where('short_code', 'letter_requests');
            });

        if ($request->filled('status')) {
            $query->where('status', $request->input('status'));
        }

        if ($request->filled('search')) {
            $search = trim((string) $request->input('search'));

            if ($search !== '') {
                $matchingEmployeeIds = Employee::query()
                    ->where('emp_num', 'like', "%{$search}%")
                    ->orWhereHas('user', function (Builder $userQuery) use ($search): void {
                        $userQuery->where('name', 'like', "%{$search}%")
                            ->orWhere('email', 'like', "%{$search}%");
                    })
                    ->pluck('id')
                    ->all();

                $query->where(function (Builder $builder) use ($search, $matchingEmployeeIds): void {
                    $builder->where('document_title', 'like', "%{$search}%")
                        ->orWhereHas('documentType', function (Builder $typeQuery) use ($search): void {
                            $typeQuery->where('document_name', 'like', "%{$search}%");
                        })
                        ->orWhereHas('requestDetails', function (Builder $detailQuery) use ($search): void {
                            $detailQuery->where('field_key', 'purpose')
                                ->where('field_value', 'like', "%{$search}%");
                        });

                    if ($matchingEmployeeIds !== []) {
                        $builder->orWhereIn('employee_id', $matchingEmployeeIds);
                    }
                });
            }
        }

        $perPage = max(1, min(100, (int) $request->input('per_page', 15)));

        return $query->orderByDesc('id')->paginate($perPage)->withQueryString();
    }

    public function findForHr(int $id): EmployeeDocument
    {
        return EmployeeDocument::query()
            ->with([
                'employee.user:id,name,email',
                'employee.department:id,name',
                'employee.organisation:id,org_name',
                'documentType.category',
                'documentTemplate',
                'requestDetails',
                'histories' => fn ($builder) => $builder->orderByDesc('id'),
                'files' => fn ($builder) => $builder->orderByDesc('id'),
            ])
            ->whereHas('documentType.category', function (Builder $builder): void {
                $builder->where('short_code', 'letter_requests');
            })
            ->findOrFail($id);
    }

    /**
     * @param  array<string, mixed>  $approvedDetails
     */
    public function approve(EmployeeDocument $letterRequest, array $approvedDetails, int $actorId): void
    {
        DB::transaction(function () use ($letterRequest, $approvedDetails, $actorId): void {
            $letterRequest = EmployeeDocument::query()
                ->lockForUpdate()
                ->findOrFail($letterRequest->id);
            $this->ensureLetterRequest($letterRequest);
            $this->ensurePending($letterRequest);

            $documentCode = $letterRequest->documentType?->document_code;
            $hrDetails = $approvedDetails['details'] ?? null;
            $hrDetails = is_string($hrDetails) ? trim($hrDetails) : null;

            if (
                LetterRequestApprovalFields::requiresHrDetails($documentCode)
                && ($hrDetails === null || $hrDetails === '')
            ) {
                throw ValidationException::withMessages([
                    'details' => 'HR details are required for this letter request.',
                ]);
            }

            $letterRequest->requestDetails()->where('field_key', 'details')->delete();

            if ($hrDetails !== null && $hrDetails !== '') {
                $letterRequest->requestDetails()->create([
                    'field_name' => 'HR Provided Details',
                    'field_key' => 'details',
                    'field_value' => $hrDetails,
                ]);
            }

            $usesMonthlySalary = $this->usesMonthlySalary($letterRequest);

            if ($usesMonthlySalary) {
                $salary = $this->monthlySalaryFields($letterRequest, $letterRequest->employee);

                if ($salary === null) {
                    throw ValidationException::withMessages([
                        'monthly_salary' => 'No active monthly salary record matches this document. Add or activate the salary record before approving.',
                    ]);
                }

                foreach ($salary as $key => $value) {
                    $letterRequest->requestDetails()->updateOrCreate(
                        ['field_key' => $key],
                        ['field_name' => ucwords(str_replace('_', ' ', $key)), 'field_value' => $value],
                    );
                }
            }

            $letterRequest->update([
                'status' => 'approved',
                'remarks' => $approvedDetails['remarks'] ?? null,
            ]);

            $html = $this->renderDocumentHtml($letterRequest);

            if ($usesMonthlySalary && $html === null) {
                throw ValidationException::withMessages([
                    'monthly_salary' => 'No document template is available to generate this salary document.',
                ]);
            }

            if ($html !== null) {
                $letterheadStyles = str_contains($html, 'class="letter-header"')
                    && str_contains($html, 'class="letter-footer"')
                    ? '
        @page { margin: 125px 15mm 100px; size: A4 portrait; }
        .letter-header { position: fixed; top: -105px; left: 20px; right: 20px; margin: 0 !important; }
        .letter-header table { margin-bottom: 0 !important; }
        .letter-footer { position: fixed; bottom: -45px; left: 20px; right: 20px; margin-top: 0 !important; }
                    '
                    : '';
                $pdfHtml = '<!DOCTYPE html>
<html>
<head>
    <meta http-equiv="Content-Type" content="text/html; charset=utf-8"/>
    <style>
        '.$letterheadStyles.'
        body { font-family: "DejaVu Sans", sans-serif; }
        p, div, span, table { max-width: 100% !important; }
        p { margin-right: 0 !important; padding-right: 0 !important; width: auto !important; }
    </style>
</head>
<body>'.$html.'</body>
</html>';
                $pdf = Pdf::loadHTML($pdfHtml)->setPaper('a4', 'portrait');
                $filename = 'letters/'.Str::slug($letterRequest->document_number ?: 'doc-'.$letterRequest->id).'-'.time().'.pdf';

                $generatedAt = Carbon::now();
                if (! Storage::disk('s3')->put($filename, $pdf->output())) {
                    throw new RuntimeException('Failed to store the generated letter PDF.');
                }

                EmployeeDocumentFile::query()->create([
                    'employee_document_id' => $letterRequest->id,
                    'version_no' => '1.0',
                    'file_path' => $filename,
                    'uploaded_by' => $actorId,
                    'uploaded_date' => $generatedAt,
                    'change_notes' => 'Generated by HR upon approval',
                ]);

                $validityDays = $letterRequest->documentType?->validity_days;
                $letterRequest->update([
                    'expiry_date' => $validityDays !== null
                        ? $generatedAt->copy()->addDays($validityDays)->toDateString()
                        : null,
                ]);
            }

            EmployeeDocumentHistory::query()->create([
                'employee_document_id' => $letterRequest->id,
                'action_type' => 'approved',
                'remarks' => array_key_exists('remarks', $approvedDetails)
                    ? $approvedDetails['remarks']
                    : 'Letter approved and generated by HR',
                'done_by' => $actorId,
                'action_on' => Carbon::now(),
            ]);
        });

        $letterRequest->refresh()->loadMissing('documentType');
        $docName = $letterRequest->documentType?->document_name ?? $letterRequest->document_title ?? 'Letter Request';
        app(NotificationService::class)->notifyEmployee(
            employee: (int) $letterRequest->employee_id,
            event: NotificationType::LetterApproved,
            module: NotificationModule::Letter,
            title: 'Letter Request Approved',
            body: "Your {$docName} request has been approved and is ready to download.",
            entityId: (int) $letterRequest->id,
            route: "/letter-requests/{$letterRequest->id}",
        );
    }

    public function reject(EmployeeDocument $letterRequest, string $remarks, int $actorId): void
    {
        DB::transaction(function () use ($letterRequest, $remarks, $actorId): void {
            $letterRequest = EmployeeDocument::query()
                ->lockForUpdate()
                ->findOrFail($letterRequest->id);
            $this->ensureLetterRequest($letterRequest);
            $this->ensurePending($letterRequest);

            $letterRequest->update([
                'status' => 'rejected',
                'remarks' => $remarks,
            ]);

            EmployeeDocumentHistory::query()->create([
                'employee_document_id' => $letterRequest->id,
                'action_type' => 'rejected',
                'remarks' => $remarks,
                'done_by' => $actorId,
                'action_on' => Carbon::now(),
            ]);
        });

        $letterRequest->refresh()->loadMissing('documentType');
        $docName = $letterRequest->documentType?->document_name ?? $letterRequest->document_title ?? 'Letter Request';
        app(NotificationService::class)->notifyEmployee(
            employee: (int) $letterRequest->employee_id,
            event: NotificationType::LetterRejected,
            module: NotificationModule::Letter,
            title: 'Letter Request Rejected',
            body: "Your {$docName} request was rejected. Reason: {$remarks}",
            entityId: (int) $letterRequest->id,
            route: "/letter-requests/{$letterRequest->id}",
        );
    }

    public function renderDocumentHtml(
        EmployeeDocument $document,
        ?Employee $employee = null,
    ): ?string {
        $document->loadMissing(['documentType.category', 'documentTemplate', 'requestDetails']);
        $employee ??= Employee::query()
            ->with(['user', 'department', 'organisation'])
            ->find($document->employee_id);

        $template = $document->documentTemplate
            ?? $document->documentType?->resolveTemplate($employee?->organisation_id);

        if (! $template || empty($template->template_code)) {
            return null;
        }

        $details = $document->requestDetails
            ->reject(fn ($detail) => $detail->field_key === 'details' && $detail->field_name !== 'HR Provided Details')
            ->pluck('field_value', 'field_key')
            ->all();

        $salary = null;
        if ($this->usesMonthlySalary($document)) {
            if (isset($details['payroll_salary_month'])) {
                $salary = $details;
            } elseif (in_array($document->status, ['submitted', 'under_review'], true)) {
                $salary = $this->monthlySalaryFields($document, $employee);

                if ($salary === null) {
                    return null;
                }
            }
        }

        $employee?->loadMissing(['user', 'department', 'organisation']);

        $grossSalary = (float) ($details['salary_amount'] ?? $employee?->gross_salary ?? 0);

        $replacements = [
            '{{company_logo_url}}' => 'data:image/png;base64,'.base64_encode(
                file_get_contents(public_path('yes_machinery_logo.png')),
            ),
            '{{company_name}}' => $employee?->organisation?->org_name ?? config('app.name', 'HRMS'),
            '{{company_address}}' => 'Dubai, United Arab Emirates',
            '{{company_phone}}' => '+971 4 000 0000',
            '{{company_email}}' => 'hr@company.com',
            '{{employee_name}}' => $employee?->user?->name ?? "Employee #{$document->employee_id}",
            '{{employee_code}}' => $employee?->emp_num ?? "EMP-{$document->employee_id}",
            '{{passport_number}}' => '—',
            '{{emirates_id}}' => '—',
            '{{designation}}' => $details['visa_designation'] ?? ($employee?->designation ?? 'Employee'),
            '{{department}}' => $employee?->department?->name ?? 'General',
            '{{joining_date}}' => $employee?->joining_date
                ? Carbon::parse($employee->joining_date)->format('d M Y')
                : '—',
            '{{basic_salary}}' => $employee?->basic_salary
                ? number_format((float) $employee->basic_salary, 2)
                : '0.00',
            '{{housing_allowance}}' => $employee?->housing_allowance
                ? number_format((float) $employee->housing_allowance, 2)
                : '0.00',
            '{{other_allowance}}' => '0.00',
            '{{currency}}' => 'AED',
            '{{gross_salary}}' => $grossSalary > 0 ? number_format($grossSalary, 2) : '0.00',
            '{{document_number}}' => $document->document_number
                ?: ('DOC-'.str_pad((string) $document->id, 5, '0', STR_PAD_LEFT)),
            '{{issue_date}}' => $document->issue_date
                ? $document->issue_date->format('d M Y')
                : Carbon::now()->format('d M Y'),
            '{{purpose}}' => $details['purpose'] ?? 'Official Purpose',
            '{{details}}' => $details['details'] ?? '',
            '{{to_address}}' => $details['to_address'] ?? 'To Whom It May Concern',
            '{{visa_designation}}' => $details['visa_designation'] ?? ($employee?->designation ?? 'Employee'),
            '{{payroll_month}}' => Carbon::now()->format('F Y'),
            '{{net_salary}}' => $employee?->gross_salary
                ? number_format((float) $employee->gross_salary, 2)
                : '0.00',
            '{{gross_earnings}}' => $employee?->gross_salary
                ? number_format((float) $employee->gross_salary, 2)
                : '0.00',
            '{{deductions_unpaid}}' => '0.00',
            '{{deductions_other}}' => '0.00',
            '{{total_deductions}}' => '0.00',
            '{{transport_allowance}}' => '0.00',
            '{{bank_account_masked}}' => '•••• •••• •••• 1234',
            '{{bank_name}}' => 'Emirates NBD',
            '{{account_number}}' => '1234567890',
            '{{iban_number}}' => $details['bank_iban'] ?? 'AE000000000000000000000',
            '{{company_stamp_url}}' => file_exists(public_path('images/sample-stamp.jpg'))
                ? 'data:image/jpeg;base64,'.base64_encode(file_get_contents(public_path('images/sample-stamp.jpg')))
                : '',
            '{{company_signature_url}}' => file_exists(public_path('images/sample-signature.png'))
                ? 'data:image/png;base64,'.base64_encode(file_get_contents(public_path('images/sample-signature.png')))
                : '',
        ];

        foreach ($details as $key => $value) {
            $replacements['{{'.$key.'}}'] = (string) $value;
        }

        if ($salary !== null) {
            $monthlyGross = number_format((float) $salary['payroll_gross_salary'], 2);
            $currency = $salary['payroll_currency'];
            $currencyWords = match ($currency) {
                'AED' => 'Dirhams',
                'USD' => 'US Dollars',
                'INR' => 'Indian Rupees',
                default => $currency,
            };

            $replacements = array_replace($replacements, [
                '{{salary_amount}}' => $monthlyGross,
                '{{gross_salary}}' => $monthlyGross,
                '{{gross_earnings}}' => $monthlyGross,
                '{{net_salary}}' => number_format((float) $salary['payroll_net_salary'], 2),
                '{{total_deductions}}' => number_format((float) $salary['payroll_total_deductions'], 2),
                '{{total_monthly_deductions}}' => number_format((float) $salary['payroll_total_deductions'], 2),
                '{{currency}}' => $currency,
                '{{payroll_month}}' => Carbon::parse($salary['payroll_salary_month'])->format('F Y'),
            ]);

            if ($document->documentType?->document_code === 'pay_slip') {
                foreach (['variable_basic_salary', 'variable_other_allowance', 'total_fixed_earnings', 'total_variable_earnings', 'total_statutory_deductions'] as $field) {
                    $replacements['{{'.$field.'}}'] ??= '—';
                }
            }
        }

        if (str_contains($template->template_code, '{{gross_salary_in_words}}')) {
            $replacements['{{gross_salary_in_words}}'] ??= $this->salaryInWords(
                (float) ($salary['payroll_gross_salary'] ?? $grossSalary),
                $currencyWords ?? 'Dirhams',
            );
        }

        if ($salary !== null && str_contains($template->template_code, '{{amount_in_words}}')) {
            $replacements['{{amount_in_words}}'] = $this->salaryInWords((float) $salary['payroll_net_salary'], $currencyWords);
        }

        return str_replace(array_keys($replacements), array_values($replacements), $template->template_code);
    }

    private function salaryInWords(float $amount, string $currency): string
    {
        $formatter = new \NumberFormatter('en', \NumberFormatter::SPELLOUT);

        return $currency.' '.ucwords($formatter->format($amount)).' only';
    }

    /** @return array{payroll_salary_month: string, payroll_gross_salary: string, payroll_total_deductions: string, payroll_net_salary: string, payroll_currency: string}|null */
    private function monthlySalaryFields(EmployeeDocument $document, ?Employee $employee): ?array
    {
        $employeeNumber = $employee?->emp_num;
        if (blank($employeeNumber)
            || Employee::query()->where('emp_num', $employeeNumber)->whereKeyNot($employee->id)->exists()) {
            return null;
        }

        $isPayslip = $document->documentType?->document_code === 'pay_slip';
        $date = $document->issue_date ?? ($isPayslip ? $document->created_at : null) ?? Carbon::now();
        $month = $date->format('Y-m-01');
        $query = MonthlySalary::query()->active()->where('employee_id', $employeeNumber);
        $salary = $isPayslip
            ? $query->forMonth($month)->first()
            : $query->where('salary_month', '<=', $month)->latest('salary_month')->first();

        if ($salary === null) {
            return null;
        }

        return [
            'payroll_salary_month' => $salary->salary_month->toDateString(),
            'payroll_gross_salary' => $salary->gross_salary,
            'payroll_total_deductions' => $salary->total_deductions,
            'payroll_net_salary' => $salary->net_salary,
            'payroll_currency' => $salary->currency,
        ];
    }

    private function ensureLetterRequest(EmployeeDocument $letterRequest): void
    {
        $letterRequest->loadMissing('documentType.category');

        abort_unless($letterRequest->documentType?->category?->short_code === 'letter_requests', 404);
    }

    private function ensurePending(EmployeeDocument $letterRequest): void
    {
        abort_unless(
            in_array($letterRequest->status, ['submitted', 'under_review'], true),
            409,
            'Only pending letter requests can be processed.',
        );
    }
}
