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
        // The three-column table is always grouped by pet, so "Same feeding for
        // all" no longer switches views — it only changes the popup's targets.
        this.updateFeedingMedicationDisplays(pets);
    }

    /**
     * Kept for callers of the old grouped view: the table already groups by pet.
     */
    static renderFeedingGroupedByPet(pets) {
        this.updateFeedingMedicationDisplays(pets);
    }

    /**
     * Fills the Morning | Afternoon | Night columns (#{slot}-pets). Inside each
     * column: one block per pet that has something at that time — the pet name,
     * then its Food lines, then its Medication lines, each editable/deletable.
     *
     * @static
     * @private
     * @param {Array} pets - Array of pet objects
     * @returns {void}
     */
    static updateFeedingMedicationDisplays(pets) {
        if (!Array.isArray(pets)) return;

        const timeSlots = ['morning', 'afternoon', 'night'];
        const lists = [['feeding', 'Food', 'ic:outline-cookie'], ['medication', 'Medication', 'ph:pill-bold']];

        timeSlots.forEach((slot) => {
            const column = document.getElementById(`${slot}-pets`);
            if (!column) return;
            column.innerHTML = '';

            pets.forEach((pet, petIndex) => {
                const petName = pet?.info?.petName || pet?.petName || `Pet ${petIndex + 1}`;
                const block = document.createElement('div');
                block.className = 'feeding-pet-items pt-2 pb-1 border-b border-green-30 last:border-b-0';
                block.dataset.petGroup = petIndex;

                const label = document.createElement('div');
                label.className = 'flex items-center text-sm font-bold text-green-dark';
                label.innerHTML = '<iconify-icon icon="mdi:paw" class="mr-1"></iconify-icon>';
                label.appendChild(document.createTextNode(petName));

                let count = 0;
                const sections = [];
                lists.forEach(([type, title, icon]) => {
                    const items = Array.isArray(pet?.[type]) ? pet[type] : [];
                    const list = document.createElement('div');
                    list.className = `feeding-${type}-list`;
                    items.forEach((item, itemIndex) => {
                        if (item?.day_time !== slot) return;
                        UtilitiesManager.createEditableItem(list, item, petIndex, type, itemIndex, petName);
                    });
                    if (list.children.length === 0) return;
                    count += list.children.length;

                    const heading = document.createElement('div');
                    heading.className = 'flex items-center text-xs font-semibold text-gray mt-1';
                    heading.innerHTML = `<iconify-icon icon="${icon}" class="text-base mr-1"></iconify-icon>`;
                    heading.appendChild(document.createTextNode(title));
                    sections.push(heading, list);
                });

                if (count === 0) return;
                block.append(label, ...sections);
                column.appendChild(block);
            });

            if (column.children.length === 0) {
                const empty = document.createElement('p');
                empty.className = 'feeding-slot-empty text-sm text-gray-500';
                empty.textContent = 'Nothing yet.';
                column.appendChild(empty);
            }
        });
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