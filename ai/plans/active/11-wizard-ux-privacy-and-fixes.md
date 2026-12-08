# Plan 11: Wizard UX, privacy policy, dashboard by booking, and bug fixes

> Save as `ai/plans/active/11-wizard-ux-privacy-and-fixes.md` and add row 11 to the master plan.
> Branch: `feature/11-wizard-ux-privacy`. Tests first wherever PHP is touched. JS gets browser QA plus `scripts/qa/*.mjs`.
> After JS changes, run `npm run build` on the host.

## Decisions (made with the user)
- **Privacy / data-processing policy** is versioned the same way as the T&C: an append-only table, an editor for staff, a public page, a mandatory checkbox, and server-side validation that records which version was accepted.
- **Staff dashboard is grouped by booking.** A booking with pets in both states gets a card in each column. Each card lists only the pets in that column's state, and actions stay per pet. A card in "Dropped-In" whose booking still has CHECKED-IN pets shows a warning: "N pets of this check-in have not been dropped in yet".
- **State** is a select of the 50 US states plus DC. It stores the full name and defaults to `Florida`. A legacy value that is not in the list is added as a selected option, so editing an old booking never loses it.

## Tasks

### A. Bugs
1. **Drop-in submits and reloads the page.** `CheckInHandler.js:14-21` only attaches the submit listener on `DOMContentLoaded`, which has already fired by the time `Drop-in.blade.php:21-45` creates the handler.
   - Fix: bind immediately when `document.readyState !== 'loading'`.
   - Add a guard so the listener is never attached twice.
   - QA: submitting a phone number shows a result and the URL does not change.
2. **Grooming step 5 shows no pets.** Nothing populates `#groomingPetSelector` (`steps/grooming.blade.php:19-25`).
   - Render one checkbox per pet from `FormDataManager.getAllPetsFromCheckin()`.
   - Write the selection to `grooming.pets` (the indexes that `SubmissionManager.js:101-105` already reads) through `updateCheckinData`.
   - Re-render on step entry in `NavigationManager.updateTabbarForStep` (AGENTS §6 rule 2) and when pets change.
   - Bundle the existing `PetManager.removePetFromCheckin()` bug: it does not re-index `grooming.pets`. Re-index there.

### B. Wizard UX
3. **Smooth scroll to the top** after every Next or Previous, in `tabbar.js` `showStep()` after the classes swap: `window.scrollTo({top: 0, behavior: 'smooth'})`. Respect `prefers-reduced-motion` by scrolling instantly.
4. **State select**: build it in `forms/owner-info.blade.php:24` from a list in `config/us_states.php`. Check that `FormUpdater` and `UIManager` fill a `<select>` from the draft, and that the transformer leaves the value as it is.
5. **Step 2: "Add Pet" next to "Next".**
   - Move or duplicate `#addPetBtn` onto the tabbar row only on step 2, or render step 2's own action row. Keep the id unique.
   - Next is disabled while `getAllPetsFromCheckin().length === 0` and updates reactively.
   - Keep the server and step validation as they are.
6. **Step 3 inline error.** Replace the `alert()` at `PopupManager.js:177` with an inline `role="alert"` message under the time-of-day buttons. Clear it when a time is selected.
7. **Step 3 as a three-column table** (Morning | Afternoon | Night).
   - In each column, group by pet: the pet name, then its Food and Medication lines with edit and delete.
   - Change the markup in `forms/food-medication.blade.php` and the renderer in `UIManager.js` (`renderFeedingGroupedByPet` and the per-time rendering).
   - Below the `md` breakpoint, stack the columns.
   - Keep the "+" per column and keep "Same feeding for all".
8. **Step 6: Submit button on the Previous row.**
   - Move `#finalSubmit` (from `review-submit.blade.php:30-34`) into the tabbar row on step 6 so it takes up the remaining width (`flex-1`).
   - Keep the disabled logic in `NavigationManager.js:214-217`.

### C. Views
9. **`/view-check-in`**: move "Items to Store" (L138-144) above the pet sections (L131-133).
10. **Staff dashboard by booking**
    - `PetStaffDashboardController::index` groups each status collection by `booking_code`, eager-loading the pets and the user.
    - It also computes `pendingCount` per booking: CHECKED_IN rows of the same code.
    - `petstaff/dashboard.blade.php` renders one card per booking: the code, the owner and contact, then each pet with its own buttons (Mark Dropped-In / Cancel, or Checkout / Re-Print / View PDF).
    - Dropped-In cards show the warning when `pendingCount > 0`.
    - Tests: grouping, the mixed-state booking in both columns, and the warning count.

### D. Data-processing policy (versioned)
11. **Migration and models**
    - A `privacy_policies` table with the same shape as `terms_and_conditions`, and a model with `active()` and `publishNewVersion`.
    - Seed the first version.
    - Add `check_ins.privacy_policy_id` (nullable FK, `nullOnDelete`) to record acceptance. Additive and reversible.
12. **Editor and public page**
    - `/petstaff/privacy`: edit and preview, reusing `terms-edit.blade.php`.
    - The dashboard gets an "Edit Data Policy" button next to "Edit Terms & Conditions".
    - Public `GET /privacy` and `GET /api/privacy/active`.
13. **Checkbox in step 6** next to `#finalTermsAccepted`, with a link to `/privacy`. The label reads "I authorize the processing of my personal data".
    - The draft gets `privacyAccepted` (bump `DRAFT_SCHEMA_VERSION`).
    - Submit stays disabled until both boxes are checked, enforced in `NavigationManager`, `SummaryRenderer` and `ValidationManager`.
    - Step 5 (`submitExtraInfo`) requires `privacyAccepted=true` (422 otherwise) and stores the active `privacy_policy_id` on every row of the booking.
    - Tests: missing → 422, accepted → stored version, a new version leaves old rows pinned.

## Validation
- `docker compose exec app php artisan test`: everything green.
- Run Pint on the touched PHP.
- `npm run build`, then the existing `scripts/qa/pet-selection.mjs` and `draft-storage.mjs`.
- Manual walk through all six steps with two pets: State default, scroll, Next disabled with no pets, the inline error, the table, grooming pets, the submit row, privacy enforcement.
- The dashboard with a mixed-state booking.
- The drop-in no longer reloads.
- The console is clean.
- Update `AGENTS.md` (§5 map: privacy files, dashboard grouping; §6c-style rule for the privacy version) and `ai/JOURNAL.md`.

## Risks
- Moving buttons into the shared tabbar must not break steps 1, 3 and 4. Only show them per step.
- A schema bump quarantines open drafts on the tablets. That is acceptable, but deploy when no check-in is in progress.
