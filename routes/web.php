<?php

use App\Http\Controllers\CheckInSearchController;
use App\Http\Controllers\DropInController;
use App\Http\Controllers\HealthCheckController;
use App\Http\Controllers\PetStaffDashboardController;
use App\Http\Controllers\PrivacyPolicyController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\SignatureController;
use App\Http\Controllers\TermsAndConditionsController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
|
| Here is where you can register web routes for your application. These
| routes are loaded by the RouteServiceProvider and all of them will
| be assigned to the "web" middleware group. Make something great!
|
*/

// Route::get('/', function () {
//     return view('welcome');
// });
Route::redirect('/', '/check-in');
Route::redirect('/checkin', '/check-in');
Route::get('/check-in', function () {
    return view('checkIn');
})->name('CheckIn');

Route::get('/dashboard', function () {
    return view('dashboard');
})->middleware(['auth', 'verified', 'admin.only'])->name('dashboard');

Route::middleware('auth')->group(function () {
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
});

Route::middleware(['auth', 'pet.staff.only'])->group(function () {
    Route::get('/drop-in', [DropInController::class, 'show'])->name('drop-in.show');
    Route::get('/drop-in/confirmation', [DropInController::class, 'showDropConfirmation'])->name('drop-in.confirmation');
    Route::post('/drop-in/check-user', [DropInController::class, 'checkUser'])->name('drop-in.check-user');

    // Pet Staff Dashboard
    Route::get('/petstaff/dashboard', [PetStaffDashboardController::class, 'index'])->name('petstaff.dashboard');
    Route::post('/petstaff/checkout/{id}', [PetStaffDashboardController::class, 'checkout'])->name('petstaff.checkout');
    Route::post('/petstaff/dropped-in/{id}', [PetStaffDashboardController::class, 'dropped_in'])->name('petstaff.dropped-in');
    Route::post('/petstaff/bookings/{code}/dropped-in', [PetStaffDashboardController::class, 'droppedInBooking'])
        ->where('code', App\Models\CheckIn::CODE_PATTERN)
        ->name('petstaff.booking.dropped-in');
    Route::post('/petstaff/cancel/{id}', [PetStaffDashboardController::class, 'cancel'])->name('petstaff.cancel');
    Route::post('/petstaff/reprint/{id}', [PetStaffDashboardController::class, 'reprint'])->name('petstaff.reprint');
    // The only way to read a printed summary — they live on the private disk
    // (Plan 07), because they carry owner PII, health notes and the signature.
    Route::get('/petstaff/check-in/{checkIn}/document', [PetStaffDashboardController::class, 'document'])->name('petstaff.check-in.document');

    // Plan 09: search bookings by code / phone / name, and the read-only booking page.
    Route::get('/petstaff/check-ins', [CheckInSearchController::class, 'index'])->name('petstaff.check-ins.index');
    Route::get('/petstaff/check-ins/{code}', [CheckInSearchController::class, 'show'])
        ->where('code', App\Models\CheckIn::CODE_PATTERN)
        ->name('petstaff.check-ins.show');

    // Terms & Conditions editor (entered from the petstaff dashboard)
    Route::get('/petstaff/terms', [TermsAndConditionsController::class, 'edit'])->name('petstaff.terms.edit');
    Route::put('/petstaff/terms', [TermsAndConditionsController::class, 'update'])->name('petstaff.terms.update');

    // Data-processing policy editor (Plan 11), same versioning as the T&C.
    Route::get('/petstaff/privacy', [PrivacyPolicyController::class, 'edit'])->name('petstaff.privacy.edit');
    Route::put('/petstaff/privacy', [PrivacyPolicyController::class, 'update'])->name('petstaff.privacy.update');

    // Signatures. Deliberately web routes, not api.php: the `api` middleware
    // group is stateless (Sanctum's stateful middleware is commented out in
    // Kernel.php), so `pet.staff.only` could never see the staff session there.
    // Signature images are personal data — `show` is the ONLY way to read one.
    Route::post('/signatures', [SignatureController::class, 'store'])->name('signatures.store');
    Route::get('/signatures/{signature}', [SignatureController::class, 'show'])->name('signatures.show');
});

Route::redirect('/dropin', '/drop-in');
// Convenience aliases. The canonical prefix is `/petstaff` and the route names are
// `petstaff.*` — no hyphen anywhere.
Route::redirect('/petstaff', '/petstaff/dashboard');
Route::redirect('/staff', '/petstaff/dashboard');
// -----------------------
// ---------------------
// Check-in routes
Route::get('/new-form', [App\Http\Controllers\CheckInFormController::class, 'newForm'])->name('new-form');
Route::get('/new-form-pre-filled', [App\Http\Controllers\CheckInFormController::class, 'newFormPreFilled'])->name('new-form-pre-filled');
Route::get('/view-check-in', [App\Http\Controllers\CheckInFormController::class, 'viewCheckIn'])->name('view-check-in');
Route::get('/edit-check-in/{checkInId}', [App\Http\Controllers\CheckInFormController::class, 'editCheckIn'])->name('edit-check-in');
Route::delete('/delete-check-in/{checkInId}', [App\Http\Controllers\CheckInFormController::class, 'deleteCheckIn'])->name('delete-check-in');
Route::delete('/delete-booking/{checkInId}', [App\Http\Controllers\CheckInFormController::class, 'deleteBooking'])->name('delete-booking');
// After an edited booking is re-submitted: delete the pets removed in the wizard.
// web, not api: deleting a SIGNED pet needs to see the staff session.
Route::post('/check-in/booking/prune', [App\Http\Controllers\CheckInApiController::class, 'pruneBooking'])->name('check-in.booking.prune');

// Public data-processing policy, linked from the wizard's consent checkbox (Plan 11).
Route::get('/privacy', [PrivacyPolicyController::class, 'page'])->name('privacy.show');

// Health check routes
Route::get('/health', [HealthCheckController::class, 'index'])->name('health.check');
Route::get('/health/report', [HealthCheckController::class, 'report'])->name('health.report');

// Monitoring dashboard
Route::get('/admin/monitoring-dashboard', function () {
    return view('admin.monitoring-dashboard');
})->middleware(['auth', 'verified', 'admin.only'])->name('monitoring-dashboard');

require __DIR__.'/auth.php';
