<?php

use App\Http\Controllers\DropInController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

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

// Check-in API routes
Route::post('/checkin/autosave', [App\Http\Controllers\CheckInApiController::class, 'autoSaveCheckIn']);

Route::post('/check-user', [App\Http\Controllers\CheckInApiController::class, 'checkUser'])->name('check-user');
Route::post('/readyToPrint', [DropInController::class, 'readyToPrint']);

// Sequential submission routes
Route::post('/check-email', [App\Http\Controllers\CheckInApiController::class, 'checkEmail'])->name('check-email');
Route::post('/checkin/step1/user-info', [App\Http\Controllers\CheckInApiController::class, 'submitUserInfo']);
Route::post('/checkin/step2/pet-info', [App\Http\Controllers\CheckInApiController::class, 'submitPetInfo']);
Route::post('/checkin/step3/pet-health', [App\Http\Controllers\CheckInApiController::class, 'submitPetHealth']);
Route::post('/checkin/step4/checkin-data', [App\Http\Controllers\CheckInApiController::class, 'submitCheckInData']);
Route::post('/checkin/step5/extra-info', [App\Http\Controllers\CheckInApiController::class, 'submitExtraInfo']);
// Terms & Conditions — public read of the active version (used by the check-in popup)
Route::get('/terms/active', [App\Http\Controllers\TermsAndConditionsController::class, 'show']);
// Data-processing policy — public read of the active version (Plan 11)
Route::get('/privacy/active', [App\Http\Controllers\PrivacyPolicyController::class, 'show']);

// Session update route
Route::post('/update-session-checkin', [App\Http\Controllers\CheckInApiController::class, 'updateSessionCheckIn']);
