<?php

use App\Http\Controllers\Api\AttendanceController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\BillingController;
use App\Http\Controllers\Api\DashboardController;
use App\Http\Controllers\Api\LeaveRequestController;
use App\Http\Controllers\Api\NotificationController;
use App\Http\Controllers\Api\PackageRequestController;
use App\Http\Controllers\Api\ReportController;
use App\Http\Controllers\Api\ScheduleController;
use App\Http\Controllers\Api\ShiftController;
use App\Http\Controllers\Api\TechnicianController;
use App\Http\Controllers\Api\TicketController;
use App\Http\Controllers\Api\WilayahController;
use Illuminate\Support\Facades\Route;

// Public Authentication & CORS-safe Media Serving
Route::post('/auth/login', [AuthController::class, 'login']);
Route::get('/media/{path}', [DashboardController::class, 'media'])->where('path', '.*');

// Protected Routes (Sanctum)
Route::middleware('auth:sanctum')->group(function () {
    Route::post('/auth/logout', [AuthController::class, 'logout']);
    Route::get('/auth/me', [AuthController::class, 'me']);

    // Reference data
    Route::get('/packages', [BillingController::class, 'packages']);
    Route::get('/wilayah', [WilayahController::class, 'index']);
    Route::get('/shifts', [ShiftController::class, 'index']);

    // Dashboard Summary & Security
    Route::get('/dashboard/summary', [DashboardController::class, 'summary'])
        ->middleware('role:superadmin,admin_operasional');
    Route::get('/dashboard/summary/export', [DashboardController::class, 'exportSummary'])
        ->middleware('role:superadmin,admin_operasional');
    Route::get('/customers', [DashboardController::class, 'customers'])
        ->middleware('role:superadmin,admin_operasional');
    Route::post('/security/access-request', [DashboardController::class, 'requestSuperadminAccess'])
        ->middleware('role:superadmin,admin_operasional');

    // Attendance
    Route::post('/attendance', [AttendanceController::class, 'store'])
        ->middleware('role:teknisi');
    Route::get('/attendance', [AttendanceController::class, 'index'])
        ->middleware('role:superadmin,admin_operasional,teknisi');
    Route::get('/attendance/export', [AttendanceController::class, 'export'])
        ->middleware('role:superadmin,admin_operasional');
    Route::post('/attendance/manual', [AttendanceController::class, 'manualUpsert'])
        ->middleware('role:superadmin,admin_operasional');
    Route::patch('/attendance/{id}/verify', [AttendanceController::class, 'verify'])
        ->middleware('role:superadmin,admin_operasional');
    Route::patch('/attendance/{id}', [AttendanceController::class, 'update'])
        ->middleware('role:superadmin,admin_operasional');

    // Leave Requests
    Route::post('/leave-requests', [LeaveRequestController::class, 'store'])
        ->middleware('role:teknisi');
    Route::get('/leave-requests', [LeaveRequestController::class, 'index'])
        ->middleware('role:superadmin,admin_operasional,teknisi');
    Route::patch('/leave-requests/{id}', [LeaveRequestController::class, 'update'])
        ->middleware('role:superadmin,admin_operasional');

    // Master Data & Scheduling (Admin Operasional & Superadmin)
    Route::middleware('role:superadmin,admin_operasional')->group(function () {
        Route::post('/shifts', [ShiftController::class, 'store']);
        Route::put('/shifts/{id}', [ShiftController::class, 'update']);
        Route::patch('/shifts/{id}', [ShiftController::class, 'update']);
        Route::delete('/shifts/{id}', [ShiftController::class, 'destroy']);

        Route::post('/wilayah', [WilayahController::class, 'store']);
        Route::put('/wilayah/{id}', [WilayahController::class, 'update']);
        Route::patch('/wilayah/{id}', [WilayahController::class, 'update']);
        Route::delete('/wilayah/{id}', [WilayahController::class, 'destroy']);

        Route::post('/schedules', [ScheduleController::class, 'store']);
        Route::post('/schedules/copy-previous-week', [ScheduleController::class, 'copyPreviousWeek']);
        Route::put('/schedules/{id}', [ScheduleController::class, 'update']);
        Route::patch('/schedules/{id}', [ScheduleController::class, 'update']);
        Route::delete('/schedules/{id}', [ScheduleController::class, 'destroy']);

        Route::get('/technicians/available', [TechnicianController::class, 'available']);
    });

    Route::get('/schedules', [ScheduleController::class, 'index'])
        ->middleware('role:superadmin,admin_operasional,teknisi');

    // Tickets
    Route::get('/tickets', [TicketController::class, 'index']);
    Route::post('/tickets', [TicketController::class, 'store'])
        ->middleware('role:pelanggan');
    Route::post('/tickets/manual', [TicketController::class, 'storeManual'])
        ->middleware('role:superadmin,admin_operasional');
    Route::post('/tickets/{id}/assign', [TicketController::class, 'assign'])
        ->middleware('role:superadmin,admin_operasional');
    Route::patch('/tickets/{id}/start', [TicketController::class, 'start'])
        ->middleware('role:teknisi');
    Route::patch('/tickets/{id}/complete', [TicketController::class, 'complete'])
        ->middleware('role:teknisi');
    Route::post('/tickets/{id}/complete', [TicketController::class, 'complete'])
        ->middleware('role:teknisi');

    // Bills & Payments
    Route::get('/bills', [BillingController::class, 'bills'])
        ->middleware('role:pelanggan,admin_operasional,superadmin');
    Route::post('/bills', [BillingController::class, 'createBill'])
        ->middleware('role:admin_operasional,superadmin');
    Route::post('/payments', [BillingController::class, 'pay'])
        ->middleware('role:pelanggan,admin_operasional,superadmin');

    // Package Requests (Pelanggan <-> Admin)
    Route::get('/package-requests', [PackageRequestController::class, 'index'])
        ->middleware('role:pelanggan,admin_operasional,superadmin');
    Route::post('/package-requests', [PackageRequestController::class, 'store'])
        ->middleware('role:pelanggan');
    Route::patch('/package-requests/{id}', [PackageRequestController::class, 'update'])
        ->middleware('role:admin_operasional,superadmin');

    // Cross-Role Notifications & Admin Instructions
    Route::get('/notifications', [NotificationController::class, 'index']);
    Route::patch('/notifications/read-all', [NotificationController::class, 'markAllRead']);
    Route::patch('/notifications/{id}/read', [NotificationController::class, 'markRead']);
    Route::post('/notifications/instruct', [NotificationController::class, 'sendInstruction'])
        ->middleware('role:admin_operasional,superadmin');
    Route::get('/users/recipients', [NotificationController::class, 'recipients'])
        ->middleware('role:admin_operasional,superadmin');

    // Operational Reports (Admin Operasional & Superadmin)
    Route::get('/reports/operational', [ReportController::class, 'operational'])
        ->middleware('role:superadmin,admin_operasional');
    Route::get('/reports/operational/export', [ReportController::class, 'exportOperational'])
        ->middleware('role:superadmin,admin_operasional');

    // Finance & Regional Analysis Reports (Superadmin ONLY)
    Route::middleware('role:superadmin')->group(function () {
        Route::get('/reports/finance', [ReportController::class, 'finance']);
        Route::get('/reports/finance/export', [ReportController::class, 'exportFinance']);
        Route::get('/reports/regional', [ReportController::class, 'regional']);
        Route::get('/reports/regional/export', [ReportController::class, 'exportRegional']);
    });
});
