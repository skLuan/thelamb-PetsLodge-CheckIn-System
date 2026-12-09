/**
 * PopupManager - Manages popup interactions for feeding/medication and terms
 *
 * This manager handles all popup-related functionality including opening/closing
 * popups, form submissions, and user interactions within popups.
 */

import { FormDataManager } from "../FormDataManager.js";
import { FormHandler } from "./FormHandler.js";
import { FormUpdater } from "../reactivitySystem/FormUpdater.js";

class PopupManager {
    /**
     * Initializes feeding/medication popup event handlers
     */
    static initializeFeedingMedicationPopup() {
        const addFeedMedButtons = document.querySelectorAll(".btn-add-feeding-med");
        const popup = document.querySelector("#feedingMedicationPopup");
        // Only the wizard has this popup; any other page that loads form-processor
        // used to throw here ("reading 'querySelector'") and abort the rest of init.
        if (!popup) return;
        const popupForm = popup.querySelector("#feedingPopupForm");
        const popButtons = popup.querySelectorAll("button");
        const submitPopBtn = popup.querySelector("button[type='submit']");
        const dayTimeCheckboxes = popup.querySelectorAll('input[name="day_time[]"]');
        const typeRadios = popup.querySelectorAll('input[name="type"]');
        const feedingApplyTo = popup.querySelector("#feedingApplyTo");
        const feedingApplyToContainer = popup.querySelector("#feedingApplyToContainer");

        // Inline validation message under the time-of-day buttons (no alert()).
        const feedingError = popup.querySelector("#feedingPopupError");
        const showFeedingError = (message) => {
            if (!feedingError) return;
            feedingError.textContent = message || "";
            feedingError.classList.toggle("hidden", !message);
        };
        const clearFeedingError = () => showFeedingError(null);
        popup.querySelector('[name="feeding_med_details"]')?.addEventListener("input", clearFeedingError);

        // Handle day_time checkbox changes for visual feedback
        dayTimeCheckboxes.forEach(checkbox => {
            checkbox.addEventListener('change', function() {
                if (this.checked) clearFeedingError();
                const label = this.closest('label');
                const div = label.querySelector('.btn-day-time');
                if (this.checked) {
                    div.classList.remove('bg-gray-100', 'text-gray-700');
                    div.classList.add('bg-blue-500', 'text-white');
                } else {
                    div.classList.remove('bg-blue-500', 'text-white');
                    div.classList.add('bg-gray-100', 'text-gray-700');
                }
            });
        });

        // Handle type radio button changes for visual feedback
        typeRadios.forEach(radio => {
            radio.addEventListener('change', function() {
                clearFeedingError();
                const label = this.closest('label');
                const div = label.querySelector('div');
                typeRadios.forEach(r => {
                    const l = r.closest('label');
                    const d = l.querySelector('div');
                    d.classList.remove('bg-blue-500', 'text-white');
                    d.classList.add('bg-gray-lightest', 'text-gray');
                });
                if (this.checked) {
                    div.classList.remove('bg-gray-lightest', 'text-gray');
                    div.classList.add('bg-blue-500', 'text-white');
                }
            });
        });

        // "Same feeding for all" checkbox: highlight all pet pills when checked,
        // and hide the per-pet "Apply to" selector (not needed when applying to all).
        const sameFeedingForAllCheckbox = document.getElementById("sameFeedingForAll");
        const syncApplyToVisibility = () => {
            if (feedingApplyToContainer) {
                const applyToAll = sameFeedingForAllCheckbox ? sameFeedingForAllCheckbox.checked : false;
                feedingApplyToContainer.classList.toggle("hidden", applyToAll);
            }
        };
        if (sameFeedingForAllCheckbox) {
            sameFeedingForAllCheckbox.addEventListener("change", function () {
                document.querySelectorAll("#petPillsContainer .pill")
                    .forEach((pill) => pill.classList.toggle("selected", this.checked));
                syncApplyToVisibility();
                // Re-render feeding/medication (flat vs grouped-by-pet view)
                FormDataManager.updateFeedingMedicationUI(FormDataManager.getAllPetsFromCheckin());
            });
        }

        // "Apply to" selector: re-populate the popup with the chosen pet's existing data.
        if (feedingApplyTo) {
            feedingApplyTo.addEventListener("change", function () {
                const pets = FormDataManager.getAllPetsFromCheckin();
                const chosenIndex = parseInt(feedingApplyTo.value, 10);

                // Clear current selections + visual feedback first.
                dayTimeCheckboxes.forEach((cb) => {
                    cb.checked = false;
                    const div = cb.closest('label').querySelector('.btn-day-time');
                    if (div) {
                        div.classList.remove('bg-blue-500', 'text-white');
                        div.classList.add('bg-gray-100', 'text-gray-700');
                    }
                });
                typeRadios.forEach((r) => {
                    r.checked = false;
                    const div = r.closest('label').querySelector('div');
                    if (div) {
                        div.classList.remove('bg-blue-500', 'text-white');
                        div.classList.add('bg-gray-lightest', 'text-gray');
                    }
                });
                const detailsField = popup.querySelector('[name="feeding_med_details"]');
                if (detailsField) detailsField.value = '';

                FormUpdater.populateFeedingMedicationPopup(
                    pets,
                    Number.isInteger(chosenIndex) ? chosenIndex : null
                );
            });
        }

        // Handle popup opening
        addFeedMedButtons.forEach((btn) => {
            btn.addEventListener("click", function (e) {
                e.preventDefault();
                const period = btn.getAttribute('data-period') || 'morning';
                console.log("[PopupManager] Add button clicked, period:", period);

                // Pre-select the time in the popup (checkbox instead of radio)
                const timeCheckbox = document.querySelector(`input[name="day_time[]"][value="${period}"]`);
                if (timeCheckbox) {
                    console.log("[PopupManager] Pre-selecting time checkbox for period:", period);
                    timeCheckbox.checked = true;
                    // Trigger change event to update visual feedback
                    timeCheckbox.dispatchEvent(new Event('change', { bubbles: true }));
                } else {
                    console.warn("[PopupManager] Time checkbox not found for period:", period);
                }

                // Populate popup with existing data from cookie (for editing)
                console.log("[PopupManager] Attempting to populate popup with existing data...");
                const pets = FormDataManager.getAllPetsFromCheckin();
                console.log("[PopupManager] Pets data:", pets);
                FormUpdater.populateFeedingMedicationPopup(pets);

                // Populate the "Apply to" pet selector
                if (feedingApplyTo) {
                    feedingApplyTo.innerHTML = "";
                    pets.forEach((pet, index) => {
                        const option = document.createElement("option");
                        option.value = index;
                        option.textContent = pet.petName || `Pet ${index + 1}`;
                        feedingApplyTo.appendChild(option);
                    });

                    // Pre-select the currently selected pet pill (if any)
                    const selectedIndex = FormDataManager.getCurrentSelectedPetIndex();
                    if (selectedIndex !== null) {
                        feedingApplyTo.value = selectedIndex;
                    }

                    syncApplyToVisibility();
                }

                if (popup) {
                    console.log("[PopupManager] Opening feeding/medication popup");
                    popup.classList.remove("translate-y-[75vh]");
                    popup.classList.add("translate-y-0");
                }
            });
        });

        // Handle popup form submission
        submitPopBtn.addEventListener("click", function (e) {
            e.preventDefault();
            console.log("Submit button clicked");

            const data = FormHandler.extractFormInputValues("#feedingPopupForm");
            console.log("Extracted form data:", data);

            // Validate required fields - day_time is now an array
            if (!data.day_time || !Array.isArray(data.day_time) || data.day_time.length === 0 || !data.type || !data.feeding_med_details?.trim()) {
                console.warn("Validation failed:", { day_time: data.day_time, type: data.type, details: data.feeding_med_details });
                showFeedingError(
                    !data.day_time || data.day_time.length === 0
                        ? "Select at least one time of day."
                        : !data.type
                            ? "Choose Food or Medication."
                            : "Enter the feeding/medication details."
                );
                return;
            }
            showFeedingError(null);

            console.log("Saving feeding/medication data for times:", data.day_time);

            // Determine target pets: "same feeding for all" → every pet, else the pet chosen in "Apply to".
            const allPets = FormDataManager.getAllPetsFromCheckin();
            const feedingType = data.type === "food" ? "feeding" : "medication";
            const applyToAll = sameFeedingForAllCheckbox ? sameFeedingForAllCheckbox.checked : false;

            let targetIndexes;
            if (applyToAll) {
                targetIndexes = allPets.map((_, index) => index);
            } else {
                const chosenIndex = feedingApplyTo ? parseInt(feedingApplyTo.value, 10) : 0;
                targetIndexes = [Number.isInteger(chosenIndex) ? chosenIndex : 0];
            }

            // Create an entry for each selected time
            data.day_time.forEach((time) => {
                const itemData = {
                    day_time: time,
                    type: data.type,
                    feeding_med_details: data.feeding_med_details.trim()
                };

                console.log("Creating entry for time:", time, "with data:", itemData, "targets:", targetIndexes);

                targetIndexes.forEach((index) => {
                    FormDataManager.addPetFeedingOrMedication(index, feedingType, itemData);
                });
            });

            // Reset form after successful submission
            popupForm.reset();
            
            // Reset visual feedback for all checkboxes and radios
            dayTimeCheckboxes.forEach(checkbox => {
                const label = checkbox.closest('label');
                const div = label.querySelector('.btn-day-time');
                div.classList.remove('bg-blue-500', 'text-white');
                div.classList.add('bg-gray-100', 'text-gray-700');
            });
            
            typeRadios.forEach(radio => {
                const label = radio.closest('label');
                const div = label.querySelector('div');
                div.classList.remove('bg-blue-500', 'text-white');
                div.classList.add('bg-gray-lightest', 'text-gray');
            });

            // Close popup
            popup.classList.add("translate-y-[75vh]");
            popup.classList.remove("translate-y-0");
        });

        // Handle popup button styling
        popButtons.forEach((btn) => {
            btn.addEventListener("click", function (e) {
                e.preventDefault();
                popButtons.forEach((b) => {
                    b.classList.add("shadow");
                    b.classList.remove("active");
                });
                btn.classList.add("active");
                btn.classList.remove("shadow");
            });
        });

        // Handle popup closing on outside click
        document.addEventListener("click", function (e) {
            if (
                popup &&
                !popup.contains(e.target) &&
                !e.target.closest(".btn-add-feeding-med")
            ) {
                popup.classList.add("translate-y-[75vh]");
                popup.classList.remove("translate-y-0");
            }
        });
    }

