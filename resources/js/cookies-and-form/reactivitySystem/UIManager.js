import { CookieReactivityManager } from "./CookieReactivityManager.js";
import { FormUpdater } from "./FormUpdater.js";
import { SummaryRenderer } from "./SummaryRenderer.js";
import { InventoryManager } from "../managers/InventoryManager.js";
import { UtilitiesManager } from "../managers/UtilitiesManager.js";
import { NavigationManager } from "../managers/NavigationManager.js";
import { FastCheckinManager } from "../managers/FastCheckinManager.js";
import { PetSelectionManager } from "../managers/PetSelectionManager.js";
import Pill from "../../Pill.js";
import config from "../config.js";
import Utils from "../../Utils.js";

const { FORM_CONFIG } = config;

/**
 * UI Manager - Orchestrates all UI updates based on cookie data changes
 *
 * This manager serves as the central coordinator for all user interface updates
 * triggered by cookie data changes. It delegates specific update tasks to
 * specialized managers while maintaining the overall update flow.
 *
 * Key Features:
 * - Centralized UI update coordination
 * - Cookie reactivity listener registration
 * - Step-based conditional updates
 * - Comprehensive DOM state management
 *
 * @class
 * @static
 */
class UIManager {
    /**
     * Register listener for automatic UI updates when cookie data changes
     *
     * Sets up the reactivity system that automatically updates the DOM
     * whenever check-in data is modified. The listener monitors cookie changes
     * and triggers appropriate UI updates to keep the interface synchronized.
     *
     * @static
     * @returns {void}
     *
     * @example
     * UIManager.registerUIUpdateListener();
     *
     * @sideEffects
     * - Registers event listeners for cookie reactivity
     * - May trigger immediate UI updates if data exists
     */
    static registerUIUpdateListener() {
        // Idempotent: a second registration repainted the whole UI twice per change.
        if (this._uiListenerRegistered) return;
        this._uiListenerRegistered = true;

        CookieReactivityManager.addListener((cookieData) => {
            this.updateUIFromCookieData(cookieData);
        });
    }

    /**
     * Update all UI elements based on current cookie data
     *
     * Performs a comprehensive UI update by synchronizing all DOM elements
     * with the current state of the check-in data. Updates forms, pills,
     * feeding displays, health information, inventory lists, and summary.
     *
     * The update is conservative - it only updates elements that are safe
     * to modify without disrupting active user input.
     *
     * @static
     * @param {Object} cookieData - The complete check-in data object from cookies
     * @returns {void}
     *
     * @example
     * const data = FormDataManager.getCheckinData();
     * UIManager.updateUIFromCookieData(data);
     *
     * @sideEffects
     * - Updates multiple DOM elements to reflect current data state
     * - May show/hide UI sections based on data availability
     * - Preserves user input in active form fields
     * - Logs update operations to console for debugging
     */
    static updateUIFromCookieData(cookieData) {        
        if (!cookieData) return;

        const currentStep = Utils.actualStep();
        console.log("🔄 Updating UI from cookie data (conservative mode) - Step:", currentStep);

        try {
            // STEP 0: Owner Info - Only update owner form
            if (currentStep === FORM_CONFIG.STEPS.OWNER_INFO - 1) {
                console.log("📝 Step 0 (Owner Info): Updating owner form only");
                FormUpdater.updateOwnerInfoForm(cookieData.user?.info);
            }
            // STEP 1: Pet Info - Only update pet pills and pet form
            else if (currentStep === FORM_CONFIG.STEPS.PET_INFO - 1) {
                console.log("🐾 Step 1 (Pet Info): Updating pet pills and forms only");
                this.updatePetPillsAndForms(cookieData.pets);
            }
            // STEP 2: Feeding/Medication - Only update feeding/medication displays
            else if (currentStep === FORM_CONFIG.STEPS.FEEDING_MEDICATION - 1) {
                console.log("🍽️ Step 2 (Feeding/Medication): Updating feeding/medication UI only");
                this.updateFeedingMedicationUI(cookieData.pets);
            }
            // STEP 4: Inventory - Only update inventory UI
            else if (currentStep === FORM_CONFIG.STEPS.INVENTORY - 1) {
                console.log("📦 Step 4 (Inventory): Updating inventory UI only");
                InventoryManager.updateInventoryUI(cookieData.inventory, cookieData.inventoryComplete);
            }
            // STEP 5: Thanks/Summary - Update summary
            else if (currentStep === FORM_CONFIG.STEPS.THANKS - 1) {
                console.log("✅ Step 5 (Thanks): Updating check-in summary only");
                SummaryRenderer.updateCheckinSummary(cookieData);
            }

            // Always update same feeding checkbox visibility (multi-step relevant)
            this.updateSameFeedingCheckbox(cookieData.pets);

        } catch (error) {
            console.error("Error updating UI from cookie:", error);
        }
    }

