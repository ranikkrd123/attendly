<?php

use App\Http\Controllers\Api\EmployeeProfileController;
use App\Http\Controllers\Api\RoleController;
use App\Http\Controllers\Api\DocumentController;
use App\Http\Controllers\Api\AssetController;
use App\Http\Controllers\Api\DirectoryController;
use App\Http\Controllers\Api\NoticeController;
use App\Http\Controllers\Api\AnnouncementController;
use App\Http\Controllers\Api\AttendanceImportController;
use App\Http\Controllers\Api\AttendanceSheetController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\CompanySettingController;
use App\Http\Controllers\Api\DashboardController;
use App\Http\Controllers\Api\DepartmentController;
use App\Http\Controllers\Api\DesignationController;
use App\Http\Controllers\Api\EmployeeController;
use App\Http\Controllers\Api\HolidayController;
use App\Http\Controllers\Api\LeaveController;
use App\Http\Controllers\Api\LeaveTypeController;
use App\Http\Controllers\Api\NotificationController;
use App\Http\Controllers\Api\PayrollAdjustmentController;
use App\Http\Controllers\Api\PayrollController;
use App\Http\Controllers\Api\PayrollSettingController;
use App\Http\Controllers\Api\PayslipController;
use App\Http\Controllers\Api\ReportController;
use App\Http\Controllers\Api\SalaryStructureController;
use App\Http\Controllers\Api\ShiftController;
use Illuminate\Support\Facades\Route;

Route::prefix('auth')->group(function () {
    Route::post('/login', [AuthController::class, 'login']);
    Route::post('/forgot-password', [AuthController::class, 'forgotPassword']);
    Route::post('/reset-password', [AuthController::class, 'resetPassword']);

    Route::middleware('auth:sanctum')->group(function () {
        Route::get('/user', [AuthController::class, 'user']);
        Route::put('/password', [AuthController::class, 'changePassword']);
        Route::post('/logout', [AuthController::class, 'logout']);
    });
});

