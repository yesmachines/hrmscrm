<?php

use App\Http\Controllers\Assets\AssetCategoryController;
use App\Http\Controllers\Assets\AssetController;
use App\Http\Controllers\Assets\AssetRequestController;
use App\Http\Controllers\Benefits\BenefitRequestController;
use App\Http\Controllers\Benefits\BenefitTypeController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\Deductions\DeductionController;
use App\Http\Controllers\Deductions\DeductionTypeController;
use App\Http\Controllers\Designation\DesignationController;
use App\Http\Controllers\Documents\DocumentCategoryController;
use App\Http\Controllers\Documents\DocumentReminderController;
use App\Http\Controllers\Documents\DocumentTemplateController;
use App\Http\Controllers\Documents\DocumentTypeController;
use App\Http\Controllers\Documents\EmployeeDocumentController;
use App\Http\Controllers\Documents\HrPolicyController;
use App\Http\Controllers\Documents\LetterRequestController;
use App\Http\Controllers\Employees\EmployeeController;
use App\Http\Controllers\Employees\EmployeeManagerController;
use App\Http\Controllers\Employees\EmployeeProfileImportController;
use App\Http\Controllers\Events\EventController;
use App\Http\Controllers\Events\EventTypeController;
use App\Http\Controllers\IdeaController;
use App\Http\Controllers\Leave\FestivalController;
use App\Http\Controllers\Leave\LeaveBalanceController;
use App\Http\Controllers\Leave\LeaveHistoryController;
use App\Http\Controllers\Leave\LeavePolicyController;
use App\Http\Controllers\Leave\LeaveRequestController;
use App\Http\Controllers\Leave\LeaveTemplateController;
use App\Http\Controllers\Leave\LeaveTypeController;
use App\Http\Controllers\Leave\WorkFromHomeController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\Organisation\DepartmentController;
use App\Http\Controllers\Organisation\OfficeLocationController;
use App\Http\Controllers\Organisation\OrganisationController;
use App\Http\Controllers\Rewards\RewardCategoryController;
use App\Http\Controllers\Rewards\RewardController;
use App\Http\Controllers\Salaries\MonthlySalaryController;
use App\Http\Controllers\SocialController;
use App\Http\Controllers\Visits\VisitController as VisitWebController;
use App\Http\Controllers\Wallets\WalletController;
use App\Http\Middleware\EnsureHrmsLoginRole;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return Auth::check()
        ? redirect()->route('dashboard')
        : redirect()->route('login');
})->name('home');