    /**
     * Update pet pills and related form elements
     *
     * Manages the display of pet pills in the UI. Only recreates pills when in the
     * pet information step to avoid unnecessary DOM manipulations. For other steps,
     * only updates the currently selected pet's form data.
     *
     * @static
     * @param {Array} pets - Array of pet objects from check-in data
     * @returns {void}
     *
     * @example
     * const pets = FormDataManager.getAllPetsFromCheckin();
     * UIManager.updatePetPillsAndForms(pets);
     *
     * @sideEffects
     * - May recreate pet pill elements in DOM (only in pet info step)
     * - Updates selected pet form fields
     * - Preserves pill selection state during recreation
     */
    static updatePetPillsAndForms(pets) {
        if (!Array.isArray(pets)) return;

        const currentStep = NavigationManager.getCurrentStep();
        const isPetInfoStep = currentStep === (FORM_CONFIG.STEPS.PET_INFO - 1); // step 1

        // Rebuild the pet pills (delete-only chips) on the pet-info step.
        if (isPetInfoStep) {
            const container = document.querySelector("#petPillsContainer");
            if (container) {
                container.innerHTML = "";

                pets.forEach((pet, index) => {
                    if (pet && pet.info?.petName) {
                        const pill = new Pill(pet.info.petName, pet.info.petType, index);
                        container.appendChild(pill.render());
                        
                    }
                });

                // The rebuilt pills carry no `.selected`; restore the edited pet's.
                PetSelectionManager.applyToPills();

                // Refresh fast check-in pills after rebuilding pet pills
                FastCheckinManager.refresh();
            }
        }
    }