    /**
     * Initializes grooming in-page form event handlers
     */
    static initializeGroomingPopup() {
        const groomingPopup = document.getElementById('groomingPopup');
        console.log('🔧 [PopupManager] Initializing grooming form:', groomingPopup ? 'FOUND' : 'NOT FOUND');
        if (!groomingPopup) {
            console.error('❌ [PopupManager] Grooming form element not found in DOM');
            return;
        }

        const groomingCheckboxes = groomingPopup.querySelectorAll('input[name="groomingOptions[]"]');
        const groomingNotesTextarea = document.getElementById('groomingNotes');
        const groomingAcknowledgedCheckbox = document.getElementById('groomingAcknowledged');

        // Handle grooming checkbox changes for mutual exclusivity and conditional notes display
        groomingCheckboxes.forEach(checkbox => {
            checkbox.addEventListener('change', function() {
                if (this.checked) {
                    if (this.value === 'no') {
                        // If "no" is checked, uncheck all other checkboxes
                        groomingCheckboxes.forEach(cb => {
                            if (cb !== this) {
                                cb.checked = false;
                            }
                        });
                    } else {
                        // If any other option is checked, uncheck "no"
                        const noCheckbox = Array.from(groomingCheckboxes).find(cb => cb.value === 'no');
                        if (noCheckbox) {
                            noCheckbox.checked = false;
                        }
                    }
                }

                const hasGroomingSelected = Array.from(groomingCheckboxes).some(cb =>
                    cb.checked && cb.value !== 'no'
                );

                const notesContainer = groomingPopup.querySelector('.conditional-grooming-notes-popup');
                const appointmentContainer = groomingPopup.querySelector('.conditional-grooming-appointment-popup');
                
                if (hasGroomingSelected) {
                    notesContainer.style.display = '';
                    appointmentContainer.style.display = '';
                } else {
                    notesContainer.style.display = 'none';
                    appointmentContainer.style.display = 'none';
                    // Clear the notes field
                    if (groomingNotesTextarea) {
                        groomingNotesTextarea.value = '';
                    }
                    // Clear the appointment day selection
                    const appointmentRadios = groomingPopup.querySelectorAll('input[name="groomingAppointmentDay"]');
                    appointmentRadios.forEach(radio => {
                        radio.checked = false;
                    });
                }

                // Auto-save grooming data when options change
                PopupManager.saveGroomingData();
            });
        });

        // Handle grooming acknowledged checkbox
        if (groomingAcknowledgedCheckbox) {
            groomingAcknowledgedCheckbox.addEventListener('change', function() {
                PopupManager.saveGroomingData();
            });
        }

        // Handle appointment day radio changes
        const appointmentRadios = groomingPopup.querySelectorAll('input[name="groomingAppointmentDay"]');
        appointmentRadios.forEach(radio => {
            radio.addEventListener('change', function() {
                PopupManager.saveGroomingData();
            });
        });

        // Handle notes textarea changes
        if (groomingNotesTextarea) {
            groomingNotesTextarea.addEventListener('input', function() {
                PopupManager.saveGroomingData();
            });
        }

        // Load existing grooming data on initialization
        PopupManager.loadGroomingData();
    }

