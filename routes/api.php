<?php

use App\Http\Controllers\Api\V1\AssetController;
use App\Http\Controllers\Api\V1\AssetDashboardController;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\BenefitController;
use App\Http\Controllers\Api\V1\DashboardController;
use App\Http\Controllers\Api\V1\DeductionController;
use App\Http\Controllers\Api\V1\DepartmentController;
use App\Http\Controllers\Api\V1\DocumentController;
use App\Http\Controllers\Api\V1\EmployeeController;
use App\Http\Controllers\Api\V1\EventController;
use App\Http\Controllers\Api\V1\HomeController;
use App\Http\Controllers\Api\V1\HrBenefitController;
use App\Http\Controllers\Api\V1\HrHomeController;
use App\Http\Controllers\Api\V1\HrLeaveBalanceController;
use App\Http\Controllers\Api\V1\HrLeaveController;
use App\Http\Controllers\Api\V1\HrLetterRequestController;
use App\Http\Controllers\Api\V1\HrNotificationController;
use App\Http\Controllers\Api\V1\IdeaController;
use App\Http\Controllers\Api\V1\LeaveController;
use App\Http\Controllers\Api\V1\NotificationController;
use App\Http\Controllers\Api\V1\RewardController;
use App\Http\Controllers\Api\V1\SalaryController;
use App\Http\Controllers\Api\V1\SocialController;
use App\Http\Controllers\Api\V1\VisitController;
use App\Http\Controllers\Api\V1\WalletController;
use App\Http\Controllers\Api\V1\WorkFromHomeController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function () {
    Route::post('login', [AuthController::class, 'login'])
        ->middleware('throttle:6,1')
        ->name('api.v1.login');

    Route::middleware('auth:sanctum')->group(function () {
        Route::get('dashboard', [DashboardController::class, 'index'])->name('api.v1.dashboard');
        Route::get('wallet', [WalletController::class, 'index'])->name('api.v1.wallet');
        Route::get('home', [HomeController::class, 'index'])->name('api.v1.home');
        Route::get('me', [AuthController::class, 'me'])->name('api.v1.me');
        Route::match(['put', 'patch'], 'me', [AuthController::class, 'updateMe'])->name('api.v1.me.update');
        Route::post('logout', [AuthController::class, 'logout'])->name('api.v1.logout');

        // Notifications & FCM Device Tokens (Employee Mobile App)
        Route::get('notifications', [NotificationController::class, 'index'])->name('api.v1.notifications.index');
        Route::get('notifications/meta', [NotificationController::class, 'meta'])->name('api.v1.notifications.meta');
        // Route::get('notifications/unread-count', [NotificationController::class, 'unreadCount'])->name('api.v1.notifications.unread-count');
        Route::post('notifications/read-all', [NotificationController::class, 'markAllAsRead'])->name('api.v1.notifications.read-all');
        Route::post('notifications/{id}/read', [NotificationController::class, 'markAsRead'])->name('api.v1.notifications.read');
        // Route::post('device-tokens', [NotificationController::class, 'registerDeviceToken'])->name('api.v1.device-tokens.store');
        // Route::delete('device-tokens', [NotificationController::class, 'unregisterDeviceToken'])->name('api.v1.device-tokens.destroy');

        // Benefits Endpoints (Employee Mobile App)
        Route::get('benefits', [BenefitController::class, 'index'])->name('api.v1.benefits.index');
        Route::get('benefits/statuses', [BenefitController::class, 'statuses'])->name('api.v1.benefits.statuses');
        Route::get('benefits/types/{benefitType}/claim-form', [BenefitController::class, 'claimForm'])
            ->name('api.v1.benefits.types.claim-form');
        Route::get('benefits/requests', [BenefitController::class, 'requests'])->name('api.v1.benefits.requests.index');
        Route::post('benefits/requests', [BenefitController::class, 'store'])->name('api.v1.benefits.requests.store');
        Route::get('benefits/requests/{id}', [BenefitController::class, 'show'])
            ->whereNumber('id')
            ->name('api.v1.benefits.requests.show');
        Route::get('benefits/requests/{benefitRequest}/documents/{benefitDocument}', [BenefitController::class, 'downloadDocument'])
            ->whereNumber(['benefitRequest', 'benefitDocument'])
            ->name('api.v1.benefits.documents.download');

        // Departments Endpoints
        Route::get('departments', [DepartmentController::class, 'index'])->name('api.v1.departments.index');
        Route::get('departments/{id}', [DepartmentController::class, 'show'])->name('api.v1.departments.show');

        // Employees Endpoints
        Route::get('employees', [EmployeeController::class, 'index'])->name('api.v1.employees.index');
        Route::get('employees/{id}', [EmployeeController::class, 'show'])->name('api.v1.employees.show');

        Route::get('ideas', [IdeaController::class, 'index'])->name('api.v1.ideas.index');
        Route::post('ideas', [IdeaController::class, 'store'])->name('api.v1.ideas.store');

        Route::get('leaves', [LeaveController::class, 'index'])->name('api.v1.leaves.index');
        Route::get('leaves/meta', [LeaveController::class, 'meta'])->name('api.v1.leaves.meta');
        Route::post('leaves/validate', [LeaveController::class, 'validateForm'])->name('api.v1.leaves.validate');
        Route::get('leaves/festivals', [LeaveController::class, 'festivals'])->name('api.v1.leaves.festivals');
        Route::get('leaves/holidays', [LeaveController::class, 'festivals'])->name('api.v1.leaves.holidays');
        Route::post('leaves', [LeaveController::class, 'store'])->name('api.v1.leaves.store');
        Route::match(['put', 'patch'], 'leaves/{id}', [LeaveController::class, 'update'])->name('api.v1.leaves.update');
        Route::get('leaves/{id}', [LeaveController::class, 'show'])->name('api.v1.leaves.show');
        Route::get('wfh/schedules', [WorkFromHomeController::class, 'index'])->name('api.v1.wfh.schedules.index');

        // Documents Endpoints (Figma Mobile App)
        Route::get('documents/categories', [DocumentController::class, 'categories'])->name('api.v1.documents.categories');
        Route::get('documents/types', [DocumentController::class, 'types'])->name('api.v1.documents.types');
        Route::get('documents/types/{document_type}/blank-form', [DocumentController::class, 'blankForm'])->name('api.v1.documents.blank-form');
        Route::get('documents', [DocumentController::class, 'index'])->name('api.v1.documents.index');
        Route::post('documents', [DocumentController::class, 'store'])->name('api.v1.documents.store');
        Route::get('document-reminders/filters', [DocumentController::class, 'reminderFilters'])->name('api.v1.document-reminders.filters');
        Route::get('document-reminders', [DocumentController::class, 'reminders'])->name('api.v1.document-reminders.index');
        Route::get('documents/policies', [DocumentController::class, 'policies'])->name('api.v1.documents.policies');
        Route::get('documents/letters', [DocumentController::class, 'letters'])->name('api.v1.documents.letters');
        Route::post('documents/letters', [DocumentController::class, 'requestLetter'])->name('api.v1.documents.request-letter');
        Route::get('documents/letters/{id}', [DocumentController::class, 'letterDetails'])->name('api.v1.documents.letter-details');
        Route::get('documents/{id}', [DocumentController::class, 'show'])->name('api.v1.documents.show');
        Route::put('documents/{id}', [DocumentController::class, 'update'])->name('api.v1.documents.update');

        // Visits Endpoints
        Route::get('visits', [VisitController::class, 'index'])->name('api.v1.visits.index');
        Route::post('visits', [VisitController::class, 'store'])->name('api.v1.visits.store');
        Route::get('visits/today', [VisitController::class, 'today'])->name('api.v1.visits.today');
        Route::get('visits/{visit}', [VisitController::class, 'show'])->name('api.v1.visits.show');
        Route::post('visits/{visit}/approve', [VisitController::class, 'approve'])->name('api.v1.visits.approve');
        Route::post('visits/{visit}/reject', [VisitController::class, 'reject'])->name('api.v1.visits.reject');
        Route::post('visits/{visit}/status', [VisitController::class, 'updateStatus'])->name('api.v1.visits.status');

        // Assets Endpoints (Employee & Admin/HR)
        Route::get('assets', [AssetController::class, 'index'])->name('api.v1.assets.index');
        Route::get('assets/my-assigned', [AssetController::class, 'assignedDropdown'])->name('api.v1.assets.my-assigned');
        Route::get('assets/categories', [AssetController::class, 'categories'])->name('api.v1.assets.categories');
        Route::get('assets/requests', [AssetController::class, 'requests'])->name('api.v1.assets.requests');
        Route::post('assets/requests', [AssetController::class, 'submitRequest'])->name('api.v1.assets.submit-request');
        Route::get('assets/requests/{asset_request}', [AssetController::class, 'requestDetails'])->name('api.v1.assets.requests.show');
        // Route::post('assets/requests/{asset_request}/approve', [AssetController::class, 'approveRequest'])->name('api.v1.assets.requests.approve');
        // Route::post('assets/requests/{asset_request}/reject', [AssetController::class, 'rejectRequest'])->name('api.v1.assets.requests.reject');
        // Route::post('assets/requests/{asset_request}/status', [AssetController::class, 'updateRequestStatus'])->name('api.v1.assets.requests.status');
        // Route::post('assets/requests/{asset_request}/assign', [AssetController::class, 'assignRequestAsset'])->name('api.v1.assets.requests.assign');
        Route::get('assets/{asset}', [AssetController::class, 'show'])->name('api.v1.assets.show');
        // Route::post('assets/{asset}/assign', [AssetController::class, 'assign'])->name('api.v1.assets.assign');
        // Route::post('assets/{asset}/return', [AssetController::class, 'returnAsset'])->name('api.v1.assets.return');

        // Events Endpoints
        Route::get('events', [EventController::class, 'index'])->name('api.v1.events.index');
        Route::get('events/today', [EventController::class, 'today'])->name('api.v1.events.today');
        Route::get('events/types', [EventController::class, 'types'])->name('api.v1.events.types');
        Route::post('events', [EventController::class, 'store'])->name('api.v1.events.store');
        Route::get('events/{id}', [EventController::class, 'show'])->name('api.v1.events.show');

        // Rewards Endpoints
        Route::get('rewards/statuses', [RewardController::class, 'statuses'])->name('api.v1.rewards.statuses');
        Route::get('rewards/categories', [RewardController::class, 'categories'])->name('api.v1.rewards.categories');
        Route::get('rewards/summary', [RewardController::class, 'summary'])->name('api.v1.rewards.summary');
        Route::get('rewards/achievers', [RewardController::class, 'achievers'])->name('api.v1.rewards.achievers');
        Route::get('rewards/recognition', [RewardController::class, 'recognition'])->name('api.v1.rewards.recognition');
        Route::get('rewards', [RewardController::class, 'index'])->name('api.v1.rewards.index');
        Route::post('rewards', [RewardController::class, 'store'])->name('api.v1.rewards.store');
        Route::get('rewards/{id}', [RewardController::class, 'show'])->name('api.v1.rewards.show');

        // Employee monthly salary history (read-only, scoped to the authenticated employee).
        Route::get('salary', [SalaryController::class, 'index'])->name('api.v1.salary.index');

        // Deductions Endpoints (Employee Self-Service)
        Route::get('deductions/statuses', [DeductionController::class, 'statuses'])->name('api.v1.deductions.statuses');
        Route::get('deductions/types', [DeductionController::class, 'types'])->name('api.v1.deductions.types');
        Route::get('deductions', [DeductionController::class, 'index'])->name('api.v1.deductions.index');
        Route::get('deductions/{id}', [DeductionController::class, 'show'])->whereNumber('id')->name('api.v1.deductions.show');

        // Socials Endpoints
        Route::get('socials', [SocialController::class, 'index'])->name('api.v1.socials.index');
        Route::post('socials', [SocialController::class, 'store'])->name('api.v1.socials.store');
        Route::match(['put', 'patch', 'post'], 'socials/{post}', [SocialController::class, 'update'])->name('api.v1.socials.update');
        Route::delete('socials/{post}', [SocialController::class, 'destroy'])->name('api.v1.socials.destroy');
        Route::delete('socials/{post}/media/{media}', [SocialController::class, 'destroyMedia'])->name('api.v1.socials.media.destroy');
        Route::post('socials/{post}/react', [SocialController::class, 'react'])->name('api.v1.socials.react');
        Route::delete('socials/{post}/react', [SocialController::class, 'unreact'])->name('api.v1.socials.react.destroy');
    });
});