    /**
     * Update feeding and medication UI displays
     *
     * Refreshes the feeding/medication schedule displays, including time slot
     * visibility, editable input fields, and day section toggling based on
     * available data.
     *
     * @static
     * @param {Array} pets - Array of pet objects with feeding/medication data
     * @returns {void}
     *
     * @example
     * const pets = FormDataManager.getAllPetsFromCheckin();
     * UIManager.updateFeedingMedicationUI(pets);
     *
     * @sideEffects
     * - Updates multiple DOM elements for feeding/medication display
     * - Shows/hides day sections based on data availability
     * - Creates editable input elements for schedule items
     */
     static updateFeedingMedicationUI(pets) {
         if (!Array.isArray(pets)) {
             console.warn("[updateFeedingMedicationUI] pets is not an array");
             return;
         }

         console.log("[updateFeedingMedicationUI] Starting with pets:", pets);

         // "Same feeding for all" checked → grouped, collapsible-by-pet view.
         const sameFeedingForAll = document.getElementById("sameFeedingForAll");
         const applyToAll = sameFeedingForAll ? sameFeedingForAll.checked : false;
         const groupedContainer = document.getElementById("feedingGroupedByPet");

         if (applyToAll) {
             document.querySelectorAll(".container-day").forEach(c => c.classList.add("hidden"));
             if (groupedContainer) {
                 groupedContainer.classList.remove("hidden");
                 this.renderFeedingGroupedByPet(pets);
             }
             return;
         }

         if (groupedContainer) groupedContainer.classList.add("hidden");

         // Track which time slots have items
         const timeSlotsWithItems = new Set();

         // Check all pets for feeding/medication items
         pets.forEach((pet, idx) => {
             if (pet?.feeding && Array.isArray(pet.feeding)) {
                 console.log(`[updateFeedingMedicationUI] Pet ${idx} has ${pet.feeding.length} feeding items`);
                 pet.feeding.forEach(item => {
                     if (item.day_time) {
                         timeSlotsWithItems.add(item.day_time);
                     }
                 });
             }

             if (pet?.medication && Array.isArray(pet.medication)) {
                 console.log(`[updateFeedingMedicationUI] Pet ${idx} has ${pet.medication.length} medication items`);
                 pet.medication.forEach(item => {
                     if (item.day_time) {
                         timeSlotsWithItems.add(item.day_time);
                     }
                 });
             }
         });

         console.log("[updateFeedingMedicationUI] Time slots with items:", Array.from(timeSlotsWithItems));

         // Show/hide container-day sections based on whether they have items
         const timeSlots = ['morning', 'afternoon', 'night'];
         timeSlots.forEach(timeSlot => {
             const container = document.querySelector(`.container-day[data-time-slot="${timeSlot}"]`);
             if (container) {
                 if (timeSlotsWithItems.has(timeSlot)) {
                     container.classList.remove('hidden');
                     console.log(`[updateFeedingMedicationUI] Showing ${timeSlot} container`);
                 } else {
                     container.classList.add('hidden');
                     console.log(`[updateFeedingMedicationUI] Hiding ${timeSlot} container`);
                 }
             } else {
                 console.warn(`[updateFeedingMedicationUI] Container for ${timeSlot} not found`);
             }
         });

         // Update the actual feeding/medication displays
         console.log("[updateFeedingMedicationUI] Calling updateFeedingMedicationDisplays...");
         this.updateFeedingMedicationDisplays(pets);
     }

    /**
     * Renders feeding/medication grouped by pet (collapsible), then time of day,
     * then category (food/medication). Used when "Same feeding for all" is checked.
     */
    static renderFeedingGroupedByPet(pets) {
        const container = document.getElementById("feedingGroupedByPet");
        if (!container) return;

        container.innerHTML = "";

        const timeSlots = ["morning", "afternoon", "night"];

        pets.forEach((pet, petIndex) => {
            const petName = pet?.info?.petName || `Pet ${petIndex + 1}`;

            const details = document.createElement("details");
            details.className = "feeding-pet-group mb-3 bg-white rounded-lg border border-green-30";
            details.open = true;

            const summary = document.createElement("summary");
            summary.className = "cursor-pointer font-bold text-green-dark px-4 py-2";
            summary.textContent = petName;
            details.appendChild(summary);

            const body = document.createElement("div");
            body.className = "px-4 pb-3";

            timeSlots.forEach(slot => {
                const feedingList = document.createElement("div");
                const medicationList = document.createElement("div");

                (pet?.feeding || []).forEach((feed, itemIndex) => {
                    if (feed.day_time === slot) {
                        UtilitiesManager.createEditableItem(feedingList, feed, petIndex, "feeding", itemIndex, petName);
                    }
                });

                (pet?.medication || []).forEach((med, itemIndex) => {
                    if (med.day_time === slot) {
                        UtilitiesManager.createEditableItem(medicationList, med, petIndex, "medication", itemIndex, petName);
                    }
                });

                if (feedingList.children.length === 0 && medicationList.children.length === 0) {
                    return;
                }

                const slotSection = document.createElement("div");
                slotSection.className = "mb-3";

                const slotHeader = document.createElement("div");
                slotHeader.className = "font-semibold text-gray mb-1";
                slotHeader.textContent = slot.charAt(0).toUpperCase() + slot.slice(1);
                slotSection.appendChild(slotHeader);

                if (feedingList.children.length > 0) {
                    const foodTitle = document.createElement("div");
                    foodTitle.className = "text-sm font-medium text-gray";
                    foodTitle.textContent = "Food";
                    slotSection.appendChild(foodTitle);
                    slotSection.appendChild(feedingList);
                }

                if (medicationList.children.length > 0) {
                    const medTitle = document.createElement("div");
                    medTitle.className = "text-sm font-medium text-gray";
                    medTitle.textContent = "Medication";
                    slotSection.appendChild(medTitle);
                    slotSection.appendChild(medicationList);
                }

                body.appendChild(slotSection);
            });

            details.appendChild(body);
            container.appendChild(details);
        });
    }

