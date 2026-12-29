<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\CollectionTaskController;
use App\Http\Controllers\Api\ContactController;
use App\Http\Controllers\Api\DashboardController;
use App\Http\Controllers\Api\DisposalCenterController;
use App\Http\Controllers\Api\NotificationController;
use App\Http\Controllers\Api\PasswordResetController;
use App\Http\Controllers\Api\ReportController;
use App\Http\Controllers\Api\RouteController;
use App\Http\Controllers\Api\ScheduleController;
use App\Http\Controllers\Api\SettingController;
use App\Http\Controllers\Api\UserController;
use App\Http\Controllers\Api\VehicleController;
use App\Http\Controllers\Api\WasteBinController;
use App\Http\Controllers\Api\WasteTransferController;
use App\Http\Controllers\Api\ZoneController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| SmartWaste Kombolcha – API Routes
|--------------------------------------------------------------------------
*/

// ===== PUBLIC ROUTES (no auth) =====
Route::prefix('auth')->group(function () {
    Route::post('/register', [AuthController::class, 'register'])->middleware('throttle:10,1');
    Route::post('/login', [AuthController::class, 'login']);
    Route::post('/forgot-password', [PasswordResetController::class, 'forgot'])->middleware('throttle:5,1');
    Route::post('/reset-password', [PasswordResetController::class, 'reset'])->middleware('throttle:5,1');
});

Route::get('/stats', [DashboardController::class, 'publicStats'])->middleware('throttle:60,1');
Route::post('/contact', [ContactController::class, 'store'])->middleware('throttle:5,1');
// Zone names are public reference data used by citizen registration.
Route::get('/zones', [ZoneController::class, 'index']);