    /**
     * Save grooming data to FormDataManager
     */
    static saveGroomingData() {
        const groomingPopup = document.getElementById('groomingPopup');
        if (!groomingPopup) return;

        const groomingCheckboxes = groomingPopup.querySelectorAll('input[name="groomingOptions[]"]');
        const groomingNotesTextarea = document.getElementById('groomingNotes');
        const groomingAcknowledgedCheckbox = document.getElementById('groomingAcknowledged');

        // Check if any grooming service is selected
        const hasGroomingSelected = Array.from(groomingCheckboxes).some(cb =>
            cb.checked && cb.value !== 'no'
        );

        // If grooming is selected, validate that appointment day is selected
        if (hasGroomingSelected) {
            const appointmentRadios = groomingPopup.querySelectorAll('input[name="groomingAppointmentDay"]');
            const appointmentDaySelected = Array.from(appointmentRadios).some(radio => radio.checked);
            
            if (!appointmentDaySelected) {
                // Don't save yet, waiting for appointment day selection
                return;
            }
        }

        // Collect grooming data
        const groomingData = {};
        groomingCheckboxes.forEach(checkbox => {
            groomingData[checkbox.value] = checkbox.checked;
        });

        // Get selected appointment day if grooming is selected
        if (hasGroomingSelected) {
            const appointmentRadios = groomingPopup.querySelectorAll('input[name="groomingAppointmentDay"]');
            const selectedAppointment = Array.from(appointmentRadios).find(radio => radio.checked);
            if (selectedAppointment) {
                groomingData.appointmentDay = selectedAppointment.value;
            }
        }

        const groomingNotes = groomingNotesTextarea ? groomingNotesTextarea.value.trim() : '';
        const groomingAcknowledged = groomingAcknowledgedCheckbox ? groomingAcknowledgedCheckbox.checked : false;

        // Save to FormDataManager
        FormDataManager.updateCheckinData({
            grooming: groomingData,
            groomingDetails: groomingNotes,
            groomingAcknowledged: groomingAcknowledged
        });
    }