    /**
     * Update the actual feeding and medication display elements
     *
     * @static
     * @private
     * @param {Array} pets - Array of pet objects
     * @returns {void}
     */
     static updateFeedingMedicationDisplays(pets) {
         console.log("[updateFeedingMedicationDisplays] Starting...");
         
         // Clear all existing displays
         const timeSlots = ['morning', 'afternoon', 'night'];
         timeSlots.forEach(timeSlot => {
             const foodContainer = document.querySelector(`#${timeSlot}-food-list`);
             const medContainer = document.querySelector(`#${timeSlot}-med-list`);

             if (foodContainer) {
                 foodContainer.innerHTML = '';
                 console.log(`[updateFeedingMedicationDisplays] Cleared ${timeSlot}-food-list`);
             } else {
                 console.warn(`[updateFeedingMedicationDisplays] ${timeSlot}-food-list container not found`);
             }
             if (medContainer) {
                 medContainer.innerHTML = '';
                 console.log(`[updateFeedingMedicationDisplays] Cleared ${timeSlot}-med-list`);
             } else {
                 console.warn(`[updateFeedingMedicationDisplays] ${timeSlot}-med-list container not found`);
             }
         });

         // Populate displays with current data
         if (!Array.isArray(pets)) {
             console.warn("[updateFeedingMedicationDisplays] pets is not an array");
             return;
         }

         console.log("[updateFeedingMedicationDisplays] Processing", pets.length, "pets");

         // Items are grouped under a pet-name label inside each list:
         // Morning > Food > <petName> > items
         const lists = [['feeding', 'food'], ['medication', 'med']];

         pets.forEach((pet, petIndex) => {
             const petName = pet?.info?.petName || `Pet ${petIndex + 1}`;

             lists.forEach(([type, listKey]) => {
                 const items = Array.isArray(pet?.[type]) ? pet[type] : [];

                 items.forEach((item, itemIndex) => {
                     if (!item.day_time) return;

                     const container = document.querySelector(`#${item.day_time}-${listKey}-list`);
                     if (!container) {
                         console.warn(`[updateFeedingMedicationDisplays] Container #${item.day_time}-${listKey}-list not found`);
                         return;
                     }

                     UtilitiesManager.createEditableItem(
                         this.getPetGroup(container, petIndex, petName),
                         item,
                         petIndex,
                         type,
                         itemIndex,
                         petName
                     );
                 });
             });
         });
     }

    /**
     * Returns the per-pet wrapper inside a food/medication list, creating it
     * (with the pet name label) the first time it is needed.
     *
     * @static
     * @private
     * @param {HTMLElement} container - The time-slot list (e.g. #morning-food-list)
     * @param {number} petIndex - Index of the pet
     * @param {string} petName - Name shown in the label
     * @returns {HTMLElement}
     */
    static getPetGroup(container, petIndex, petName) {
        let group = container.querySelector(`:scope > [data-pet-group="${petIndex}"]`);
        if (group) return group;

        group = document.createElement('div');
        group.className = 'feeding-pet-items pt-2';
        group.dataset.petGroup = petIndex;

        const label = document.createElement('div');
        label.className = 'flex items-center text-sm font-semibold text-green-dark pl-1';
        label.innerHTML = '<iconify-icon icon="mdi:paw" class="mr-1"></iconify-icon>';
        label.appendChild(document.createTextNode(petName));

        group.appendChild(label);
        container.appendChild(group);
        return group;
    }

