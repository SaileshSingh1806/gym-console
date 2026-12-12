<?php

use App\Http\Controllers\Api\V1\AttendanceController;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\DeviceBridgeController;
use App\Http\Controllers\Api\V1\DeviceWebhookController;
use App\Http\Controllers\Api\V1\DietController;
use App\Http\Controllers\Api\V1\MemberController;
use App\Http\Controllers\Api\V1\MembershipController;
use App\Http\Controllers\Api\V1\PaymentController;
use App\Http\Controllers\Api\V1\WhatsAppWebhookController;
use App\Http\Controllers\Api\V1\WorkoutController;
use Illuminate\Support\Facades\Route;

// Meta WhatsApp Cloud API Webhook endpoints (Public for Meta challenge verification & event delivery)
Route::get('/whatsapp/webhook', [WhatsAppWebhookController::class, 'verify']);
Route::post('/whatsapp/webhook', [WhatsAppWebhookController::class, 'handle']);

Route::post('/fuel/webhook/{tenantId}', [\App\Http\Controllers\Web\FuelBarController::class, 'paymentWebhook'])->whereNumber('tenantId')->middleware('throttle:120,1');

Route::prefix('v1')->group(function () {
    // Public Authentication
    Route::post('/auth/login', [AuthController::class, 'login']);

    // IoT & Device Webhook (External device ingestion & Local Mac/PC bridge)
    Route::post('/devices/events', [DeviceWebhookController::class, 'handleEvent']);
    Route::get('/devices/bridge/commands', [DeviceBridgeController::class, 'pendingCommands']);
    Route::post('/devices/bridge/commands/{id}/ack', [DeviceBridgeController::class, 'ackCommand'])->whereNumber('id');
    Route::post('/devices/bridge/staff-punches', [DeviceBridgeController::class, 'pushStaffPunches']);

    // Authenticated Routes
    Route::middleware(['auth:sanctum', 'tenant', 'subscription.active'])->group(function () {
        Route::post('/auth/logout', [AuthController::class, 'logout']);
        Route::get('/auth/me', [AuthController::class, 'me']);
        Route::get('/profile', [AuthController::class, 'me']);

        // Member Management
        Route::middleware('role:super_admin,gym_owner,gym_manager,receptionist,accountant,staff,trainer')->get('/members', [MemberController::class, 'index']);
        Route::get('/members/{id}', [MemberController::class, 'show']);
        Route::middleware('role:super_admin,gym_owner,gym_manager,receptionist,staff')->post('/members', [MemberController::class, 'store']);

        // Memberships & Billing
        Route::get('/memberships', [MembershipController::class, 'index']);
        Route::get('/memberships/{id}', [MembershipController::class, 'show']);
        Route::middleware('role:super_admin,gym_owner,gym_manager,receptionist,accountant,member')->get('/payments', [PaymentController::class, 'index']);

        // Attendance
        Route::get('/attendance', [AttendanceController::class, 'index']);
        Route::post('/attendance/qr-scan', [AttendanceController::class, 'qrScan']);
        Route::middleware('role:super_admin,gym_owner,gym_manager,receptionist,accountant,trainer,staff')->get('/attendance/summary', [AttendanceController::class, 'todaySummary']);

        // Workouts & Diets
        Route::get('/workouts', [WorkoutController::class, 'index']);
        Route::get('/workouts/{id}', [WorkoutController::class, 'show']);
        Route::get('/diets', [DietController::class, 'index']);
        Route::get('/diets/{id}', [DietController::class, 'show']);
    });
});