    /**
     * Load grooming data from FormDataManager
     */
    static loadGroomingData() {
        const checkinData = FormDataManager.getCheckinData();
        if (!checkinData?.grooming) return;

        const groomingPopup = document.getElementById('groomingPopup');
        if (!groomingPopup) return;

        const groomingCheckboxes = groomingPopup.querySelectorAll('input[name="groomingOptions[]"]');
        const groomingNotesTextarea = document.getElementById('groomingNotes');
        const groomingAcknowledgedCheckbox = document.getElementById('groomingAcknowledged');

        // Pre-populate checkboxes
        groomingCheckboxes.forEach(checkbox => {
            checkbox.checked = checkinData.grooming[checkbox.value] || false;
        });

        // Pre-populate notes
        if (groomingNotesTextarea && checkinData.groomingDetails) {
            groomingNotesTextarea.value = checkinData.groomingDetails;
        }

        // Pre-populate acknowledgment
        if (groomingAcknowledgedCheckbox && checkinData.groomingAcknowledged) {
            groomingAcknowledgedCheckbox.checked = true;
        }

        // Pre-populate appointment day
        if (checkinData.grooming.appointmentDay) {
            const appointmentRadios = groomingPopup.querySelectorAll('input[name="groomingAppointmentDay"]');
            const selectedRadio = Array.from(appointmentRadios).find(radio => radio.value === checkinData.grooming.appointmentDay);
            if (selectedRadio) {
                selectedRadio.checked = true;
            }
        }

        // Show/hide notes and appointment containers based on selections
        const hasGroomingSelected = Array.from(groomingCheckboxes).some(cb =>
            cb.checked && cb.value !== 'no'
        );
        const notesContainer = groomingPopup.querySelector('.conditional-grooming-notes-popup');
        const appointmentContainer = groomingPopup.querySelector('.conditional-grooming-appointment-popup');
        if (notesContainer) {
            notesContainer.style.display = hasGroomingSelected ? '' : 'none';
        }
        if (appointmentContainer) {
            appointmentContainer.style.display = hasGroomingSelected ? '' : 'none';
        }
    }