Route::middleware(['auth', EnsureHrmsLoginRole::class])->group(function () {
    Route::get('dashboard', DashboardController::class)->name('dashboard');
    Route::get('notifications', [NotificationController::class, 'index'])->name('notifications.index');
    Route::post('notifications/read-all', [NotificationController::class, 'markAllAsRead'])->name('notifications.read-all');
    Route::post('notifications/{id}/read', [NotificationController::class, 'markAsRead'])->name('notifications.read');
    Route::middleware('role:hr,admin')->prefix('employees/import')->name('employees.import.')->group(function () {
        Route::get('/', [EmployeeProfileImportController::class, 'create'])->name('create');
        Route::get('template', [EmployeeProfileImportController::class, 'template'])->name('template');
        Route::post('/', [EmployeeProfileImportController::class, 'store'])->name('store');
        Route::post('confirm', [EmployeeProfileImportController::class, 'confirm'])->name('confirm');
        Route::get('names/template', [EmployeeProfileImportController::class, 'nameTemplate'])->name('names.template');
        Route::post('names', [EmployeeProfileImportController::class, 'storeNames'])->name('names.store');
        Route::post('names/confirm', [EmployeeProfileImportController::class, 'confirmNames'])->name('names.confirm');
        Route::delete('names', [EmployeeProfileImportController::class, 'discardNames'])->name('names.discard');
        Route::get('errors', [EmployeeProfileImportController::class, 'errors'])->name('errors');
        Route::delete('/', [EmployeeProfileImportController::class, 'discard'])->name('discard');
        Route::get('logs', [EmployeeProfileImportController::class, 'logs'])->name('logs');
        Route::get('logs/{batch}/download', [EmployeeProfileImportController::class, 'downloadLog'])
            ->whereUuid('batch')
            ->name('logs.download');
    });
    Route::resource('employees', EmployeeController::class);
    Route::patch('employees/{employee}/status', [EmployeeController::class, 'updateStatus'])->name('employees.update-status');
    Route::resource('employee-managers', EmployeeManagerController::class)->only(['index', 'store', 'update', 'destroy']);
    Route::post('employees/{employee}/managers', [EmployeeController::class, 'storeManager'])->name('employees.managers.store');
    Route::delete('employees/{employee}/managers/{manager}', [EmployeeController::class, 'destroyManager'])->name('employees.managers.destroy');
    Route::resource('departments', DepartmentController::class);
    Route::patch('departments/{department}/status', [DepartmentController::class, 'updateStatus'])->name('departments.update-status');
    Route::resource('designations', DesignationController::class);
    Route::patch('designations/{designation}/status', [DesignationController::class, 'updateStatus'])->name('designations.update-status');
    Route::resource('organisations', OrganisationController::class);
    Route::patch('organisations/{organisation}/status', [OrganisationController::class, 'updateStatus'])->name('organisations.update-status');
    Route::resource('office-locations', OfficeLocationController::class);
    Route::patch('office-locations/{office_location}/status', [OfficeLocationController::class, 'updateStatus'])->name('office-locations.update-status');

    // Documents CRM & Config
    Route::resource('document-categories', DocumentCategoryController::class);
    Route::patch('document-categories/{document_category}/status', [DocumentCategoryController::class, 'updateStatus'])->name('document-categories.update-status');
    Route::resource('document-types', DocumentTypeController::class);
    Route::get('document-types/{document_type}/blank-form', [DocumentTypeController::class, 'downloadBlankForm'])->name('document-types.blank-form');
    Route::resource('document-templates', DocumentTemplateController::class);
    Route::patch('document-templates/{document_template}/status', [DocumentTemplateController::class, 'updateStatus'])->name('document-templates.update-status');

    Route::resource('employee-documents', EmployeeDocumentController::class);
    Route::get('employee-documents/{employee_document}/file', [EmployeeDocumentController::class, 'file'])->name('employee-documents.file');
    Route::get('employee-documents/{employee_document}/download', [EmployeeDocumentController::class, 'download'])->name('employee-documents.download');
    Route::post('employee-documents/{employee_document}/approve', [EmployeeDocumentController::class, 'approve'])->name('employee-documents.approve');
    Route::post('employee-documents/{employee_document}/reject', [EmployeeDocumentController::class, 'reject'])->name('employee-documents.reject');

    Route::get('letter-requests', [LetterRequestController::class, 'index'])->name('letter-requests.index');
    Route::get('letter-requests/{letter_request}', [LetterRequestController::class, 'show'])->name('letter-requests.show');
    Route::post('letter-requests/{letter_request}/approve', [LetterRequestController::class, 'approve'])->name('letter-requests.approve');
    Route::post('letter-requests/{letter_request}/reject', [LetterRequestController::class, 'reject'])->name('letter-requests.reject');

    Route::get('hr-policies', [HrPolicyController::class, 'index'])->name('hr-policies.index');
    Route::post('hr-policies', [HrPolicyController::class, 'store'])->name('hr-policies.store');
    Route::delete('hr-policies/{employee_document}', [HrPolicyController::class, 'destroy'])->name('hr-policies.destroy');

    Route::get('document-reminders', [DocumentReminderController::class, 'index'])->name('document-reminders.index');

    Route::resource('leave-types', LeaveTypeController::class);
    Route::patch('leave-types/{leave_type}/status', [LeaveTypeController::class, 'updateStatus'])->name('leave-types.update-status');
    Route::resource('leave-policies', LeavePolicyController::class);
    Route::resource('festivals', FestivalController::class);
    Route::patch('festivals/{festival}/status', [FestivalController::class, 'updateStatus'])->name('festivals.update-status');
    Route::post('leave-requests/validate', [LeaveRequestController::class, 'validateForm'])->name('leave-requests.validate');
    Route::post('leave-requests/template-preview', [LeaveRequestController::class, 'templatePreview'])->name('leave-requests.template-preview');
    Route::get('leave-requests/{leave_request}/pdf/view', [LeaveRequestController::class, 'viewPdf'])->name('leave-requests.pdf.view');
    Route::get('leave-requests/{leave_request}/pdf', [LeaveRequestController::class, 'downloadPdf'])->name('leave-requests.pdf');
    Route::resource('leave-requests', LeaveRequestController::class)->only(['index', 'show', 'edit', 'update', 'create', 'store']);
    Route::post('leave-requests/{leave_request}/cancel', [LeaveRequestController::class, 'cancel'])->name('leave-requests.cancel');
    Route::resource('leave-templates', LeaveTemplateController::class);
    Route::patch('leave-templates/{leave_template}/status', [LeaveTemplateController::class, 'updateStatus'])->name('leave-templates.update-status');
    Route::middleware('role:hr,admin')->group(function () {
        Route::get('wfh-schedules', [WorkFromHomeController::class, 'index'])->name('wfh-schedules.index');
        Route::get('wfh-schedules/create', [WorkFromHomeController::class, 'create'])->name('wfh-schedules.create');
        Route::post('wfh-schedules', [WorkFromHomeController::class, 'store'])->name('wfh-schedules.store');
        Route::patch('wfh-schedules/{schedule}/status', [WorkFromHomeController::class, 'updateStatus'])
            ->name('wfh-schedules.update-status');
    });
    Route::get('leave-balances/lookup', [LeaveBalanceController::class, 'lookup'])->name('leave-balances.lookup');
    Route::resource('leave-balances', LeaveBalanceController::class);
    Route::resource('leave-histories', LeaveHistoryController::class);

    Route::middleware('role:hr,admin')->group(function () {
        Route::resource('benefit-types', BenefitTypeController::class)
            ->only(['index', 'create', 'store', 'edit', 'update']);
        Route::patch('benefit-types/{benefit_type}/status', [BenefitTypeController::class, 'updateStatus'])
            ->name('benefit-types.update-status');
        Route::get('benefit-types/{benefit_type}/claim-form', [BenefitTypeController::class, 'downloadClaimForm'])
            ->name('benefit-types.claim-form');

        Route::get('benefit-requests/import', [BenefitRequestController::class, 'import'])
            ->name('benefit-requests.import');
        Route::get('benefit-requests/import/template', [BenefitRequestController::class, 'downloadImportTemplate'])
            ->name('benefit-requests.import.template');
        Route::post('benefit-requests/import', [BenefitRequestController::class, 'storeImport'])
            ->name('benefit-requests.import.store');
        Route::get('benefit-requests', [BenefitRequestController::class, 'index'])
            ->name('benefit-requests.index');
        Route::get('benefit-requests/create', [BenefitRequestController::class, 'create'])
            ->name('benefit-requests.create');
        Route::get('benefit-requests/export', [BenefitRequestController::class, 'export'])
            ->name('benefit-requests.export');
        Route::post('benefit-requests', [BenefitRequestController::class, 'store'])
            ->name('benefit-requests.store');
        Route::get('benefit-requests/{benefit_request}', [BenefitRequestController::class, 'show'])
            ->name('benefit-requests.show');
        Route::patch('benefit-requests/{benefit_request}', [BenefitRequestController::class, 'update'])
            ->name('benefit-requests.update');
        Route::delete('benefit-requests/{benefit_request}', [BenefitRequestController::class, 'destroy'])
            ->name('benefit-requests.destroy');
        Route::get(
            'benefit-requests/{benefit_request}/documents/{benefit_document}',
            [BenefitRequestController::class, 'downloadDocument'],
        )->name('benefit-requests.documents.download');
        Route::post('benefit-requests/{benefit_request}/approve', [BenefitRequestController::class, 'approve'])
            ->name('benefit-requests.approve');
        Route::post('benefit-requests/{benefit_request}/reject', [BenefitRequestController::class, 'reject'])
            ->name('benefit-requests.reject');
        Route::post('benefit-requests/{benefit_request}/complete', [BenefitRequestController::class, 'complete'])
            ->name('benefit-requests.complete');
    });

    Route::get('ideas', [IdeaController::class, 'index'])->name('ideas.index');
    Route::get('ideas/{idea}', [IdeaController::class, 'show'])->name('ideas.show');
    Route::post('ideas/{idea}/status', [IdeaController::class, 'updateStatus'])->name('ideas.update-status');

    Route::resource('visits', VisitWebController::class)->only(['index', 'show']);
    Route::post('visits/{visit}/approve', [VisitWebController::class, 'approve'])->name('visits.approve');
    Route::post('visits/{visit}/reject', [VisitWebController::class, 'reject'])->name('visits.reject');
    Route::post('visits/{visit}/status', [VisitWebController::class, 'updateStatus'])->name('visits.update-status');

    // Assets Management
    Route::resource('asset-categories', AssetCategoryController::class);
    Route::patch('asset-categories/{asset_category}/status', [AssetCategoryController::class, 'updateStatus'])->name('asset-categories.update-status');
    Route::resource('assets', AssetController::class);
    Route::post('assets/{asset}/assign', [AssetController::class, 'assign'])->name('assets.assign');
    Route::post('assets-assigned/{assignment}/return', [AssetController::class, 'returnAsset'])->name('assets.return');

    Route::resource('asset-requests', AssetRequestController::class)->only(['index', 'show', 'create', 'store']);
    Route::post('asset-requests/{asset_request}/approve', [AssetRequestController::class, 'approve'])->name('asset-requests.approve');
    Route::post('asset-requests/{asset_request}/reject', [AssetRequestController::class, 'reject'])->name('asset-requests.reject');
    Route::post('asset-requests/{asset_request}/status', [AssetRequestController::class, 'updateStatus'])->name('asset-requests.update-status');
    Route::post('asset-requests/{asset_request}/assign', [AssetRequestController::class, 'assignAsset'])->name('asset-requests.assign');

    // Events Module
    Route::resource('event-types', EventTypeController::class);
    Route::patch('event-types/{event_type}/status', [EventTypeController::class, 'updateStatus'])->name('event-types.update-status');
    Route::resource('events', EventController::class);

    // Rewards Module
    Route::get('rewards/template', [RewardController::class, 'downloadTemplate'])->name('rewards.template');
    Route::get('rewards/export', [RewardController::class, 'export'])->name('rewards.export');
    Route::post('rewards/bulk-import', [RewardController::class, 'bulkImport'])->name('rewards.bulk-import');
    Route::get('rewards/{reward}/download-form', [RewardController::class, 'downloadForm'])->name('rewards.download-form');
    Route::get('rewards/{reward}/download-attachment', [RewardController::class, 'downloadAttachment'])->name('rewards.download-attachment');
    Route::post('rewards/{reward}/status', [RewardController::class, 'updateStatus'])->name('rewards.update-status');
    Route::resource('rewards', RewardController::class)->only(['index', 'store', 'update', 'destroy']);
    Route::resource('reward-categories', RewardCategoryController::class);
    Route::patch('reward-categories/{reward_category}/status', [RewardCategoryController::class, 'updateStatus'])->name('reward-categories.update-status');

    // Deductions Module
    Route::get('deductions/template', [DeductionController::class, 'downloadTemplate'])->name('deductions.template');
    Route::post('deductions/bulk-import', [DeductionController::class, 'bulkImport'])->name('deductions.bulk-import');
    Route::resource('deductions', DeductionController::class)
        ->only(['index', 'create', 'store', 'edit', 'update', 'destroy']);
    Route::get('deductions/apply', [DeductionController::class, 'apply'])->name('deductions.apply');
    Route::post('deductions/apply', [DeductionController::class, 'storeRecovery'])->name('deductions.apply.store');
    Route::resource('deduction-types', DeductionTypeController::class)
        ->only(['index', 'store', 'update', 'destroy']);
    Route::patch('deduction-types/{deduction_type}/status', [DeductionTypeController::class, 'updateStatus'])
        ->name('deduction-types.update-status');

    // Monthly Salary Management
    Route::get('salaries/template', [MonthlySalaryController::class, 'downloadTemplate'])->name('salaries.template');
    Route::get('salaries/import-errors', [MonthlySalaryController::class, 'downloadErrors'])->name('salaries.import-errors');
    Route::post('salaries/import-preview', [MonthlySalaryController::class, 'importPreview'])->name('salaries.import-preview');
    Route::post('salaries/import-confirm', [MonthlySalaryController::class, 'importConfirm'])->name('salaries.import-confirm');
    Route::delete('salaries/import-preview', [MonthlySalaryController::class, 'importDiscard'])->name('salaries.import-discard');
    Route::get('salaries/copy-preview', [MonthlySalaryController::class, 'copyPreview'])->name('salaries.copy-preview');
    Route::post('salaries/copy-confirm', [MonthlySalaryController::class, 'copyConfirm'])->name('salaries.copy-confirm');
    Route::get('salaries/pending', [MonthlySalaryController::class, 'pending'])->name('salaries.pending');
    Route::post('salaries/drafts/activate', [MonthlySalaryController::class, 'activateDrafts'])
        ->middleware('role:finance,admin')
        ->name('salaries.drafts.activate');
    Route::post('salaries/import-batches/{batchId}/activate', [MonthlySalaryController::class, 'activateImportBatch'])
        ->middleware('role:finance,admin')
        ->whereUuid('batchId')
        ->name('salaries.import-batches.activate');
    Route::get('salaries/records', [MonthlySalaryController::class, 'records'])->name('salaries.records');
    Route::get('salaries/employee-history', [MonthlySalaryController::class, 'employeeHistory'])->name('salaries.employee-history');
    Route::get('salaries/comparison', [MonthlySalaryController::class, 'comparison'])->name('salaries.comparison');
    Route::get('salaries/changes', [MonthlySalaryController::class, 'changes'])->name('salaries.changes');
    Route::resource('salaries', MonthlySalaryController::class)->only(['index', 'store', 'update', 'destroy']);

    // Wallets
    Route::get('wallets/average-earnings', [WalletController::class, 'index'])->name('wallets.average-earnings');

    // Socials Module (Moderation)
    Route::get('socials/moderation', [SocialController::class, 'moderation'])->name('socials.moderation');
    Route::post('socials/{post}/status', [SocialController::class, 'updateStatus'])->name('socials.update-status');
});

require __DIR__.'/settings.php';
