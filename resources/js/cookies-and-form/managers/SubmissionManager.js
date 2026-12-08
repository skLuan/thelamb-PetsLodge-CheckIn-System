/**
 * SubmissionManager - Manages sequential form submission and check-in process
 *
 * This manager handles the sequential submission of user and pet data to the server,
 * including validation, API calls, cookie management, and comprehensive debug logging.
 * The process is divided into 5 steps for better error handling and user experience.
 */

import { FormDataManager } from "../FormDataManager.js";

class SubmissionManager {
    /**
     * Main sequential submission method - orchestrates all 5 steps
     * @returns {Promise<void>}
     */
    static async submitSequentialCheckIn() {
        const startTime = new Date().toISOString();
        console.log(`🚀 [${startTime}] Starting sequential check-in submission...`);

        try {
            // Get complete check-in data
            const checkinData = FormDataManager.getCheckinData();

            if (!checkinData) {
                alert("No check-in data found. Please complete the form first.");
                return;
            }

            // Validate minimum required data
            if (!checkinData.user?.info?.phone || !checkinData.pets?.length) {
                alert("Please complete owner information and add at least one pet.");
                return;
            }

            // Consent gate (the button is disabled too; step 5 enforces it on the server).
            if (!checkinData.termsAccepted || !checkinData.privacyAccepted) {
                alert("Please accept the Terms and Conditions and authorize the processing of your personal data.");
                return;
            }

            // Show loading state
            const submitButton = document.querySelector("#finalSubmit") || document.querySelector("#nextStep");
            if (submitButton) {
                submitButton.disabled = true;
                submitButton.textContent = "Submitting...";
            }

            // Step 1: Send User Info
            console.log(`📝 [${new Date().toISOString()}] Step 1: Sending user info...`);
            const userResult = await this.submitUserInfo(checkinData.user.info);
            if (!userResult.success) {
                throw new Error(`Step 1 failed: ${userResult.message}`);
            }

            // Process each pet sequentially (steps 2-5 per pet)
            const pets = checkinData.pets || [];
            if (pets.length === 0) {
                throw new Error("No pets found in check-in data.");
            }

            let lastCheckinId = null;

            // Editing a booking: pets removed in the wizard are pruned after the loop.
            // Read now — clearCheckinData() below drops the editing state.
            const editingCheckInId = FormDataManager.isEditingMode()
                ? FormDataManager.getEditingCheckInId()
                : null;
            const submittedPetIds = [];

            for (let i = 0; i < pets.length; i++) {
                const petData = pets[i];
                const petName = petData?.info?.petName || `Pet ${i + 1}`;
                console.log(`🐾 [${new Date().toISOString()}] Step 2: Sending pet info for ${petName} (${i + 1}/${pets.length})...`);

                // Step 2: Send Pet Info
                const petResult = await this.submitPetInfo(userResult.data.user_id, petData.info);
                if (!petResult.success) {
                    throw new Error(`Step 2 failed for ${petName}: ${petResult.message}`);
                }

                submittedPetIds.push(petResult.data.pet_id);

                // Step 3: Send Pet Health, Feeding, and Medication
                console.log(`🏥 [${new Date().toISOString()}] Step 3: Sending pet health data for ${petName}...`);
                const healthResult = await this.submitPetHealth(
                    petResult.data.pet_id,
                    petData.health || {},
                    petData.feeding || [],
                    petData.medication || []
                );
                if (!healthResult.success) {
                    throw new Error(`Step 3 failed for ${petName}: ${healthResult.message}`);
                }

                // Step 4: Send Check-In Data
                console.log(`📋 [${new Date().toISOString()}] Step 4: Sending check-in data for ${petName}...`);
                const checkinResult = await this.submitCheckInData(petResult.data.pet_id, checkinData);
                if (!checkinResult.success) {
                    throw new Error(`Step 4 failed for ${petName}: ${checkinResult.message}`);
                }

                lastCheckinId = checkinResult.data.checkin_id;

                // Step 5: Send Extra Info
                console.log(`📦 [${new Date().toISOString()}] Step 5: Sending extra info for ${petName}...`);

                // Grooming is per-mascot: only submit it for pets selected in grooming.pets.
                const grooming = checkinData.grooming || {};
                const selectedGroomingPets = grooming.pets;
                const petTakesGrooming = Array.isArray(selectedGroomingPets)
                    ? selectedGroomingPets.includes(i)
                    : true; // backward-compat: no pets array → apply to all

                // `pets` / `petsChosen` are selector state, not services.
                const { pets: _groomingPets, petsChosen: _petsChosen, ...groomingServices } = grooming;
                const extraResult = await this.submitExtraInfo(lastCheckinId, {
                    inventory: checkinData.inventory || [],
                    grooming: petTakesGrooming ? groomingServices : {},
                    // Required by step 5; the server pins the active policy version on this row.
                    privacyAccepted: checkinData.privacyAccepted === true
                });
                if (!extraResult.success) {
                    throw new Error(`Step 5 failed for ${petName}: ${extraResult.message}`);
                }

                console.log(`✅ [${new Date().toISOString()}] Pet ${petName} (${i + 1}/${pets.length}) submitted successfully.`);
            }

            const endTime = new Date().toISOString();
            console.log(`✅ [${endTime}] Sequential check-in completed successfully!`);

            if (editingCheckInId) {
                await this.pruneBooking(editingCheckInId, submittedPetIds);
            }

            // CRITICAL FIX: Update server session with newly created check-in data
            // This ensures the confirmation page loads the correct new check-in, not the old one
            console.log(`📡 [${new Date().toISOString()}] Updating server session with new check-in data...`);
            const checkinDataWithId = {
                ...checkinData,
                id: lastCheckinId
            };
            
            try {
                const sessionResponse = await fetch('/api/update-session-checkin', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content,
                    },
                    body: JSON.stringify({ checkin_data: checkinDataWithId })
                });
                
                if (sessionResponse.ok) {
                    console.log(`✅ [${new Date().toISOString()}] Server session updated with new check-in ID: ${lastCheckinId}`);
                } else {
                    console.warn(`⚠️ [${new Date().toISOString()}] Session update response not ok:`, sessionResponse.status);
                }
            } catch (sessionError) {
                console.warn(`⚠️ [${new Date().toISOString()}] Session update failed (non-critical):`, sessionError.message);
            }