Route::middleware('auth:sanctum')->group(function () {
    Route::get('/health', fn () => response()->json([
        'status' => 'ok',
        'app' => config('app.name'),
    ]));

    Route::get('/dashboard', [DashboardController::class, 'index']);

    Route::get('/shifts', [ShiftController::class, 'index']);
    Route::get('/leave-types', [LeaveTypeController::class, 'index']);
    Route::get('/holidays', [HolidayController::class, 'index']);

    Route::get('attendance/my', [AttendanceSheetController::class, 'myAttendance']);

    Route::get('leave/my', [LeaveController::class, 'myLeave']);
    Route::post('leave/requests', [LeaveController::class, 'store']);

    // Payslips: employees see their own (locked); admin access enforced in controller.
    Route::get('payslips/my', [PayslipController::class, 'my']);
    Route::get('payslips/{payslip}', [PayslipController::class, 'show']);
    Route::get('payslips/{payslip}/pdf', [PayslipController::class, 'pdf']);

    // Notifications (all authenticated users).
    Route::get('notifications', [NotificationController::class, 'index']);
    Route::get('notifications/poll', [NotificationController::class, 'poll']);
    Route::get('notifications/unread-count', [NotificationController::class, 'unreadCount']);
    Route::post('notifications/{notification}/read', [NotificationController::class, 'markRead']);
    Route::post('notifications/read-all', [NotificationController::class, 'markAllRead']);

    Route::get('settings/branding', [CompanySettingController::class, 'branding']);

    Route::get('announcements', [AnnouncementController::class, 'index']);
    Route::get('announcements/attachments/{attachment}/download', [AnnouncementController::class, 'downloadAttachment']);

    Route::get('notices/options', [NoticeController::class, 'options']);
    Route::get('notices', [NoticeController::class, 'index']);
    Route::get('notices/attachments/{attachment}/download', [NoticeController::class, 'downloadAttachment']);

    Route::get('directory/stats', [DirectoryController::class, 'stats']);
    Route::get('directory/filters', [DirectoryController::class, 'filters']);
    Route::get('directory/org-chart', [DirectoryController::class, 'orgChart']);
    Route::get('directory', [DirectoryController::class, 'index']);
    Route::get('directory/{employee}', [DirectoryController::class, 'show']);

    Route::get('assets/my', [AssetController::class, 'myAssets']);

    Route::get('documents/my', [DocumentController::class, 'myDocuments']);

    Route::get('profile/me', [EmployeeProfileController::class, 'show']);
    Route::put('profile/contact', [EmployeeProfileController::class, 'updateContact']);
    Route::post('profile/documents/{category}', [EmployeeProfileController::class, 'uploadDocument']);
    Route::get('profile/documents/{category}/download', [EmployeeProfileController::class, 'downloadOwnDocument']);
    Route::get('employees/{employee}/profile-photo', [EmployeeProfileController::class, 'profilePhoto']);

    Route::middleware('admin')->group(function () {
        Route::get('documents/stats', [DocumentController::class, 'stats']);
        Route::get('documents/options', [DocumentController::class, 'options']);
        Route::get('documents', [DocumentController::class, 'index']);
        Route::post('documents', [DocumentController::class, 'store']);
        Route::match(['put', 'post'], 'documents/{document}', [DocumentController::class, 'update']);
        Route::delete('documents/{document}', [DocumentController::class, 'destroy']);
    });

    Route::get('documents/{document}/download', [DocumentController::class, 'download']);
    Route::get('documents/{document}', [DocumentController::class, 'show']);

    Route::middleware('admin')->group(function () {
        Route::get('assets/stats', [AssetController::class, 'stats']);
        Route::get('assets/options', [AssetController::class, 'options']);
        Route::get('assets', [AssetController::class, 'index']);
        Route::post('assets', [AssetController::class, 'store']);
        Route::get('assets/{asset}', [AssetController::class, 'show']);
        Route::put('assets/{asset}', [AssetController::class, 'update']);
        Route::delete('assets/{asset}', [AssetController::class, 'destroy']);
        Route::post('assets/{asset}/assign', [AssetController::class, 'assign']);
        Route::post('assets/{asset}/return', [AssetController::class, 'returnAsset']);

        Route::get('notices/stats', [NoticeController::class, 'stats']);
        Route::post('notices', [NoticeController::class, 'store']);
        Route::match(['put', 'post'], 'notices/{notice}', [NoticeController::class, 'update']);
        Route::delete('notices/{notice}', [NoticeController::class, 'destroy']);
        Route::delete('notices/{notice}/attachments/{attachment}', [NoticeController::class, 'destroyAttachment']);

        Route::get('announcements/stats', [AnnouncementController::class, 'stats']);
        Route::post('announcements', [AnnouncementController::class, 'store']);
        Route::match(['put', 'post'], 'announcements/{announcement}', [AnnouncementController::class, 'update']);
        Route::delete('announcements/{announcement}', [AnnouncementController::class, 'destroy']);
        Route::delete('announcements/{announcement}/attachments/{attachment}', [AnnouncementController::class, 'destroyAttachment']);
        Route::apiResource('departments', DepartmentController::class);
        Route::apiResource('designations', DesignationController::class);
        Route::get('employees/form-data', [EmployeeController::class, 'formData']);
        Route::get('employees/stats', [EmployeeController::class, 'stats']);
        Route::get('employees/{employee}/profile', [EmployeeProfileController::class, 'adminShow']);
        Route::apiResource('employees', EmployeeController::class);

        Route::get('attendance/imports', [AttendanceImportController::class, 'index']);
        Route::post('attendance/imports/preview', [AttendanceImportController::class, 'preview']);
        Route::post('attendance/imports/{import}/confirm', [AttendanceImportController::class, 'confirm']);

        Route::get('attendance/sheet', [AttendanceSheetController::class, 'sheet']);
        Route::get('attendance/export', [AttendanceSheetController::class, 'export']);
        Route::post('attendance/daily/ensure', [AttendanceSheetController::class, 'ensureDaily']);
        Route::get('attendance/daily/{daily}', [AttendanceSheetController::class, 'dailyDetail']);
        Route::put('attendance/daily/{daily}', [AttendanceSheetController::class, 'updateDaily']);

        Route::post('holidays', [HolidayController::class, 'store']);
        Route::post('holidays/import', [HolidayController::class, 'import']);
        Route::put('holidays/{holiday}', [HolidayController::class, 'update']);
        Route::delete('holidays/{holiday}', [HolidayController::class, 'destroy']);

        Route::apiResource('leave-types', LeaveTypeController::class)->except(['index', 'show']);

        Route::get('leave/requests', [LeaveController::class, 'index']);
        Route::put('leave/requests/{leaveRequest}/approve', [LeaveController::class, 'approve']);
        Route::put('leave/requests/{leaveRequest}/reject', [LeaveController::class, 'reject']);

        // Salary structures
        Route::get('salary-structures', [SalaryStructureController::class, 'index']);
        Route::get('salary-structures/employee/{employee}', [SalaryStructureController::class, 'show']);
        Route::post('salary-structures/employee/{employee}', [SalaryStructureController::class, 'store']);
        Route::put('salary-structures/{salaryStructure}', [SalaryStructureController::class, 'update']);
        Route::delete('salary-structures/{salaryStructure}', [SalaryStructureController::class, 'destroy']);

        // Reports
        Route::get('reports/attendance', [ReportController::class, 'attendance']);
        Route::get('reports/attendance/export', [ReportController::class, 'exportAttendance']);
        Route::get('reports/attendance/pdf', [ReportController::class, 'pdfAttendance']);
        Route::get('reports/leave', [ReportController::class, 'leave']);
        Route::get('reports/leave/export', [ReportController::class, 'exportLeave']);
        Route::get('reports/leave/pdf', [ReportController::class, 'pdfLeave']);
        Route::get('reports/payroll', [ReportController::class, 'payroll']);
        Route::get('reports/payroll/export', [ReportController::class, 'exportPayroll']);
        Route::get('reports/payroll/pdf', [ReportController::class, 'pdfPayroll']);
        Route::get('reports/saved', [ReportController::class, 'savedIndex']);
        Route::post('reports/saved', [ReportController::class, 'savedStore']);
        Route::delete('reports/saved/{savedReport}', [ReportController::class, 'savedDestroy']);

        // Payroll statutory settings + monthly adjustments (bonus / one-off)
        Route::get('payroll/settings', [PayrollSettingController::class, 'show']);
        Route::put('payroll/settings', [PayrollSettingController::class, 'update']);
        Route::get('payroll/adjustments', [PayrollAdjustmentController::class, 'index']);
        Route::post('payroll/adjustments', [PayrollAdjustmentController::class, 'store']);
        Route::delete('payroll/adjustments/{payrollAdjustment}', [PayrollAdjustmentController::class, 'destroy']);

        // Payroll runs
        Route::get('payroll/runs', [PayrollController::class, 'index']);
        Route::post('payroll/runs', [PayrollController::class, 'store']);
        Route::get('payroll/runs/{payrollRun}', [PayrollController::class, 'show']);
        Route::get('payroll/runs/{payrollRun}/bank-advice', [PayrollController::class, 'bankAdvice']);
        Route::post('payroll/runs/{payrollRun}/lock', [PayrollController::class, 'lock']);
        Route::delete('payroll/runs/{payrollRun}', [PayrollController::class, 'destroy']);

        // System settings
        Route::get('settings', [CompanySettingController::class, 'show']);
        Route::get('settings/options', [CompanySettingController::class, 'options']);
        Route::put('settings', [CompanySettingController::class, 'update']);

        // Roles & permissions
        Route::get('roles/stats', [RoleController::class, 'stats']);
        Route::get('roles/permissions', [RoleController::class, 'permissionCatalog']);
        Route::get('roles/users', [RoleController::class, 'users']);
        Route::put('roles/users/{user}', [RoleController::class, 'assignUser']);
        Route::get('roles', [RoleController::class, 'index']);
        Route::post('roles', [RoleController::class, 'store']);
        Route::get('roles/{role}', [RoleController::class, 'show']);
        Route::put('roles/{role}', [RoleController::class, 'update']);
        Route::delete('roles/{role}', [RoleController::class, 'destroy']);
    });

    Route::get('announcements/{announcement}', [AnnouncementController::class, 'show']);
    Route::get('notices/{notice}', [NoticeController::class, 'show']);
});
