<?php

namespace App\Http\Controllers;

use App\Events\CheckInCompleted;
use App\Models\CheckIn;
use App\Models\User;
use App\Services\CheckInPetService;
use App\Services\CheckInService;
use App\Services\CheckInUserService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;

/**
 * Controller for handling API-based check-in operations
 */
class CheckInApiController extends Controller
{
    protected CheckInService $checkInService;

    protected CheckInUserService $userService;

    protected CheckInPetService $petService;

    public function __construct(
        CheckInService $checkInService,
        CheckInUserService $userService,
        CheckInPetService $petService
    ) {
        $this->checkInService = $checkInService;
        $this->userService = $userService;
        $this->petService = $petService;
    }

    /**
     * Check if user exists and has active check-in
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function checkUser(Request $request)
    {
        $phone = $request->input('phone');

        if (! $phone) {
            return response()->json([
                'error' => 'Phone number is required',
            ], 400);
        }

        $user = User::where('phone', $phone)->first();

        if (! $user) {
            return response()->json(['userExists' => false]);
        }

        // open(): cancelled rows keep `check_out` null but are not an active check-in.
        $hasCheckIn = CheckIn::where('user_id', $user->id)->open()->exists();

        return response()->json([
            'userExists' => true,
            'hasCheckIn' => $hasCheckIn,
            'userId' => $user->id,
            'userName' => $user->name,
            'userEmail' => $user->email,
            'userAddress' => $user->address,
        ]);
    }

    /**
     * Is this email already taken by a user other than the owner of $phone?
     * Step 1 matches owners by phone, so the same email on the same phone is fine.
     */
    public function checkEmail(Request $request)
    {
        $email = trim((string) $request->input('email'));
        $phone = trim((string) $request->input('phone'));

        if ($email === '') {
            return response()->json(['emailTaken' => false]);
        }

        return response()->json(['emailTaken' => $this->emailTakenByOther($email, $phone)]);
    }

    private function emailTakenByOther(string $email, ?string $phone): bool
    {
        return User::where('email', $email)
            ->when($phone, fn ($q) => $q->where(fn ($q) => $q->where('phone', '!=', $phone)->orWhereNull('phone')))
            ->exists();
    }