// HR benefits administration (HR and admin only, matching the web module)
Route::middleware(['auth:sanctum', 'role:hr,admin'])
    ->prefix('v1/hr/benefits')
    ->name('api.v1.hr.benefits.')
    ->group(function () {
        Route::get('organisations', [HrBenefitController::class, 'organisations'])->name('organisations');

        Route::get('types', [HrBenefitController::class, 'types'])->name('types.index');
        Route::post('types', [HrBenefitController::class, 'storeType'])->name('types.store');
        Route::get('types/{benefitType}', [HrBenefitController::class, 'showType'])
            ->whereNumber('benefitType')
            ->name('types.show');
        Route::match(['put', 'patch', 'post'], 'types/{benefitType}', [HrBenefitController::class, 'updateType'])
            ->whereNumber('benefitType')
            ->name('types.update');
        Route::post('types/{benefitType}/status', [HrBenefitController::class, 'updateTypeStatus'])
            ->whereNumber('benefitType')
            ->name('types.status');
        Route::get('types/{benefitType}/claim-form', [HrBenefitController::class, 'downloadClaimForm'])
            ->whereNumber('benefitType')
            ->name('types.claim-form');

        Route::get('employees/{employee}/eligible-types', [HrBenefitController::class, 'eligibleTypes'])
            ->whereNumber('employee')
            ->name('employees.eligible-types');

        Route::get('requests/import/template', [HrBenefitController::class, 'downloadImportTemplate'])
            ->name('requests.import.template');
        Route::post('requests/import', [HrBenefitController::class, 'import'])->name('requests.import');
        Route::get('requests', [HrBenefitController::class, 'requests'])->name('requests.index');
        Route::post('requests', [HrBenefitController::class, 'storeRequest'])->name('requests.store');
        Route::get('requests/{benefitRequest}', [HrBenefitController::class, 'showRequest'])
            ->whereNumber('benefitRequest')
            ->name('requests.show');
        Route::post('requests/{benefitRequest}/approve', [HrBenefitController::class, 'approve'])
            ->whereNumber('benefitRequest')
            ->name('requests.approve');
        Route::post('requests/{benefitRequest}/reject', [HrBenefitController::class, 'reject'])
            ->whereNumber('benefitRequest')
            ->name('requests.reject');
        Route::post('requests/{benefitRequest}/complete', [HrBenefitController::class, 'complete'])
            ->whereNumber('benefitRequest')
            ->name('requests.complete');
        Route::get('requests/{benefitRequest}/documents/{benefitDocument}', [HrBenefitController::class, 'downloadDocument'])
            ->whereNumber(['benefitRequest', 'benefitDocument'])
            ->name('requests.documents.download');
    });