    /**
     * Renders one checkbox per pet into #groomingPetSelector and keeps
     * grooming.pets (pet INDEXES, read by SubmissionManager) in sync.
     * Called on step entry and whenever the pets change (re-render on demand:
     * UIManager only paints the step in ?step=, AGENTS §6 rule 2).
     */
    static renderGroomingPetSelector() {
        const container = document.getElementById('groomingPetSelector');
        if (!container) return;

        const pets = FormDataManager.getAllPetsFromCheckin();
        const checkinData = FormDataManager.getCheckinData() || {};
        // Until the client ticks/unticks a pet (`grooming.petsChosen`), every pet
        // takes the service — the old behaviour when no selector existed — and pets
        // added later join automatically. Persisted so the submission matches the screen.
        const chosen = checkinData.grooming?.petsChosen === true;
        const selected = chosen && Array.isArray(checkinData.grooming?.pets)
            ? checkinData.grooming.pets.filter((i) => Number.isInteger(i) && i < pets.length)
            : pets.map((_, i) => i);
        if (JSON.stringify(checkinData.grooming?.pets) !== JSON.stringify(selected)) {
            FormDataManager.updateCheckinData({ grooming: { pets: selected } });
        }

        container.innerHTML = '';
        if (pets.length === 0) {
            container.innerHTML = '<p class="text-sm text-gray-500">Add a pet first.</p>';
            return;
        }

        pets.forEach((pet, index) => {
            const label = document.createElement('label');
            label.className = 'flex items-center gap-2 cursor-pointer';
            const input = document.createElement('input');
            input.type = 'checkbox';
            input.className = 'grooming-pet-checkbox h-4 w-4 border-gray-300 rounded';
            input.value = String(index);
            input.checked = selected.includes(index);
            input.addEventListener('change', () => {
                const picked = Array.from(container.querySelectorAll('.grooming-pet-checkbox'))
                    .filter((cb) => cb.checked)
                    .map((cb) => Number(cb.value));
                FormDataManager.updateCheckinData({ grooming: { pets: picked, petsChosen: true } });
            });
            const span = document.createElement('span');
            span.className = 'text-sm font-medium';
            span.textContent = pet.petName || `Pet ${index + 1}`;
            label.append(input, span);
            container.appendChild(label);
        });
    }