    /**
     * Step 1: Submit User Info (create or verify user)
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function submitUserInfo(Request $request)
    {
        try {
            $timestamp = now()->toISOString();
            Log::info("CheckInApiController: Step 1 - Submit User Info [{$timestamp}]", ['request_data' => $request->all()]);

            // Validate request
            $validator = Validator::make($request->all(), [
                'user_info' => 'required|array',
                'user_info.phone' => 'required|string',
                'user_info.name' => 'required|string',
                'user_info.email' => 'required|email',
            ]);

            if ($validator->fails()) {
                Log::error("CheckInApiController: Step 1 - User Info validation failed [{$timestamp}]", ['errors' => $validator->errors()]);

                return response()->json([
                    'success' => false,
                    'message' => 'Invalid user info data',
                    'errors' => $validator->errors(),
                    'timestamp' => $timestamp,
                ], 422);
            }

            $userInfo = $request->input('user_info');

            if ($this->emailTakenByOther($userInfo['email'], $userInfo['phone'])) {
                return response()->json([
                    'success' => false,
                    'message' => 'This email already exist',
                    'errors' => ['user_info.email' => ['This email already exist']],
                    'timestamp' => $timestamp,
                ], 422);
            }

            Log::info("CheckInApiController: Step 1 - Processing user info [{$timestamp}]", [
                'phone' => $userInfo['phone'],
                'name' => $userInfo['name'],
                'email' => $userInfo['email'],
            ]);

            // Process user using service (always create new for sequential submission)
            $user = $this->userService->processUserInfo($userInfo);

            // Process emergency contact if provided
            if (isset($userInfo['emergencyContactName']) && isset($userInfo['emergencyContactPhone'])) {
                $emergencyContact = [
                    'name' => $userInfo['emergencyContactName'],
                    'phone' => $userInfo['emergencyContactPhone'],
                ];
                $this->userService->processEmergencyContact($user, $emergencyContact);
                Log::info("CheckInApiController: Step 1 - Emergency contact processed [{$timestamp}]", ['user_id' => $user->id]);
            }

            Log::info("CheckInApiController: Step 1 - User info submitted successfully [{$timestamp}]", [
                'user_id' => $user->id,
                'user_name' => $user->name,
                'user_email' => $user->email,
            ]);

            return response()->json([
                'success' => true,
                'message' => 'User info submitted successfully',
                'data' => [
                    'user_id' => $user->id,
                    'user_name' => $user->name,
                    'user_email' => $user->email,
                    'user_phone' => $user->phone,
                ],
                'timestamp' => $timestamp,
            ]);

        } catch (\Exception $e) {
            $timestamp = now()->toISOString();
            Log::error("CheckInApiController: Step 1 - User info submission failed [{$timestamp}]", [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
                'request_data' => $request->all(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Failed to submit user info: '.$e->getMessage(),
                'timestamp' => $timestamp,
            ], 500);
        }
    }

    /**
     * Step 2: Submit Pet Info
     *
     * Handles both new pet creation (sequential form submission) and pet updates (fast check-in).
     * If petId is provided, updates the existing pet instead of creating a new one.
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function submitPetInfo(Request $request)
    {
        try {
            $timestamp = now()->toISOString();
            Log::info("CheckInApiController: Step 2 - Submit Pet Info [{$timestamp}]", ['request_data' => $request->all()]);

            // Validate request
            $validator = Validator::make($request->all(), [
                'user_id' => 'required|integer|exists:users,id',
                'pet_info' => 'required|array',
                'pet_info.petName' => 'required|string',
                'pet_info.petType' => 'required|string',
                'pet_info.petBreed' => 'required|string',
                'pet_info.petColor' => 'required|string',
            ]);

            if ($validator->fails()) {
                Log::error("CheckInApiController: Step 2 - Pet Info validation failed [{$timestamp}]", ['errors' => $validator->errors()]);

                return response()->json([
                    'success' => false,
                    'message' => 'Invalid pet info data',
                    'errors' => $validator->errors(),
                    'timestamp' => $timestamp,
                ], 422);
            }

            $userId = $request->input('user_id');
            $petInfo = $request->input('pet_info');
            $petId = $petInfo['petId'] ?? null;

            Log::info("CheckInApiController: Step 2 - Processing pet info [{$timestamp}]", [
                'user_id' => $userId,
                'pet_id' => $petId,
                'pet_name' => $petInfo['petName'],
                'pet_type' => $petInfo['petType'],
                'pet_breed' => $petInfo['petBreed'],
                'is_fast_checkin' => ! is_null($petId),
            ]);

            // Get user
            $user = \App\Models\User::findOrFail($userId);

            // Process pet using service (creates new or updates existing if petId provided)
            $pet = $this->petService->processPetInfo($user, $petInfo);

            Log::info("CheckInApiController: Step 2 - Pet info submitted successfully [{$timestamp}]", [
                'pet_id' => $pet->id,
                'pet_name' => $pet->name,
                'user_id' => $userId,
                'was_updated' => ! is_null($petId),
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Pet info submitted successfully',
                'data' => [
                    'pet_id' => $pet->id,
                    'pet_name' => $pet->name,
                    'pet_type' => $pet->kindOfPet->name ?? $petInfo['petType'],
                    'pet_breed' => $pet->race,
                    'pet_color' => $pet->color,
                ],
                'timestamp' => $timestamp,
            ]);

        } catch (\Exception $e) {
            $timestamp = now()->toISOString();
            Log::error("CheckInApiController: Step 2 - Pet info submission failed [{$timestamp}]", [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
                'request_data' => $request->all(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Failed to submit pet info: '.$e->getMessage(),
                'timestamp' => $timestamp,
            ], 500);
        }
    }

    /**
     * Step 3: Submit Pet Health, Feeding, and Medication
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function submitPetHealth(Request $request)
    {
        try {
            $timestamp = now()->toISOString();
            Log::info("CheckInApiController: Step 3 - Submit Pet Health [{$timestamp}]", ['request_data' => $request->all()]);

            // Validate request
            $validator = Validator::make($request->all(), [
                'pet_id' => 'required|integer|exists:pets,id',
                'health_data' => 'required|array',
                'feeding_data' => 'array',
                'medication_data' => 'array',
            ]);

            if ($validator->fails()) {
                Log::error("CheckInApiController: Step 3 - Pet Health validation failed [{$timestamp}]", ['errors' => $validator->errors()]);

                return response()->json([
                    'success' => false,
                    'message' => 'Invalid pet health data',
                    'errors' => $validator->errors(),
                    'timestamp' => $timestamp,
                ], 422);
            }

            $petId = $request->input('pet_id');
            $healthData = $request->input('health_data', []);
            $feedingData = $request->input('feeding_data', []);
            $medicationData = $request->input('medication_data', []);

            Log::info("CheckInApiController: Step 3 - Processing pet health data [{$timestamp}]", [
                'pet_id' => $petId,
                'feeding_count' => count($feedingData),
                'medication_count' => count($medicationData),
                'has_health_warnings' => ! empty($healthData['warnings']),
            ]);

            // Get pet
            $pet = \App\Models\Pet::findOrFail($petId);

            // Update pet health info
            $pet->update([
                'health_conditions' => CheckInPetService::healthConditionsFrom($healthData),
                'warnings' => ($healthData['warnings'] ?? '') !== '' ? $healthData['warnings'] : null,
            ]);

            // The pet's open stay — the row being edited, or a new CHECKED_IN
            // row for a new check-in. Step 4 resolves the same row.
            $tempCheckIn = DB::transaction(function () use ($pet, $feedingData, $medicationData) {
                $checkIn = $this->checkInService->findOrCreateActiveCheckIn($pet);

                $this->petService->processFeedingAndMedication($pet, $checkIn, [
                    'feeding' => $feedingData,
                    'medication' => $medicationData,
                ]);

                return $checkIn;
            });

            Log::info("CheckInApiController: Step 3 - Pet health submitted successfully [{$timestamp}]", [
                'pet_id' => $petId,
                'temp_checkin_id' => $tempCheckIn->id,
                'feeding_count' => count($feedingData),
                'medication_count' => count($medicationData),
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Pet health data submitted successfully',
                'data' => [
                    'pet_id' => $petId,
                    'temp_checkin_id' => $tempCheckIn->id,
                    'feeding_count' => count($feedingData),
                    'medication_count' => count($medicationData),
                ],
                'timestamp' => $timestamp,
            ]);

        } catch (\Exception $e) {
            $timestamp = now()->toISOString();
            Log::error("CheckInApiController: Step 3 - Pet health submission failed [{$timestamp}]", [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
                'request_data' => $request->all(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Failed to submit pet health data: '.$e->getMessage(),
                'timestamp' => $timestamp,
            ], 500);
        }
    }

    /**
     * Step 4: Submit Check-In Data
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function submitCheckInData(Request $request)
    {
        try {
            $timestamp = now()->toISOString();
            Log::info("CheckInApiController: Step 4 - Submit Check-In Data [{$timestamp}]", ['request_data' => $request->all()]);

            // Validate request
            $validator = Validator::make($request->all(), [
                'pet_id' => 'required|integer|exists:pets,id',
                'checkin_data' => 'required|array',
            ]);

            if ($validator->fails()) {
                Log::error("CheckInApiController: Step 4 - Check-In Data validation failed [{$timestamp}]", ['errors' => $validator->errors()]);

                return response()->json([
                    'success' => false,
                    'message' => 'Invalid check-in data',
                    'errors' => $validator->errors(),
                    'timestamp' => $timestamp,
                ], 422);
            }

            $petId = $request->input('pet_id');
            $checkinData = $request->input('checkin_data');

            Log::info("CheckInApiController: Step 4 - Processing check-in data [{$timestamp}]", [
                'pet_id' => $petId,
                'grooming_services' => array_keys($checkinData['grooming'] ?? []),
                'inventory_items' => count($checkinData['inventory'] ?? []),
            ]);

            // Get pet and user
            $pet = \App\Models\Pet::findOrFail($petId);
            $user = $pet->user;

            // Create or update check-in
            $checkIn = $this->checkInService->processCheckIn($user, $pet, $checkinData);

            Log::info("CheckInApiController: Step 4 - Check-in data submitted successfully [{$timestamp}]", [
                'checkin_id' => $checkIn->id,
                'pet_id' => $petId,
                'user_id' => $user->id,
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Check-in data submitted successfully',
                'data' => [
                    'checkin_id' => $checkIn->id,
                    'pet_id' => $petId,
                    'user_id' => $user->id,
                    'checkin_time' => $checkIn->check_in->toISOString(),
                ],
                'timestamp' => $timestamp,
            ]);

        } catch (\Exception $e) {
            $timestamp = now()->toISOString();
            Log::error("CheckInApiController: Step 4 - Check-in data submission failed [{$timestamp}]", [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
                'request_data' => $request->all(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Failed to submit check-in data: '.$e->getMessage(),
                'timestamp' => $timestamp,
            ], 500);
        }
    }

    /**
     * Step 5: Submit Extra Info (Inventory, Grooming, etc.)
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function submitExtraInfo(Request $request)
    {
        try {
            $timestamp = now()->toISOString();
            Log::info("CheckInApiController: Step 5 - Submit Extra Info [{$timestamp}]", ['request_data' => $request->all()]);

            // Validate request
            $validator = Validator::make($request->all(), [
                'checkin_id' => 'required|integer|exists:check_ins,id',
                'extra_data' => 'required|array',
            ]);

            if ($validator->fails()) {
                Log::error("CheckInApiController: Step 5 - Extra Info validation failed [{$timestamp}]", ['errors' => $validator->errors()]);

                return response()->json([
                    'success' => false,
                    'message' => 'Invalid extra info data',
                    'errors' => $validator->errors(),
                    'timestamp' => $timestamp,
                ], 422);
            }

            $checkinId = $request->input('checkin_id');
            $extraData = $request->input('extra_data');

            // Plan 11: data-processing consent is mandatory and enforced HERE — the
            // disabled submit button is only a convenience. The accepted version is
            // pinned on the row; step 5 runs once per pet, so every row of the
            // booking gets it.
            if (($extraData['privacyAccepted'] ?? null) !== true) {
                return response()->json([
                    'success' => false,
                    'message' => 'You must authorize the processing of your personal data.',
                    'errors' => ['extra_data.privacyAccepted' => ['The data processing policy must be accepted.']],
                    'requiresPrivacyConsent' => true,
                    'timestamp' => $timestamp,
                ], 422);
            }

            $policy = \App\Models\PrivacyPolicy::active()->first();
            if (! $policy) {
                Log::error("CheckInApiController: Step 5 - no active privacy policy to pin [{$timestamp}]");

                return response()->json([
                    'success' => false,
                    'message' => 'The data processing policy is not available. Please ask the front desk.',
                    'timestamp' => $timestamp,
                ], 422);
            }

            Log::info("CheckInApiController: Step 5 - Processing extra info [{$timestamp}]", [
                'checkin_id' => $checkinId,
                'inventory_count' => count($extraData['inventory'] ?? []),
                'grooming_services' => array_keys($extraData['grooming'] ?? []),
            ]);

            // Get check-in
            $checkIn = \App\Models\CheckIn::findOrFail($checkinId);

            $checkIn->update(['privacy_policy_id' => $policy->id]);

            // Process additional inventory if provided
            if (isset($extraData['inventory']) && is_array($extraData['inventory'])) {
                $this->checkInService->processInventory([$checkIn], $extraData['inventory']);
            }

            // Process additional grooming services if provided
            if (isset($extraData['grooming']) && is_array($extraData['grooming'])) {
                $this->checkInService->processExtraServices([$checkIn], $extraData['grooming']);
            }

            Log::info("CheckInApiController: Step 5 - Extra info submitted successfully [{$timestamp}]", [
                'checkin_id' => $checkinId,
                'processed_inventory' => count($extraData['inventory'] ?? []),
                'processed_grooming' => count($extraData['grooming'] ?? []),
            ]);

            // Step 5 is the last call of the submission sequence, so this is the
            // point where the check-in is genuinely complete. The listener is
            // queued and coalesces multi-pet submissions into one email.
            // Never let a mail problem turn a saved check-in into a 500.
            try {
                CheckInCompleted::dispatch($checkIn);
            } catch (\Throwable $mailError) {
                Log::warning("CheckInApiController: check-in confirmation failed to dispatch [{$timestamp}]", [
                    'checkin_id' => $checkinId,
                    'error' => $mailError->getMessage(),
                ]);
            }

            return response()->json([
                'success' => true,
                'message' => 'Extra info submitted successfully',
                'data' => [
                    'checkin_id' => $checkinId,
                    'processed_inventory' => count($extraData['inventory'] ?? []),
                    'processed_grooming' => count($extraData['grooming'] ?? []),
                ],
                'timestamp' => $timestamp,
            ]);

        } catch (\Exception $e) {
            $timestamp = now()->toISOString();
            Log::error("CheckInApiController: Step 5 - Extra info submission failed [{$timestamp}]", [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
                'request_data' => $request->all(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Failed to submit extra info: '.$e->getMessage(),
                'timestamp' => $timestamp,
            ], 500);
        }
    }

    /**
     * Delete the booking's pets that an edit removed in the wizard.
     *
     * Called once after the step 1-5 sequence of an edited booking, with the
     * pet ids it just saved. Every open row of the owner for any other pet is
     * deleted, so a pet removed in the wizard leaves the check-in — except a
     * SIGNED row, which only pet staff may delete; it is kept and reported in
     * `kept_signed_check_in_ids`.
     *
     * Routed in web.php, not api.php: the api group is stateless and could
     * never see that the editor is a logged-in staff member.
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function pruneBooking(Request $request)
    {
        $timestamp = now()->toISOString();

        // min:1 — an empty list would delete the whole booking.
        $validator = Validator::make($request->all(), [
            'check_in_id' => 'required|integer|exists:check_ins,id',
            'pet_ids' => 'required|array|min:1',
            'pet_ids.*' => 'integer',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Invalid booking data',
                'errors' => $validator->errors(),
                'timestamp' => $timestamp,
            ], 422);
        }

        try {
            $anchor = CheckIn::findOrFail($request->input('check_in_id'));
            $result = $this->checkInService->pruneBooking($anchor, $request->input('pet_ids'), $request->user());

            Log::info("CheckInApiController: booking pruned [{$timestamp}]", [
                'check_in_id' => $anchor->id,
                'deleted_check_in_ids' => $result['deleted'],
                'kept_signed_check_in_ids' => $result['kept_signed'],
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Booking updated',
                'data' => [
                    'deleted_check_in_ids' => $result['deleted'],
                    'kept_signed_check_in_ids' => $result['kept_signed'],
                ],
                'timestamp' => $timestamp,
            ]);
        } catch (\Exception $e) {
            Log::error("CheckInApiController: booking prune failed [{$timestamp}]", [
                'error' => $e->getMessage(),
                'request_data' => $request->all(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Failed to update booking: '.$e->getMessage(),
                'timestamp' => $timestamp,
            ], 500);
        }
    }

    /**
     * Auto-save check-in (not implemented)
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function autoSaveCheckIn(Request $request)
    {
        // This could be implemented later for periodic saving
        return response()->json([
            'success' => true,
            'message' => 'Auto-save not implemented yet',
        ]);
    }

    /**
     * Update server session with newly created check-in data
     *
     * This endpoint is called after successful check-in submission to ensure
     * that the server session contains the newly created check-in data.
     * This prevents the drop-in confirmation page from loading stale data.
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function updateSessionCheckIn(Request $request)
    {
        try {
            $validated = $request->validate([
                'checkin_data' => 'required|array',
            ]);

            $checkinData = $validated['checkin_data'];
            $checkinId = $checkinData['id'] ?? null;

            Log::info('CheckInApiController: updateSessionCheckIn', [
                'checkin_id' => $checkinId,
                'user_phone' => $checkinData['user']['info']['phone'] ?? 'UNKNOWN',
            ]);

            // Store the check-in data in session
            session(['checkin_data' => $checkinData]);

            Log::info('CheckInApiController: Session updated with new check-in', [
                'checkin_id' => $checkinId,
                'session_key' => 'checkin_data',
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Session updated with check-in data',
                'checkin_id' => $checkinId,
            ]);
        } catch (\Exception $e) {
            Log::error('CheckInApiController: updateSessionCheckIn failed', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Failed to update session: '.$e->getMessage(),
            ], 500);
        }
    }
}