    /**
     * Update health information UI
     *
     * Refreshes health-related form elements including unusual behavior toggles,
     * conditional detail fields, grooming checkboxes, and grooming notes.
     *
     * @static
     * @param {Array} pets - Array of pet objects
     * @param {Object} grooming - Grooming service selections
     * @param {string} groomingDetails - Additional grooming notes
     * @returns {void}
     *
     * @example
     * const data = FormDataManager.getCheckinData();
     * UIManager.updateHealthInfoUI(
     *     data.pets,
     *     data.grooming,
     *     data.groomingDetails
     * );
     *
     * @sideEffects
     * - Updates health form fields and conditional sections
     * - Shows/hides grooming details based on selections
     * - Manages form field visibility and state
     */
    static updateHealthInfoUI(pets, grooming, groomingDetails) {
        FormUpdater.updateHealthInfoForm(pets, grooming, groomingDetails);
    }

    /**
     * Update same feeding checkbox visibility
     *
     * Shows or hides the "same feeding for all pets" checkbox based on
     * whether there are multiple pets in the check-in.
     *
     * @static
     * @param {Array} pets - Array of pet objects
     * @returns {void}
     *
     * @sideEffects
     * - Shows/hides same feeding checkbox container
     */
    static updateSameFeedingCheckbox(pets) {
        const sameFeedingContainer = document.getElementById('sameFeedingContainer');
        if (!sameFeedingContainer) return;

        // Show the checkbox only if there are multiple pets
        const hasMultiplePets = Array.isArray(pets) && pets.length > 1;
        if (hasMultiplePets) {
            sameFeedingContainer.classList.remove('hidden');
        } else {
            sameFeedingContainer.classList.add('hidden');
        }
    }

    /**
     * Update grooming and inventory UI elements
     *
     * Refreshes grooming service checkboxes and inventory-related displays.
     * Note: This method has been largely superseded by more specific inventory methods.
     *
     * @static
     * @param {Object} grooming - Grooming service selections
     * @param {Array} inventory - Inventory items array
     * @param {string} details - Grooming detail notes
     * @returns {void}
     *
     * @deprecated Use InventoryManager.updateInventoryUI for inventory-specific updates
     */
    static updateGroomingAndInventoryUI(grooming, inventory, details) {
        FormUpdater.updateGroomingAndInventoryForm(grooming, inventory, details);
    }

    /**
     * Get the current step in the form process
     *
     * @static
     * @returns {number} Current step index
     */
    static getCurrentStep() {
        return NavigationManager.getCurrentStep();
    }

    /**
     * Populate grooming popup fields from cookie data
     *
     * Pre-populates the grooming popup with data from the check-in cookie
     * when the popup is opened or when cookie data changes.
     *
     * @static
     * @param {Object} grooming - Grooming service selections from cookie
     * @param {string} groomingDetails - Grooming notes from cookie
     * @returns {void}
     *
     * @sideEffects
     * - Updates grooming popup form fields with cookie data
     * - Checks/unchecks grooming checkboxes
     * - Populates grooming notes textarea
     * - Selects appointment day radio button
     */
    static populateGroomingPopupFromCookie(grooming, groomingDetails) {
        const groomingPopup = document.getElementById('groomingPopup');
        if (!groomingPopup || groomingPopup.classList.contains('hidden')) {
            return; // Only populate if popup is visible
        }

        if (!grooming || typeof grooming !== 'object') {
            return;
        }

        // Pre-populate checkboxes
        const groomingCheckboxes = groomingPopup.querySelectorAll('input[name="groomingOptions[]"]');
        groomingCheckboxes.forEach(checkbox => {
            checkbox.checked = grooming[checkbox.value] || false;
        });

        // Pre-populate notes
        const groomingNotesTextarea = document.getElementById('groomingNotes');
        if (groomingNotesTextarea && groomingDetails) {
            groomingNotesTextarea.value = groomingDetails;
        }

        // Pre-populate appointment day
        if (grooming.appointmentDay) {
            const appointmentRadios = groomingPopup.querySelectorAll('input[name="groomingAppointmentDay"]');
            const selectedRadio = Array.from(appointmentRadios).find(radio => radio.value === grooming.appointmentDay);
            if (selectedRadio) {
                selectedRadio.checked = true;
            }
        }

        console.log("Populated grooming popup from cookie");
    }
}

export { UIManager };