Route::middleware(['auth:sanctum', 'role:hr,admin'])->prefix('v1/hr/wfh')->group(function () {
    Route::get('schedules', [WorkFromHomeController::class, 'hrIndex'])->name('api.v1.hr.wfh.schedules.index');
    Route::post('schedules', [WorkFromHomeController::class, 'store'])->name('api.v1.hr.wfh.schedules.store');
    Route::patch('schedules/{schedule}/status', [WorkFromHomeController::class, 'updateStatus'])
        ->name('api.v1.hr.wfh.schedules.update-status');
    Route::get('requests', [WorkFromHomeController::class, 'requestsIndex'])->name('api.v1.hr.wfh.requests.index');
    Route::post('apply', [WorkFromHomeController::class, 'apply'])->name('api.v1.hr.wfh.apply');
    Route::get('requests/{id}', [WorkFromHomeController::class, 'requestsShow'])->name('api.v1.hr.wfh.requests.show');
    Route::post('requests/{id}/approve', [WorkFromHomeController::class, 'approveRequest'])->name('api.v1.hr.wfh.requests.approve');
    Route::post('requests/{id}/reject', [WorkFromHomeController::class, 'rejectRequest'])->name('api.v1.hr.wfh.requests.reject');
});

// HR APIs
Route::middleware(['auth:sanctum', 'role:hr,admin,finance'])->prefix('v1/hr')->group(function () {
    Route::get('home', [HrHomeController::class, 'index'])->name('api.v1.hr.home');

    // Assets dashboard for HR
    Route::get('assets/dashboard', [AssetDashboardController::class, 'index'])->name('api.v1.hr.assets.dashboard');
    Route::get('assets/', [AssetController::class, 'listAssets'])->name('api.v1.hr.assets.index');
    Route::put('events/{event}', [EventController::class, 'update'])->name('api.v1.hr.events.update');
    Route::delete('events/{event}', [EventController::class, 'destroy'])->name('api.v1.hr.events.destroy');

    // --
    // HR API duplicates
    // Mirrored from the general API; the original employee endpoints remain available.

    // Departments
    Route::get('departments', [DepartmentController::class, 'index'])->name('api.v1.hr.departments.index');
    Route::get('departments/{id}', [DepartmentController::class, 'show'])->name('api.v1.hr.departments.show');

    // Employees
    Route::get('employees', [EmployeeController::class, 'index'])->name('api.v1.hr.employees.index');
    Route::get('employees/{id}', [EmployeeController::class, 'show'])->name('api.v1.hr.employees.show');
    Route::match(['put', 'patch'], 'employees/{id}', [EmployeeController::class, 'update'])->name('api.v1.hr.employees.update');

    // Ideas
    Route::get('ideas', [IdeaController::class, 'index'])->name('api.v1.hr.ideas.index');
    Route::post('ideas', [IdeaController::class, 'store'])->name('api.v1.hr.ideas.store');

    // Leaves
    Route::name('api.v1.hr.leaves.')->group(function () {
        Route::get('leaves', [LeaveController::class, 'hrIndex'])->name('index');
        Route::get('leaves/meta', [LeaveController::class, 'meta'])->name('meta');
        Route::post('leaves/validate', [LeaveController::class, 'validateForm'])->name('validate');
        Route::get('leaves/festivals', [LeaveController::class, 'festivals'])->name('festivals');
        Route::get('leaves/holidays', [LeaveController::class, 'festivals'])->name('holidays');
        Route::post('leaves/apply', [HrLeaveController::class, 'apply'])->name('apply');
        Route::post('leaves/{id}/approve', [HrLeaveController::class, 'approve'])->whereNumber('id')->name('approve');
        Route::post('leaves/{id}/reject', [HrLeaveController::class, 'reject'])->whereNumber('id')->name('reject');
        Route::get('leaves/{id}', [LeaveController::class, 'show'])->name('show');
    });

    // Add manual leave balances (HR and Admin only, narrower than the group's hr,admin,finance)
    Route::middleware('role:hr,admin')->group(function () {
        Route::post('leave-balances', [HrLeaveBalanceController::class, 'store'])->name('api.v1.hr.leave-balances.store');
    });

    // Documents
    Route::get('documents/categories', [DocumentController::class, 'categories'])->name('api.v1.hr.documents.categories');
    Route::get('documents/types', [DocumentController::class, 'hrTypes'])->name('api.v1.hr.documents.types');
    Route::get('documents/types/{document_type}/blank-form', [DocumentController::class, 'blankForm'])->name('api.v1.hr.documents.blank-form');
    Route::get('documents', [DocumentController::class, 'hrIndex'])->name('api.v1.hr.documents.index');
    Route::post('documents', [DocumentController::class, 'hrStore'])->name('api.v1.hr.documents.store');
    Route::post('documents/{id}/status', [DocumentController::class, 'updateHrStatus'])->name('api.v1.hr.documents.status');
    Route::get('document-reminders/filters', [DocumentController::class, 'reminderFilters'])->name('api.v1.hr.document-reminders.filters');
    Route::get('document-reminders', [DocumentController::class, 'hrReminders'])->name('api.v1.hr.document-reminders.index');
    Route::get('documents/policies', [DocumentController::class, 'policies'])->name('api.v1.hr.documents.policies');
    Route::get('documents/letters', [HrLetterRequestController::class, 'index'])->name('api.v1.hr.documents.letters');
    Route::get('documents/letters/{id}', [HrLetterRequestController::class, 'show'])->name('api.v1.hr.documents.letter-details');
    Route::post('documents/letters/{id}/approve', [HrLetterRequestController::class, 'approve'])->name('api.v1.hr.documents.letters.approve');
    Route::post('documents/letters/{id}/reject', [HrLetterRequestController::class, 'reject'])->name('api.v1.hr.documents.letters.reject');
    Route::get('documents/{id}', [DocumentController::class, 'hrShow'])->name('api.v1.hr.documents.show');
    Route::put('documents/{id}', [DocumentController::class, 'updateHrDocument'])->name('api.v1.hr.documents.update');

    // Visits
    Route::get('visits', [VisitController::class, 'index'])->name('api.v1.hr.visits.index');
    Route::post('visits', [VisitController::class, 'store'])->name('api.v1.hr.visits.store');
    Route::get('visits/today', [VisitController::class, 'today'])->name('api.v1.hr.visits.today');
    Route::get('visits/{visit}', [VisitController::class, 'show'])->name('api.v1.hr.visits.show');
    Route::post('visits/{visit}/approve', [VisitController::class, 'approve'])->name('api.v1.hr.visits.approve');
    Route::post('visits/{visit}/reject', [VisitController::class, 'reject'])->name('api.v1.hr.visits.reject');
    Route::post('visits/{visit}/status', [VisitController::class, 'updateStatus'])->name('api.v1.hr.visits.status');

    // Assets (the existing HR inventory endpoint owns GET /assets)
    Route::get('assets/my-assigned', [AssetController::class, 'assignedDropdown'])->name('api.v1.hr.assets.my-assigned');
    Route::get('assets/categories', [AssetController::class, 'categories'])->name('api.v1.hr.assets.categories');
    Route::get('assets/requests', [AssetController::class, 'requests'])->name('api.v1.hr.assets.requests');
    Route::post('assets/requests', [AssetController::class, 'submitRequest'])->name('api.v1.hr.assets.submit-request');
    Route::get('assets/requests/{asset_request}', [AssetController::class, 'requestDetails'])->name('api.v1.hr.assets.requests.show');
    Route::post('assets/requests/{asset_request}/approve', [AssetController::class, 'approveRequest'])->name('api.v1.hr.assets.requests.approve');
    Route::post('assets/requests/{asset_request}/reject', [AssetController::class, 'rejectRequest'])->name('api.v1.hr.assets.requests.reject');
    Route::post('assets/requests/{asset_request}/status', [AssetController::class, 'updateRequestStatus'])->name('api.v1.hr.assets.requests.status');
    Route::post('assets/requests/{asset_request}/assign', [AssetController::class, 'assignRequestAsset'])->name('api.v1.hr.assets.requests.assign');
    Route::get('assets/{asset}', [AssetController::class, 'show'])->name('api.v1.hr.assets.show');
    Route::post('assets/{asset}/assign', [AssetController::class, 'assign'])->name('api.v1.hr.assets.assign');
    Route::post('assets/{asset}/return', [AssetController::class, 'returnAsset'])->name('api.v1.hr.assets.return');

    // Events
    Route::get('events', [EventController::class, 'index'])->name('api.v1.hr.events.index');
    Route::get('events/today', [EventController::class, 'today'])->name('api.v1.hr.events.today');
    Route::get('events/types', [EventController::class, 'types'])->name('api.v1.hr.events.types');
    Route::post('events', [EventController::class, 'store'])->name('api.v1.hr.events.store');
    Route::get('events/{id}', [EventController::class, 'show'])->name('api.v1.hr.events.show');

    // Rewards
    Route::get('rewards/categories', [RewardController::class, 'categories'])->name('api.v1.hr.rewards.categories');
    Route::get('rewards/recognition', [RewardController::class, 'recognition'])->name('api.v1.hr.rewards.recognition');
    Route::get('rewards/template', [RewardController::class, 'downloadTemplate'])->name('api.v1.hr.rewards.template');
    Route::post('rewards/bulk-import', [RewardController::class, 'bulkImport'])->name('api.v1.hr.rewards.bulk-import');
    Route::get('rewards', [RewardController::class, 'hrIndex'])->name('api.v1.hr.rewards.index');
    Route::post('rewards', [RewardController::class, 'hrStore'])->name('api.v1.hr.rewards.store');
    Route::get('rewards/{id}', [RewardController::class, 'hrShow'])->name('api.v1.hr.rewards.show');
    Route::post('rewards/{id}/status', [RewardController::class, 'updateHrStatus'])->name('api.v1.hr.rewards.status');

    // Deductions (HR & Finance)
    Route::get('deductions/statuses', [DeductionController::class, 'statuses'])->name('api.v1.hr.deductions.statuses');
    Route::get('deductions/types', [DeductionController::class, 'types'])->name('api.v1.hr.deductions.types');
    Route::get('deductions', [DeductionController::class, 'hrIndex'])->name('api.v1.hr.deductions.index');
    Route::post('deductions', [DeductionController::class, 'hrStore'])->name('api.v1.hr.deductions.store');
    Route::post('deductions/recover', [DeductionController::class, 'hrRecover'])->name('api.v1.hr.deductions.recover');
    Route::get('deductions/{id}', [DeductionController::class, 'hrShow'])->whereNumber('id')->name('api.v1.hr.deductions.show');
    Route::match(['put', 'patch'], 'deductions/{id}', [DeductionController::class, 'hrUpdate'])->whereNumber('id')->name('api.v1.hr.deductions.update');

    // Socials
    Route::get('socials', [SocialController::class, 'index'])->name('api.v1.hr.socials.index');
    Route::post('socials', [SocialController::class, 'store'])->name('api.v1.hr.socials.store');
    Route::match(['put', 'patch', 'post'], 'socials/{post}', [SocialController::class, 'update'])->name('api.v1.hr.socials.update');
    Route::delete('socials/{post}', [SocialController::class, 'destroy'])->name('api.v1.hr.socials.destroy');
    Route::delete('socials/{post}/media/{media}', [SocialController::class, 'destroyMedia'])->name('api.v1.hr.socials.media.destroy');
    Route::post('socials/{post}/react', [SocialController::class, 'react'])->name('api.v1.hr.socials.react');
    Route::delete('socials/{post}/react', [SocialController::class, 'unreact'])->name('api.v1.hr.socials.react.destroy');

    // Role-scoped HR/Admin/Finance Notifications
    Route::get('notifications', [HrNotificationController::class, 'index'])->name('api.v1.hr.notifications.index');
    Route::get('notifications/meta', [HrNotificationController::class, 'meta'])->name('api.v1.hr.notifications.meta');
    Route::get('notifications/unread-count', [HrNotificationController::class, 'unreadCount'])->name('api.v1.hr.notifications.unread-count');
    Route::post('notifications/read-all', [HrNotificationController::class, 'markAllAsRead'])->name('api.v1.hr.notifications.read-all');
    Route::post('notifications/{id}/read', [HrNotificationController::class, 'markAsRead'])->name('api.v1.hr.notifications.read');
});