            // Clear the cookie after successful submission
            FormDataManager.clearCheckinData();

            // Show countdown timer and redirect to home page after 60 seconds
            window.location.href = '/view-check-in?phone=' + checkinData.user.info.phone;
            //;
            //this.showCountdownAndRedirect();

        } catch (error) {
            const errorTime = new Date().toISOString();
            console.error(`❌ [${errorTime}] Sequential submission failed:`, error);

            // Re-enable button
            const submitButton = document.querySelector("#finalSubmit") || document.querySelector("#nextStep");
            if (submitButton) {
                submitButton.disabled = false;
                submitButton.textContent = "Submit Check-in";
            }

            alert(`An error occurred during submission: ${error.message}`);
        }
    }

    /**
     * Show countdown timer and redirect to home page after 60 seconds
     */
    static showCountdownAndRedirect() {
        // Create countdown overlay
        const overlay = document.createElement('div');
        overlay.id = 'countdown-overlay';
        overlay.style.cssText = `
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(0, 0, 0, 0.8);
            display: flex;
            flex-direction: column;
            justify-content: center;
            align-items: center;
            z-index: 9999;
            color: white;
            font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
        `;

        const message = document.createElement('div');
        message.style.cssText = `
            font-size: 24px;
            margin-bottom: 20px;
            text-align: center;
        `;
        message.textContent = 'Check-in completed successfully!';

        const countdown = document.createElement('div');
        countdown.style.cssText = `
            font-size: 48px;
            font-weight: bold;
            color: #10b981;
        `;
        countdown.textContent = '60';

        const redirectText = document.createElement('div');
        redirectText.style.cssText = `
            font-size: 16px;
            margin-top: 20px;
            color: #9ca3af;
        `;
        redirectText.textContent = 'Redirecting to home page...';

        overlay.appendChild(message);
        overlay.appendChild(countdown);
        overlay.appendChild(redirectText);
        document.body.appendChild(overlay);

        // Countdown timer
        let secondsLeft = 60;
        const timer = setInterval(() => {
            secondsLeft--;
            countdown.textContent = secondsLeft.toString();

            if (secondsLeft <= 0) {
                clearInterval(timer);
                window.location.href = '/';
            }
        }, 1000);
    }

    /**
     * Step 1: Submit User Info (create or verify user)
     * @param {Object} userInfo - User information object
     * @returns {Promise<Object>} API response
     */
    static async submitUserInfo(userInfo) {
        const timestamp = new Date().toISOString();
        console.log(`👤 [${timestamp}] Step 1 - Submitting user info:`, {
            phone: userInfo.phone,
            name: userInfo.name,
            email: userInfo.email
        });

        try {
            const response = await fetch('/api/checkin/step1/user-info', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || ''
                },
                body: JSON.stringify({
                    user_info: userInfo
                })
            });

            const result = await response.json();
            console.log(`📨 [${new Date().toISOString()}] Step 1 API Response:`, result);

            if (!result.success) {
                console.error(`❌ [${new Date().toISOString()}] Step 1 failed:`, result);
            }

            return result;
        } catch (error) {
            console.error(`❌ [${new Date().toISOString()}] Step 1 network error:`, error);
            throw error;
        }
    }

    /**
     * Step 2: Submit Pet Info
     * @param {number} userId - User ID from step 1
     * @param {Object} petInfo - Pet information object
     * @returns {Promise<Object>} API response
     */
    static async submitPetInfo(userId, petInfo) {
        const timestamp = new Date().toISOString();
        console.log(`🐕 [${timestamp}] Step 2 - Submitting pet info:`, {
            user_id: userId,
            pet_name: petInfo.petName,
            pet_type: petInfo.petType,
            pet_breed: petInfo.petBreed
        });

        try {
            const response = await fetch('/api/checkin/step2/pet-info', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || ''
                },
                body: JSON.stringify({
                    user_id: userId,
                    pet_info: petInfo
                })
            });

            const result = await response.json();
            console.log(`📨 [${new Date().toISOString()}] Step 2 API Response:`, result);

            if (!result.success) {
                console.error(`❌ [${new Date().toISOString()}] Step 2 failed:`, result);
            }

            return result;
        } catch (error) {
            console.error(`❌ [${new Date().toISOString()}] Step 2 network error:`, error);
            throw error;
        }
    }

    /**
     * Step 3: Submit Pet Health, Feeding, and Medication
     * @param {number} petId - Pet ID from step 2
     * @param {Object} healthData - Health information
     * @param {Array} feedingData - Feeding schedule
     * @param {Array} medicationData - Medication schedule
     * @returns {Promise<Object>} API response
     */
    static async submitPetHealth(petId, healthData, feedingData, medicationData) {
        const timestamp = new Date().toISOString();
        console.log(`💊 [${timestamp}] Step 3 - Submitting pet health:`, {
            pet_id: petId,
            feeding_count: feedingData.length,
            medication_count: medicationData.length,
            has_warnings: !!healthData.warnings
        });

        try {
            const response = await fetch('/api/checkin/step3/pet-health', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || ''
                },
                body: JSON.stringify({
                    pet_id: petId,
                    health_data: healthData,
                    feeding_data: feedingData,
                    medication_data: medicationData
                })
            });

            const result = await response.json();
            console.log(`📨 [${new Date().toISOString()}] Step 3 API Response:`, result);

            if (!result.success) {
                console.error(`❌ [${new Date().toISOString()}] Step 3 failed:`, result);
            }

            return result;
        } catch (error) {
            console.error(`❌ [${new Date().toISOString()}] Step 3 network error:`, error);
            throw error;
        }
    }

    /**
     * Step 4: Submit Check-In Data
     * @param {number} petId - Pet ID from step 2
     * @param {Object} checkinData - Complete check-in data
     * @returns {Promise<Object>} API response
     */
    static async submitCheckInData(petId, checkinData) {
        const timestamp = new Date().toISOString();
        console.log(`🏨 [${timestamp}] Step 4 - Submitting check-in data:`, {
            pet_id: petId,
            has_inventory: !!(checkinData.inventory && checkinData.inventory.length),
            has_grooming: !!(checkinData.grooming && Object.keys(checkinData.grooming).length)
        });

        try {
            const response = await fetch('/api/checkin/step4/checkin-data', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || ''
                },
                body: JSON.stringify({
                    pet_id: petId,
                    checkin_data: checkinData
                })
            });

            const result = await response.json();
            console.log(`📨 [${new Date().toISOString()}] Step 4 API Response:`, result);

            if (!result.success) {
                console.error(`❌ [${new Date().toISOString()}] Step 4 failed:`, result);
            }

            return result;
        } catch (error) {
            console.error(`❌ [${new Date().toISOString()}] Step 4 network error:`, error);
            throw error;
        }
    }

    /**
     * Step 5: Submit Extra Info
     * @param {number} checkinId - Check-in ID from step 4
     * @param {Object} extraData - Extra information (inventory, grooming)
     * @returns {Promise<Object>} API response
     */
    static async submitExtraInfo(checkinId, extraData) {
        const timestamp = new Date().toISOString();
        console.log(`📋 [${timestamp}] Step 5 - Submitting extra info:`, {
            checkin_id: checkinId,
            inventory_count: extraData.inventory ? extraData.inventory.length : 0,
            grooming_services: extraData.grooming ? Object.keys(extraData.grooming) : []
        });

        try {
            const response = await fetch('/api/checkin/step5/extra-info', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || ''
                },
                body: JSON.stringify({
                    checkin_id: checkinId,
                    extra_data: extraData
                })
            });

            const result = await response.json();
            console.log(`📨 [${new Date().toISOString()}] Step 5 API Response:`, result);

            if (!result.success) {
                console.error(`❌ [${new Date().toISOString()}] Step 5 failed:`, result);
            }

            return result;
        } catch (error) {
            console.error(`❌ [${new Date().toISOString()}] Step 5 network error:`, error);
            throw error;
        }
    }

    /**
     * After an edited booking is saved, delete the pets removed from it in the wizard.
     * Non-critical: everything kept is already saved, and a leftover pet can still be
     * removed from /view-check-in.
     * @param {number|string} checkInId - The booking being edited (its first check-in)
     * @param {number[]} petIds - Pet ids the submission just saved
     * @returns {Promise<void>}
     */
    static async pruneBooking(checkInId, petIds) {
        try {
            // web route, not /api: it needs the session to tell whether staff is editing.
            const response = await fetch('/check-in/booking/prune', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || ''
                },
                body: JSON.stringify({
                    check_in_id: Number(checkInId),
                    pet_ids: petIds
                })
            });

            const result = await response.json();
            if (result.success) {
                console.log(`✂️ [${new Date().toISOString()}] Booking pruned:`, result.data.deleted_check_in_ids);
                if (result.data.kept_signed_check_in_ids?.length) {
                    alert('A pet you removed has already signed its drop-in, so it stays on the check-in. Only pet staff can remove it.');
                }
            } else {
                console.warn(`⚠️ [${new Date().toISOString()}] Booking prune failed (non-critical):`, result);
            }
        } catch (error) {
            console.warn(`⚠️ [${new Date().toISOString()}] Booking prune failed (non-critical):`, error.message);
        }
    }

    /**
     * Legacy method for backward compatibility - redirects to new sequential method
     * @returns {Promise<void>}
     */
    static async submitFinalCheckIn() {
        console.warn("⚠️ submitFinalCheckIn is deprecated. Using new sequential submission method.");
        return this.submitSequentialCheckIn();
    }

    /**
     * Handles next step navigation and form processing
     * @param {number} step - Current step index
     * @param {Object} data - Form data from current step
     * @param {number|null} selectedPetIndex - Index of selected pet
     * @returns {boolean} True if navigation should proceed
     */
    static handleNextStep(step, data, selectedPetIndex) {
        let success = false;

        if (step === FORM_CONFIG.STEPS.PET_INFO - 1) { // Pet info step
            if (selectedPetIndex !== null) {
                // Update existing pet
                success = FormDataManager.handleFormStep(step, data, selectedPetIndex);
            } else if (FormDataManager.getAllPetsFromCheckin().length === 0) {
                // Only add new pet if no pets exist
                success = FormDataManager.handleFormStep(step, data, selectedPetIndex);
            } else {
                // Do nothing if pets exist and none selected
                success = true; // Allow navigation
            }

            if (success) {
                PetPillManager.addPetPillsToContainer();
            }
        } else {
            // For other steps, proceed normally
            success = FormDataManager.handleFormStep(step, data, selectedPetIndex);
        }

        return success;
    }
}

// Import required modules for handleNextStep
import config from "../config.js";
import { PetPillManager } from "./PetPillManager.js";

const { FORM_CONFIG } = config;

export { SubmissionManager };