// ===== AUTHENTICATED ROUTES =====
// Generous per-user ceiling for the whole authenticated API (login, register, reset have stricter limits).
Route::middleware(['auth:sanctum', 'active', 'throttle:240,1'])->group(function () {

    // Auth
    Route::get('/auth/me', [AuthController::class, 'me']);
    Route::post('/auth/logout', [AuthController::class, 'logout']);
    Route::put('/auth/profile', [AuthController::class, 'updateProfile']);
    Route::put('/auth/password', [AuthController::class, 'changePassword'])->middleware('throttle:password');

    // ── DASHBOARDS ──
    Route::get('/dashboard/admin', [DashboardController::class, 'admin'])->middleware('role:admin');
    Route::get('/analytics/admin', [DashboardController::class, 'analytics'])->middleware('role:admin');
    Route::get('/analytics/admin/export.xlsx', [DashboardController::class, 'exportAnalyticsXlsx'])->middleware('role:admin');
    Route::get('/admin/activity', [DashboardController::class, 'activityLog'])->middleware('role:admin');
    Route::get('/analytics/recycling', [DashboardController::class, 'recyclingAnalytics'])->middleware('role:admin');
    Route::get('/dashboard/collector', [DashboardController::class, 'collector'])->middleware('role:collector');
    Route::get('/collector/history', [DashboardController::class, 'collectorHistory'])->middleware('role:collector');
    Route::get('/dashboard/citizen', [DashboardController::class, 'citizen'])->middleware('role:citizen');

    // ── WASTE BINS ──
    Route::get('/bins', [WasteBinController::class, 'index']);
    Route::get('/bins/{bin}', [WasteBinController::class, 'show']);

    Route::post('/bins', [WasteBinController::class, 'store'])->middleware('role:admin');
    Route::put('/bins/{bin}', [WasteBinController::class, 'update'])->middleware('role:admin');
    Route::delete('/bins/{bin}', [WasteBinController::class, 'destroy'])->middleware('role:admin');
    Route::post('/bins/{bin}/collect', [WasteBinController::class, 'collect'])->middleware('role:collector');
    Route::patch('/bins/{bin}/fill-level', [WasteBinController::class, 'updateFillLevel'])->middleware('role:admin');
    Route::post('/bins/{bin}/device-token', [WasteBinController::class, 'provisionDeviceToken'])->middleware('role:admin');
    Route::get('/devices', [WasteBinController::class, 'devices'])->middleware('role:admin');
    Route::get('/bins/{bin}/device-readings', [WasteBinController::class, 'deviceReadings'])->middleware('role:admin');

    // ── COLLECTION TASKS ──
    Route::get('/tasks', [CollectionTaskController::class, 'index'])->middleware('role:admin');
    Route::post('/tasks', [CollectionTaskController::class, 'store'])->middleware('role:admin');
    Route::patch('/tasks/{task}/reassign', [CollectionTaskController::class, 'reassign'])->middleware('role:admin');
    Route::delete('/tasks/{task}', [CollectionTaskController::class, 'destroy'])->middleware('role:admin');
    Route::get('/collector/tasks', [CollectionTaskController::class, 'collectorIndex'])->middleware('role:collector');
    Route::patch('/collector/tasks/{task}/status', [CollectionTaskController::class, 'updateStatus'])->middleware('role:collector');

    // ── VEHICLES ──
    Route::get('/vehicles', [VehicleController::class, 'index'])->middleware('role:admin');
    Route::post('/vehicles', [VehicleController::class, 'store'])->middleware('role:admin');
    Route::put('/vehicles/{vehicle}', [VehicleController::class, 'update'])->middleware('role:admin');
    Route::get('/vehicles/{vehicle}/history', [VehicleController::class, 'history'])->middleware('role:admin');
    Route::post('/vehicles/{vehicle}/maintenance', [VehicleController::class, 'maintenance'])->middleware('role:admin');
    Route::delete('/vehicles/{vehicle}', [VehicleController::class, 'destroy'])->middleware('role:admin');

    // ── DISPOSAL CENTERS AND WASTE TRANSFERS ──
    Route::get('/disposal-centers', [DisposalCenterController::class, 'index'])->middleware('role:admin,collector');
    Route::post('/disposal-centers', [DisposalCenterController::class, 'store'])->middleware('role:admin');
    Route::put('/disposal-centers/{center}', [DisposalCenterController::class, 'update'])->middleware('role:admin');
    Route::delete('/disposal-centers/{center}', [DisposalCenterController::class, 'destroy'])->middleware('role:admin');
    Route::get('/waste-transfers', [WasteTransferController::class, 'index'])->middleware('role:admin');
    Route::get('/waste-transfers/weight-comparison', [WasteTransferController::class, 'weightComparison'])->middleware('role:admin');
    Route::get('/collector/eligible-collections', [WasteTransferController::class, 'eligibleCollections'])->middleware('role:collector');
    Route::get('/collector/transfers', [WasteTransferController::class, 'collectorIndex'])->middleware('role:collector');
    Route::post('/collector/transfers', [WasteTransferController::class, 'store'])->middleware('role:collector');

    // ── REPORTS ──
    Route::get('/reports/{report}', [ReportController::class, 'show']);
    Route::get('/reports/{report}/photo', [ReportController::class, 'photo']);
    Route::get('/reports', [ReportController::class, 'index'])->middleware('role:admin,citizen');
    Route::get('/collector/reports', [ReportController::class, 'assignedToCollector'])->middleware('role:collector');
    Route::post('/reports', [ReportController::class, 'store'])->middleware('role:citizen');
    // Collectors may act only on reports assigned to them (controller checks assignment).
    Route::patch('/reports/{report}/resolve', [ReportController::class, 'resolve'])->middleware('role:admin,collector');
    Route::patch('/reports/{report}/assign', [ReportController::class, 'assign'])->middleware('role:admin');
    Route::get('/reports/{report}/assignments', [ReportController::class, 'assignments'])->middleware('role:admin');
    Route::patch('/reports/{report}/reject', [ReportController::class, 'reject'])->middleware('role:admin,collector');

    // ── USERS (admin only) ──
    Route::get('/users', [UserController::class, 'index'])->middleware('role:admin');
    Route::post('/users', [UserController::class, 'store'])->middleware('role:admin');
    Route::get('/users/{user}', [UserController::class, 'show'])->middleware('role:admin');
    Route::put('/users/{user}', [UserController::class, 'update'])->middleware('role:admin');
    Route::patch('/users/{user}/deactivate', [UserController::class, 'deactivate'])->middleware('role:admin');
    Route::patch('/users/{user}/approve', [UserController::class, 'approve'])->middleware('role:admin');

    // ── ZONES (admin write) ──
    Route::post('/zones', [ZoneController::class, 'store'])->middleware('role:admin');
    Route::put('/zones/{zone}', [ZoneController::class, 'update'])->middleware('role:admin');

    // ── COLLECTION SCHEDULES ──
    Route::get('/schedules', [ScheduleController::class, 'index'])->middleware('role:admin,citizen');
    Route::post('/schedules', [ScheduleController::class, 'store'])->middleware('role:admin');
    Route::put('/schedules/{schedule}', [ScheduleController::class, 'update'])->middleware('role:admin');
    Route::delete('/schedules/{schedule}', [ScheduleController::class, 'destroy'])->middleware('role:admin');
    Route::get('/settings', [SettingController::class, 'index'])->middleware('role:admin');
    Route::put('/settings', [SettingController::class, 'update'])->middleware('role:admin');

    // ── COLLECTION ROUTES (admin only) ──
    Route::get('/routes', [RouteController::class, 'index'])->middleware('role:admin,collector');
    Route::post('/routes', [RouteController::class, 'store'])->middleware('role:admin');
    Route::get('/routes/{route}', [RouteController::class, 'show'])->middleware('role:admin');
    Route::put('/routes/{route}', [RouteController::class, 'update'])->middleware('role:admin');
    Route::delete('/routes/{route}', [RouteController::class, 'destroy'])->middleware('role:admin');

    // ── NOTIFICATIONS (all authenticated users) ──
    Route::get('/notifications', [NotificationController::class, 'index']);
    Route::get('/notifications/unread-count', [NotificationController::class, 'unreadCount']);
    Route::patch('/notifications/{notification}/read', [NotificationController::class, 'markRead']);
    Route::post('/notifications/mark-all-read', [NotificationController::class, 'markAllRead']);

    // ── REPORT UPDATES (history) ──
    Route::get('/reports/{report}/updates', [ReportController::class, 'updates']);
});

// IoT devices authenticate with the per-bin token provisioned by an administrator.
Route::patch('/devices/fill-level', [WasteBinController::class, 'updateDeviceFillLevel'])->middleware('throttle:60,1');
