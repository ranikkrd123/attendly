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
use App\Http\Controllers\Api\AuditLogController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\CompanySettingController;
use App\Http\Controllers\Api\DashboardController;
use App\Http\Controllers\Api\DepartmentController;
use App\Http\Controllers\Api\DesignationController;
use App\Http\Controllers\Api\EmployeeController;
use App\Http\Controllers\Api\GpsAttendanceController;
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
    Route::post('/forgot-password', [AuthController::class, 'forgotPassword'])->middleware('throttle:password-reset');
    Route::post('/reset-password', [AuthController::class, 'resetPassword'])->middleware('throttle:password-reset');

    Route::middleware(['auth:sanctum', 'active'])->group(function () {
        Route::get('/user', [AuthController::class, 'user']);
        Route::put('/password', [AuthController::class, 'changePassword']);
        Route::post('/logout', [AuthController::class, 'logout']);
    });
});

Route::middleware(['auth:sanctum', 'active'])->group(function () {
    Route::get('/health', fn () => response()->json([
        'status' => 'ok',
        'app' => config('app.name'),
    ]));

    Route::get('/dashboard', [DashboardController::class, 'index']);

    Route::get('/shifts', [ShiftController::class, 'index']);
    Route::get('/leave-types', [LeaveTypeController::class, 'index']);
    Route::get('/holidays', [HolidayController::class, 'index']);

    Route::get('attendance/my', [AttendanceSheetController::class, 'myAttendance']);
    Route::get('attendance/my/{date}', [AttendanceSheetController::class, 'myDay']);

    // Punch In and Punch Out, always for the signed-in employee.
    Route::get('attendance/punch', [GpsAttendanceController::class, 'status']);
    Route::middleware('throttle:20,1')->group(function () {
        Route::post('attendance/punch/in', [GpsAttendanceController::class, 'punchIn']);
        Route::post('attendance/punch/out', [GpsAttendanceController::class, 'punchOut']);
        Route::post('attendance/punch/without-location', [GpsAttendanceController::class, 'withoutLocation']);
    });

    Route::get('leave/my', [LeaveController::class, 'myLeave']);
    Route::post('leave/requests', [LeaveController::class, 'store']);
    // Own pending request, or any request for people who can approve leave: checked in the controller.
    Route::post('leave/requests/{leaveRequest}/cancel', [LeaveController::class, 'cancel']);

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

    Route::get('announcements', [AnnouncementController::class, 'index'])->middleware('permission:announcements.view');
    Route::get('announcements/attachments/{attachment}/download', [AnnouncementController::class, 'downloadAttachment'])->middleware('permission:announcements.view');

    Route::get('notices/options', [NoticeController::class, 'options'])->middleware('permission:notice_board.view');
    Route::get('notices', [NoticeController::class, 'index'])->middleware('permission:notice_board.view');
    Route::get('notices/attachments/{attachment}/download', [NoticeController::class, 'downloadAttachment'])->middleware('permission:notice_board.view');

    Route::get('directory/stats', [DirectoryController::class, 'stats'])->middleware('permission:directory.view');
    Route::get('directory/filters', [DirectoryController::class, 'filters'])->middleware('permission:directory.view');
    Route::get('directory/org-chart', [DirectoryController::class, 'orgChart'])->middleware('permission:directory.view');
    Route::get('directory', [DirectoryController::class, 'index'])->middleware('permission:directory.view');
    Route::get('directory/{employee}', [DirectoryController::class, 'show'])->middleware('permission:directory.view');

    Route::get('assets/my', [AssetController::class, 'myAssets']);

    Route::get('documents/my', [DocumentController::class, 'myDocuments']);

    Route::get('profile/me', [EmployeeProfileController::class, 'show']);
    Route::put('profile/contact', [EmployeeProfileController::class, 'updateContact']);
    Route::post('profile/documents/{category}', [EmployeeProfileController::class, 'uploadDocument']);
    Route::get('profile/documents/{category}/download', [EmployeeProfileController::class, 'downloadOwnDocument']);
    Route::get('employees/{employee}/profile-photo', [EmployeeProfileController::class, 'profilePhoto']);

    // Team data. Admin-level roles see everyone; managers only see people who report to
    // them. Each controller applies that limit through TeamScopeService.
    // Declared before employees/{employee}, which would match it too.
    Route::get('employees/form-data', [EmployeeController::class, 'formData'])->middleware('permission:employees.view|attendance.view|reports.view');
    Route::get('attendance/sheet', [AttendanceSheetController::class, 'sheet'])->middleware('permission:attendance.view');
    Route::get('attendance/export', [AttendanceSheetController::class, 'export'])->middleware('permission:attendance.export');
    Route::get('attendance/daily/{daily}', [AttendanceSheetController::class, 'dailyDetail'])->middleware('permission:attendance.view');
    Route::get('leave/requests', [LeaveController::class, 'index'])->middleware('permission:leave.view');
    Route::put('leave/requests/{leaveRequest}/approve', [LeaveController::class, 'approve'])->middleware('permission:leave.approve');
    Route::put('leave/requests/{leaveRequest}/reject', [LeaveController::class, 'reject'])->middleware('permission:leave.approve');
    Route::get('reports/attendance', [ReportController::class, 'attendance'])->middleware('permission:reports.view');
    Route::get('reports/attendance/export', [ReportController::class, 'exportAttendance'])->middleware('permission:reports.export');
    Route::get('reports/attendance/pdf', [ReportController::class, 'pdfAttendance'])->middleware('permission:reports.export');
    Route::get('reports/leave', [ReportController::class, 'leave'])->middleware('permission:reports.view');
    Route::get('reports/leave/export', [ReportController::class, 'exportLeave'])->middleware('permission:reports.export');
    Route::get('reports/leave/pdf', [ReportController::class, 'pdfLeave'])->middleware('permission:reports.export');
    Route::get('reports/saved', [ReportController::class, 'savedIndex'])->middleware('permission:reports.view');
    Route::post('reports/saved', [ReportController::class, 'savedStore'])->middleware('permission:reports.view');
    Route::delete('reports/saved/{savedReport}', [ReportController::class, 'savedDestroy'])->middleware('permission:reports.view');

    Route::middleware('admin')->group(function () {
        Route::get('documents/stats', [DocumentController::class, 'stats'])->middleware('permission:documents.view');
        Route::get('documents/options', [DocumentController::class, 'options'])->middleware('permission:documents.view');
        Route::get('documents', [DocumentController::class, 'index'])->middleware('permission:documents.view');
        Route::post('documents', [DocumentController::class, 'store'])->middleware('permission:documents.create');
        Route::match(['put', 'post'], 'documents/{document}', [DocumentController::class, 'update'])->middleware('permission:documents.edit');
        Route::delete('documents/{document}', [DocumentController::class, 'destroy'])->middleware('permission:documents.delete');
    });

    Route::get('documents/{document}/download', [DocumentController::class, 'download']);
    Route::get('documents/{document}', [DocumentController::class, 'show']);

    Route::middleware('admin')->group(function () {
        Route::get('assets/stats', [AssetController::class, 'stats'])->middleware('permission:assets.view');
        Route::get('assets/options', [AssetController::class, 'options'])->middleware('permission:assets.view');
        Route::get('assets', [AssetController::class, 'index'])->middleware('permission:assets.view');
        Route::post('assets', [AssetController::class, 'store'])->middleware('permission:assets.create');
        Route::get('assets/{asset}', [AssetController::class, 'show'])->middleware('permission:assets.view');
        Route::put('assets/{asset}', [AssetController::class, 'update'])->middleware('permission:assets.edit');
        Route::delete('assets/{asset}', [AssetController::class, 'destroy'])->middleware('permission:assets.delete');
        Route::post('assets/{asset}/assign', [AssetController::class, 'assign'])->middleware('permission:assets.edit');
        Route::post('assets/{asset}/return', [AssetController::class, 'returnAsset'])->middleware('permission:assets.edit');

        Route::get('notices/stats', [NoticeController::class, 'stats'])->middleware('permission:notice_board.create|notice_board.edit');
        Route::post('notices', [NoticeController::class, 'store'])->middleware('permission:notice_board.create');
        Route::match(['put', 'post'], 'notices/{notice}', [NoticeController::class, 'update'])->middleware('permission:notice_board.edit');
        Route::delete('notices/{notice}', [NoticeController::class, 'destroy'])->middleware('permission:notice_board.delete');
        Route::delete('notices/{notice}/attachments/{attachment}', [NoticeController::class, 'destroyAttachment'])->middleware('permission:notice_board.edit');

        Route::get('announcements/stats', [AnnouncementController::class, 'stats'])->middleware('permission:announcements.create|announcements.edit');
        Route::post('announcements', [AnnouncementController::class, 'store'])->middleware('permission:announcements.create');
        Route::match(['put', 'post'], 'announcements/{announcement}', [AnnouncementController::class, 'update'])->middleware('permission:announcements.edit');
        Route::delete('announcements/{announcement}', [AnnouncementController::class, 'destroy'])->middleware('permission:announcements.delete');
        Route::delete('announcements/{announcement}/attachments/{attachment}', [AnnouncementController::class, 'destroyAttachment'])->middleware('permission:announcements.edit');
        Route::get('departments', [DepartmentController::class, 'index'])->middleware('permission:departments.view');
        Route::get('departments/{department}', [DepartmentController::class, 'show'])->middleware('permission:departments.view');
        Route::post('departments', [DepartmentController::class, 'store'])->middleware('permission:departments.create');
        Route::put('departments/{department}', [DepartmentController::class, 'update'])->middleware('permission:departments.edit');
        Route::delete('departments/{department}', [DepartmentController::class, 'destroy'])->middleware('permission:departments.delete');
        Route::get('designations', [DesignationController::class, 'index'])->middleware('permission:designations.view');
        Route::get('designations/{designation}', [DesignationController::class, 'show'])->middleware('permission:designations.view');
        Route::post('designations', [DesignationController::class, 'store'])->middleware('permission:designations.create');
        Route::put('designations/{designation}', [DesignationController::class, 'update'])->middleware('permission:designations.edit');
        Route::delete('designations/{designation}', [DesignationController::class, 'destroy'])->middleware('permission:designations.delete');
        Route::get('employees/stats', [EmployeeController::class, 'stats'])->middleware('permission:employees.view');
        Route::get('employees/{employee}/profile', [EmployeeProfileController::class, 'adminShow'])->middleware('permission:documents.view');
        Route::get('employees', [EmployeeController::class, 'index'])->middleware('permission:employees.view');
        Route::get('employees/{employee}', [EmployeeController::class, 'show'])->middleware('permission:employees.view');
        Route::post('employees', [EmployeeController::class, 'store'])->middleware('permission:employees.create');
        Route::put('employees/{employee}', [EmployeeController::class, 'update'])->middleware('permission:employees.edit');
        // Employees are archived, never deleted, so their records stay complete.
        Route::post('employees/{employee}/invitation', [EmployeeController::class, 'resendInvitation'])->middleware(['permission:employees.edit', 'throttle:10,1']);
        Route::delete('employees/{employee}/invitation', [EmployeeController::class, 'revokeInvitation'])->middleware('permission:employees.edit');
        Route::post('employees/{employee}/archive', [EmployeeController::class, 'archive'])->middleware('permission:employees.delete');
        Route::post('employees/{employee}/restore', [EmployeeController::class, 'restore'])->middleware('permission:employees.delete');

        Route::get('attendance/imports', [AttendanceImportController::class, 'index'])->middleware('permission:attendance.import');
        Route::post('attendance/imports/preview', [AttendanceImportController::class, 'preview'])->middleware('permission:attendance.import');
        Route::post('attendance/imports/{import}/confirm', [AttendanceImportController::class, 'confirm'])->middleware('permission:attendance.import');

        Route::get('attendance/gps', [GpsAttendanceController::class, 'index'])->middleware('permission:attendance.locations');
        Route::post('attendance/gps/{session}/review', [GpsAttendanceController::class, 'review'])->middleware('permission:attendance.review');
        Route::post('attendance/daily/ensure', [AttendanceSheetController::class, 'ensureDaily'])->middleware('permission:attendance.edit');
        Route::put('attendance/daily/{daily}', [AttendanceSheetController::class, 'updateDaily'])->middleware('permission:attendance.edit');

        Route::post('holidays', [HolidayController::class, 'store'])->middleware('permission:holidays.create');
        Route::post('holidays/import', [HolidayController::class, 'import'])->middleware('permission:holidays.import');
        Route::put('holidays/{holiday}', [HolidayController::class, 'update'])->middleware('permission:holidays.edit');
        Route::delete('holidays/{holiday}', [HolidayController::class, 'destroy'])->middleware('permission:holidays.delete');

        Route::post('leave-types', [LeaveTypeController::class, 'store'])->middleware('permission:leave.create');
        Route::put('leave-types/{leaveType}', [LeaveTypeController::class, 'update'])->middleware('permission:leave.edit');
        Route::delete('leave-types/{leaveType}', [LeaveTypeController::class, 'destroy'])->middleware('permission:leave.delete');

        // Salary structures
        Route::get('salary-structures', [SalaryStructureController::class, 'index'])->middleware('permission:salary_structures.view');
        Route::get('salary-structures/employee/{employee}', [SalaryStructureController::class, 'show'])->middleware('permission:salary_structures.view');
        Route::post('salary-structures/employee/{employee}', [SalaryStructureController::class, 'store'])->middleware('permission:salary_structures.create');
        Route::put('salary-structures/{salaryStructure}', [SalaryStructureController::class, 'update'])->middleware('permission:salary_structures.edit');
        Route::delete('salary-structures/{salaryStructure}', [SalaryStructureController::class, 'destroy'])->middleware('permission:salary_structures.delete');

        // Reports
        Route::get('reports/payroll', [ReportController::class, 'payroll'])->middleware('permission:reports.view,payroll.view');
        Route::get('reports/payroll/export', [ReportController::class, 'exportPayroll'])->middleware('permission:reports.export,payroll.view');
        Route::get('reports/payroll/pdf', [ReportController::class, 'pdfPayroll'])->middleware('permission:reports.export,payroll.view');

        // Payroll statutory settings + monthly adjustments (bonus / one-off)
        Route::get('payroll/settings', [PayrollSettingController::class, 'show'])->middleware('permission:payroll.view');
        Route::put('payroll/settings', [PayrollSettingController::class, 'update'])->middleware('permission:payroll.edit');
        Route::get('payroll/adjustments', [PayrollAdjustmentController::class, 'index'])->middleware('permission:payroll.view');
        Route::post('payroll/adjustments', [PayrollAdjustmentController::class, 'store'])->middleware('permission:payroll.edit');
        Route::delete('payroll/adjustments/{payrollAdjustment}', [PayrollAdjustmentController::class, 'destroy'])->middleware('permission:payroll.edit');

        // Payroll runs
        Route::get('payroll/runs', [PayrollController::class, 'index'])->middleware('permission:payroll.view');
        Route::post('payroll/runs', [PayrollController::class, 'store'])->middleware('permission:payroll.create');
        Route::get('payroll/runs/{payrollRun}', [PayrollController::class, 'show'])->middleware('permission:payroll.view');
        Route::get('payroll/runs/{payrollRun}/bank-advice', [PayrollController::class, 'bankAdvice'])->middleware('permission:payroll.export');
        Route::post('payroll/runs/{payrollRun}/lock', [PayrollController::class, 'lock'])->middleware('permission:payroll.lock');
        Route::delete('payroll/runs/{payrollRun}', [PayrollController::class, 'destroy'])->middleware('permission:payroll.delete');

        // System settings
        Route::get('settings', [CompanySettingController::class, 'show'])->middleware('permission:settings.view');
        Route::get('settings/options', [CompanySettingController::class, 'options'])->middleware('permission:settings.view');
        Route::put('settings', [CompanySettingController::class, 'update'])->middleware('permission:settings.edit');

        Route::get('audit-logs', [AuditLogController::class, 'index'])->middleware('permission:audit_logs.view');

        // Roles & permissions
        Route::get('roles/stats', [RoleController::class, 'stats'])->middleware('permission:roles.view');
        Route::get('roles/permissions', [RoleController::class, 'permissionCatalog'])->middleware('permission:roles.view');
        Route::get('roles/users', [RoleController::class, 'users'])->middleware('permission:roles.view');
        Route::put('roles/users/{user}', [RoleController::class, 'assignUser'])->middleware('permission:roles.edit');
        Route::get('roles', [RoleController::class, 'index'])->middleware('permission:roles.view');
        Route::post('roles', [RoleController::class, 'store'])->middleware('permission:roles.create');
        Route::get('roles/{role}', [RoleController::class, 'show'])->middleware('permission:roles.view');
        Route::put('roles/{role}', [RoleController::class, 'update'])->middleware('permission:roles.edit');
        Route::delete('roles/{role}', [RoleController::class, 'destroy'])->middleware('permission:roles.delete');
    });

    Route::get('announcements/{announcement}', [AnnouncementController::class, 'show'])->middleware('permission:announcements.view');
    Route::get('notices/{notice}', [NoticeController::class, 'show'])->middleware('permission:notice_board.view');
});