    /**
     * Updates the grooming summary in the receipt section
     */
    static updateGroomingSummary() {
        const groomingSummary = document.getElementById('groomingSummary');
        const groomingAcknowledgedCheckbox = document.getElementById('groomingAcknowledged');

        if (!groomingSummary || !groomingAcknowledgedCheckbox) return;

        const checkinData = FormDataManager.getCheckinData();
        if (!checkinData?.grooming) return;

        let summaryHTML = '';

        // Build summary of selected grooming options
        const selectedServices = Object.entries(checkinData.grooming)
            .filter(([key, value]) => value && !['no', 'appointmentDay', 'pets', 'petsChosen'].includes(key))
            .map(([key]) => key.charAt(0).toUpperCase() + key.slice(1));

        if (selectedServices.length > 0) {
            summaryHTML += `<div class="font-semibold text-green-800 mb-1">🛁 Grooming Services: ${selectedServices.join(', ')}</div>`;
            
            // Add appointment day if grooming services are selected
            if (checkinData.grooming.appointmentDay) {
                summaryHTML += `<div class="pl-4 text-sm">📅 Appointment Day: ${checkinData.grooming.appointmentDay}</div>`;
            }
        } else {
            summaryHTML += `<div class="font-semibold text-gray-600 mb-1">No grooming services selected</div>`;
        }

        if (checkinData.groomingDetails) {
            summaryHTML += `<div class="pl-4 text-sm">📝 ${checkinData.groomingDetails}</div>`;
        }

        groomingSummary.innerHTML = summaryHTML;

        // Auto-check the acknowledgment checkbox if grooming is acknowledged
        if (checkinData.groomingAcknowledged) {
            groomingAcknowledgedCheckbox.checked = true;
        }
    }

