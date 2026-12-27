<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\API\StaffController;
use App\Http\Controllers\API\ClientController;
use App\Http\Controllers\API\AuthController;
use App\Http\Controllers\API\Integrations\DailyReport\V1\ClientIntegrationController;
use App\Http\Controllers\API\Integrations\DailyReport\V1\HealthController;
use App\Http\Controllers\API\Integrations\DailyReport\V1\MouRecordIntegrationController;
use App\Http\Middleware\AuthenticateDailyReportIntegration;
use App\Http\Middleware\LogIntegrationApiAccess;

/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
|
| Here is where you can register API routes for your application. These
| routes are loaded by the RouteServiceProvider and all of them will
| be assigned to the "api" middleware group. Make something great!
|
*/

Route::middleware('auth:sanctum')->get('/user', function (Request $request) {
    return $request->user();
});

// Auth endpoints (issue/revoke tokens)
Route::post('/auth/login', [AuthController::class, 'login']);
Route::post('/auth/logout', [AuthController::class, 'logout'])->middleware('auth:sanctum');

// Protected API Resource Routes
Route::middleware('auth:sanctum')->group(function () {
    // Staff API Routes
    Route::apiResource('staff', StaffController::class);

    // Client API Routes
    Route::apiResource('clients', ClientController::class);

    // Additional Client Routes for soft deletes
    Route::post('clients/{id}/restore', [ClientController::class, 'restore']);
    Route::delete('clients/{id}/force', [ClientController::class, 'forceDelete']);
});

// Read-only integration API for Daily Report Konsultan Pajak (isolated from legacy CRUD API)
Route::prefix('integrations/daily-report/v1')
    ->middleware([
        LogIntegrationApiAccess::class,
        'throttle:daily-report-integration',
        AuthenticateDailyReportIntegration::class,
    ])
    ->group(function () {
        Route::get('/health', [HealthController::class, 'show'])
            ->name('integrations.daily-report.v1.health');
        Route::get('/clients', [ClientIntegrationController::class, 'index'])
            ->name('integrations.daily-report.v1.clients.index');
        Route::get('/clients/{clientId}', [ClientIntegrationController::class, 'show'])
            ->whereNumber('clientId')
            ->name('integrations.daily-report.v1.clients.show');
        Route::get('/mou-records', [MouRecordIntegrationController::class, 'index'])
            ->name('integrations.daily-report.v1.mou-records.index');
        Route::get('/mou-records/{recordId}', [MouRecordIntegrationController::class, 'show'])
            ->whereNumber('recordId')
            ->name('integrations.daily-report.v1.mou-records.show');
    });