    /**
     * Initializes terms and conditions popup event handlers
     */
    static initializeTermsPopup() {
        const termsPopup = document.getElementById('termsConditionsPopup');
        console.log('🔧 [PopupManager] Initializing terms popup:', termsPopup ? 'FOUND' : 'NOT FOUND');
        if (!termsPopup) {
            console.error('❌ [PopupManager] Terms popup element not found in DOM');
            return;
        }

        const termsContent = document.getElementById('termsContent');
        const termsAcceptedCheckbox = document.getElementById('termsAccepted');
        const closeTermsPopupBtn = document.getElementById('closeTermsPopup');
        const continueButton = document.getElementById('continueButton');

        // Enable checkbox and adjust opacity when scrolled to bottom
        if (termsContent && termsAcceptedCheckbox) {
            // Set initial opacity
            termsAcceptedCheckbox.style.opacity = '0.4';

            termsContent.addEventListener('scroll', function() {
                const isAtBottom = Math.abs(this.scrollHeight - this.clientHeight - this.scrollTop) < 1;
                termsAcceptedCheckbox.disabled = !isAtBottom;
                termsAcceptedCheckbox.style.opacity = isAtBottom ? '1.0' : '0.4';
            });
        }

        // Handle terms acceptance
        if (termsAcceptedCheckbox) {
            termsAcceptedCheckbox.addEventListener('change', function() {
                if (this.checked) {
                    FormDataManager.setTermsAccepted(true);
                    // Update the finalTermsAccepted checkbox in the receipt section
                    const finalTermsCheckbox = document.getElementById('finalTermsAccepted');
                    if (finalTermsCheckbox) {
                        finalTermsCheckbox.checked = true;
                    }
                    // Show continue button
                    if (continueButton) {
                        continueButton.classList.remove('hidden');
                    }
                } else {
                    FormDataManager.setTermsAccepted(false);
                    // Update the finalTermsAccepted checkbox in the receipt section
                    const finalTermsCheckbox = document.getElementById('finalTermsAccepted');
                    if (finalTermsCheckbox) {
                        finalTermsCheckbox.checked = false;
                    }
                    // Hide continue button
                    if (continueButton) {
                        continueButton.classList.add('hidden');
                    }
                }
            });
        }

        // Add initialization check for terms acceptance state on load
        // This ensures the button state persists across page reloads
        const checkinData = FormDataManager.getCheckinData();
        if (checkinData?.termsAccepted) {
            if (continueButton) {
                continueButton.classList.remove('hidden');
            }
            if (termsAcceptedCheckbox) {
                termsAcceptedCheckbox.checked = true;
            }
            // Also update the finalTermsAccepted checkbox in the receipt section
            const finalTermsCheckbox = document.getElementById('finalTermsAccepted');
            if (finalTermsCheckbox) {
                finalTermsCheckbox.checked = true;
            }
        } else {
            if (continueButton) {
                continueButton.classList.add('hidden');
            }
            if (termsAcceptedCheckbox) {
                termsAcceptedCheckbox.checked = false;
            }
            // Also update the finalTermsAccepted checkbox in the receipt section
            const finalTermsCheckbox = document.getElementById('finalTermsAccepted');
            if (finalTermsCheckbox) {
                finalTermsCheckbox.checked = false;
            }
        }

        // Handle continue button - close popup and proceed
        if (continueButton) {
            continueButton.addEventListener('click', function() {
                
                if (termsAcceptedCheckbox && termsAcceptedCheckbox.checked) {
                    // Close popup
                    termsPopup.classList.add('hidden');
                    // Update tabbar to reflect terms acceptance
                    if (typeof window.updateTabbarForStep === 'function') {
                        window.updateTabbarForStep();
                    }
                } else {
                    alert('Please read the terms and conditions and check the box to accept.');
                }
            });
        }

        // Handle close button - just close popup without proceeding
        // Closing without accepting is allowed: the step 6 box simply stays unticked
        // (and the next tick opens the document again).
        if (closeTermsPopupBtn) {
            closeTermsPopupBtn.addEventListener('click', function() {
                FormDataManager.hideTermsPopup();
                if (typeof window.updateTabbarForStep === 'function') {
                    window.updateTabbarForStep();
                }
            });
        }

        // Handle "Read Terms Again" button from receipt section
        const readTermsAgainBtn = document.getElementById('readTermsAgainBtn');
        if (readTermsAgainBtn) {
            readTermsAgainBtn.addEventListener('click', function() {
                // Show popup
                termsPopup.classList.remove('hidden');
                
                // Reset scroll position to top
                if (termsContent) {
                    termsContent.scrollTop = 0;
                }
                
                // Reset checkbox and button states
                if (termsAcceptedCheckbox) {
                    termsAcceptedCheckbox.checked = false;
                    termsAcceptedCheckbox.disabled = true;
                    termsAcceptedCheckbox.style.opacity = '0.4';
                }
                
                if (continueButton) {
                    continueButton.classList.add('hidden');
                }
            });
        }

        // Step 6's #finalTermsAccepted / #finalPrivacyAccepted are handled by
        // initializeConsentGates() (the first tick opens the document).
        PopupManager.initializeConsentGates();
    }

    /**
     * Plan 11: the FIRST time the client ticks "I accept the Terms" or "I authorize
     * the processing of my personal data", the tick is held back and the document
     * opens instead. The modal's own checkbox unlocks only at the end of the text;
     * ticking it accepts and checks the step 6 box. Once read (`consentRead` in the
     * draft, so a reload remembers it) the step 6 box toggles directly.
     *
     * Bound by delegation on `document`, once: SummaryRenderer re-creates the
     * step 6 checkboxes on every repaint.
     */
    static initializeConsentGates() {
        if (PopupManager._consentGatesBound) return;
        PopupManager._consentGatesBound = true;

        const gates = {
            terms: {
                finalId: 'finalTermsAccepted',
                popupId: 'termsConditionsPopup',
                contentId: 'termsContent',
                popupCheckboxId: 'termsAccepted',
                continueId: 'continueButton',
                againId: 'readTermsAgainBtn',
                accept: (v) => FormDataManager.setTermsAccepted(v),
            },
            privacy: {
                finalId: 'finalPrivacyAccepted',
                popupId: 'privacyPolicyPopup',
                contentId: 'privacyContent',
                popupCheckboxId: 'privacyPopupAccepted',
                continueId: 'privacyContinueButton',
                closeId: 'closePrivacyPopup',
                againId: 'readPrivacyAgainBtn',
                accept: (v) => FormDataManager.setPrivacyAccepted(v),
            },
        };

        const wasRead = (key) => !!FormDataManager.getCheckinData()?.consentRead?.[key];

        const open = (gate) => {
            const popup = document.getElementById(gate.popupId);
            if (!popup) return false;
            const content = document.getElementById(gate.contentId);
            const box = document.getElementById(gate.popupCheckboxId);
            const cont = document.getElementById(gate.continueId);
            popup.classList.remove('hidden');
            if (content) {
                content.scrollTop = 0;
                // Short text that does not scroll is "read" as soon as it is shown.
                const fits = content.scrollHeight <= content.clientHeight + 1;
                if (box) {
                    box.checked = false;
                    box.disabled = !fits;
                    box.style.opacity = fits ? '1.0' : '0.4';
                }
            }
            cont?.classList.add('hidden');
            return true;
        };

        Object.entries(gates).forEach(([key, gate]) => {
            const content = document.getElementById(gate.contentId);
            const box = document.getElementById(gate.popupCheckboxId);
            const popup = document.getElementById(gate.popupId);
            const cont = document.getElementById(gate.continueId);

            // The T&C popup already has its own scroll handler; add one for privacy.
            if (key === 'privacy' && content && box) {
                content.addEventListener('scroll', function () {
                    const atBottom = Math.abs(this.scrollHeight - this.clientHeight - this.scrollTop) < 2;
                    if (atBottom) {
                        box.disabled = false;
                        box.style.opacity = '1.0';
                    }
                });
            }

            // Ticking the modal's checkbox = read and accepted.
            box?.addEventListener('change', function () {
                const final = document.getElementById(gate.finalId);
                if (this.checked) {
                    const data = FormDataManager.getCheckinData() || {};
                    FormDataManager.updateCheckinData({ consentRead: { ...(data.consentRead || {}), [key]: true } });
                    gate.accept(true);
                    if (final) final.checked = true;
                    cont?.classList.remove('hidden');
                } else {
                    gate.accept(false);
                    if (final) final.checked = false;
                    cont?.classList.add('hidden');
                }
            });

            cont?.addEventListener('click', () => popup?.classList.add('hidden'));
            if (gate.closeId) {
                document.getElementById(gate.closeId)?.addEventListener('click', () => popup?.classList.add('hidden'));
            }
        });

        // Step 6 checkboxes: hold back the first tick and open the document.
        document.addEventListener('click', (event) => {
            const entry = Object.entries(gates).find(([, g]) => event.target?.id === g.finalId);
            if (!entry) return;
            const [key, gate] = entry;
            const checkbox = event.target;

            if (checkbox.checked && !wasRead(key)) {
                event.preventDefault(); // stays unticked until read in the modal
                open(gate);
                return;
            }
            gate.accept(checkbox.checked);
        }, true);

        // "Read again" links: privacy is bound here; T&C keeps its own handler.
        document.addEventListener('click', (event) => {
            if (event.target?.closest?.('#readPrivacyAgainBtn')) {
                event.preventDefault();
                open(gates.privacy);
            }
        });
    }
}

export { PopupManager };