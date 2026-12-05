# Plan 05 — Cookie system stabilization + related bugs

**Phase 3 (parallel) · Owner: mid dev · Branch: `fix/05-cookie-stabilization`**

## Scope

The cookie-based form state (`pl_checkin_data`) is the app's backbone and has UI bugs. This plan covers stabilization plus the concrete bugs that live in that layer.

Read first: `CHECKIN_COOKIE_REFACTOR_README.md`, `AGENTS.md` §cookie flow, `resources/js/cookies-and-form/` (CookieHandler, CookieManager, FormDataManager, form-processor, managers/*, reactivitySystem/*).

## Bug 1 — Add pet stays in edit mode (Notion: "Bug: al añadir mascota se queda en modo edit")

**Symptom:** "Add pet" creates the pet but the form remains in edit mode for that pet, so adding another pet **replaces** the first instead of appending.

**Where to look:** `managers/EditingModeManager.js`, `PetManager.js`, `PetPillManager.js`. Likely cause: after save, the active-pet index / `editingMode` flag isn't reset, so the next "add" writes to the same index.

**Fix outline:** on successful add → exit editing mode, clear form, set state to "new pet"; "edit" only via explicit pill action. Add a state assertion (log/throw in dev) when `addPet` is called while `editingMode === true`.

**QA:** add 3 pets consecutively → 3 pills, 3 distinct cookie entries; edit pet 2 → saves in place; add pet 4 → appends.

## Bug 2 — General cookie/UI stabilization

Systematic pass, not whack-a-mole:

1. **Inventory the failure modes** (collect from team + reproduce): stale UI after cookie write, lost fields on reload, race between autosave (`/api/checkin/autosave`) and cookie state, pill/summary desync.
2. **Single write path:** all writes go through `FormDataManager` → `CookieManager`; grep for rogue `document.cookie` usage and route through the manager.
3. **Schema validation on load:** `CookieManager` load → validate shape (version key!); on invalid, quarantine (`pl_checkin_data_backup`) + reset cleanly instead of half-loading. Add `schemaVersion` field to the cookie if absent — Plan 04 depends on this.
4. **Cookie size guard:** cookies cap at ~4KB/cookie. Multi-pet + food + inventory may overflow → silent truncation = "random" data loss. Measure real payload; if near limit, plan migration to `localStorage` mirror or server-side session (`/api/update-session-checkin` already exists) — decision recorded here.
   - **DONE 2026-11-06 — decision: localStorage.** Users hit `Cookie data too large` when adding items. The 4096 cap was measured after `encodeURIComponent` (~2–2.5KB of JSON), and edit mode doubled the payload (`editingMode.originalData`). The server never reads the cookie, so the state moved wholesale to localStorage via `StorageManager.js` (envelope `{v, expiresAt, data}`, 7-day expiry, cookie fallback), with a one-time migration of an existing cookie in `CoreDataManager.migrateLegacyCookie()`. Rejected: split cookies (still uploaded per request → header-size 400s on Hostinger), compression (raises the ceiling, keeps it), server-side draft (biggest change; `api` group is stateless). A per-tab `sessionStorage` was also rejected: drafts must survive closing the tab.
5. **Reactivity audit:** `reactivitySystem/CookieReactivityManager.js` — ensure every UI region subscribes; fix regions updated manually.

## Bug 3 — Backend counterparts

- Verify step endpoints (`submitUserInfo` … `submitExtraInfo`) are idempotent — resubmitting a step (retry after network blip) must not duplicate pets/food/medicine rows. Add `updateOrCreate` keyed appropriately where missing.
- `autoSaveCheckIn` vs `submitCheckIn` interplay: confirm autosave can't resurrect deleted data.

## Tests

- `tests/Feature/CheckInSubmissionTest.php`: add idempotency cases (same step payload twice → same row count).
- Manual QA matrix (browsers: Chrome + Safari mobile — the form is used on tablets):
  - full flow 1 pet / 3 pets / with+without extra services
  - reload at every step
  - back-navigation between steps
  - add→edit→delete pet cycles
  - cookie deleted mid-flow → graceful reset, no console errors

## Definition of done

- [x] Bug 1 fixed with QA steps passing.
- [x] Cookie schema versioned + validated on load; corrupt cookie recovers gracefully.
- [x] Size audit documented (actual bytes for a 3-pet check-in) + decision if migration needed.
- [x] Idempotent step endpoints with tests.
- [x] Findings written into `CHECKIN_COOKIE_REFACTOR_README.md`.
- [ ] Manual QA matrix on the real tablet (Chrome + Safari) — human.

---

## Execution notes — 2026-11-30 (`fix/05-cookie-stabilization`, taken over from the mid dev)

### Bug 3 — backend counterparts: DONE

Audit of every step endpoint for a replayed request:

| Step | Already idempotent? |
|---|---|
| 1 user | yes — matched by phone; emergency contact `updateOrCreate` |
| 2 pet | **no** — without `petId` it always `Pet::create`d |
| 3 health/food/meds | yes — `findOrCreateActiveCheckIn` + foods/medicines replaced |
| 4 check-in | yes — `findActiveCheckIn` |
| 5 items/grooming | yes — items replaced, services `sync`ed; the mail listener coalesces |

The real failure: a multi-pet submission fails half-way (e.g. step 3 of pet 2), the
client presses Submit again, and `SubmissionManager` replays the **whole** sequence. A new
check-in's draft has no pet ids, so every already-saved pet got a second `pets` row and a
second open stay. Fix (backend, chosen with the user over a frontend petId write-back):
`CheckInPetService::processPetInfo` reuses the owner's pet with the same name, type,
breed and colour **only if it has an open stay**. A returning pet on a new visit still
gets a new row — unchanged behaviour, pinned by a test.
Known edge: two pets of one owner with identical name/type/breed/colour in one booking
would collapse into one. Accepted as unrealistic.

### The four known-red tests: fixed, suite 170 passed / 0 failed

- **`/api/checkin/submit` removed** (route, `CheckInApiController::submitCheckIn`, the
  deprecated `CheckInController` wrapper). It called a method that never existed; no JS
  used it. `CheckInSubmissionTest` rewritten (7 tests) to drive step1→step5 over HTTP,
  including a full replay and a half-failed retry, asserting row counts table by table.
- **Public `/register` closed** — found while fixing `RegistrationTest`: Breeze's
  `RegisteredUserController` created every account as `ADMIN`, and the route is public on
  petlodge.fun. It only 500'd because `users.phone` is required. Routes, controller and
  view deleted; new `php artisan staff:create` (`CreateStaffUserTest`, 5 tests) asks the
  password interactively and only allows `PET_STAFF` / `SUPER_ADMIN`.
- `ExampleTest` now asserts the intended `/` → `/check-in` redirect.

Deviation from the plan text: the plan only asked for idempotency tests in
`CheckInSubmissionTest`; the dead endpoint and `/register` were added with the user's OK.

### Bug 1 — add pet stays in edit mode: DONE (same day)

Root cause: `#petInfoForm` decided add-vs-update from `document.querySelector('.pill.selected')`,
but pill selection is shared by every step and went stale both ways:

| Path | Effect |
|---|---|
| Step 3 "Same feeding for all" selects every pill; a pill clicked on step 3 stays selected | Back on step 2, **"Add Pet" overwrote pet 0** — the reported symptom |
| Step 2 rebuilds the pills without `.selected` on any data change (delete, fast check-in) | Mid-edit, **"Save Pet" appended a duplicate** |
| `FormHandler.populateFormWithCookies` pre-filled step 2 with pet 0 when nothing was selected | Form full of pet 0 under "Add Pet"; submitting it duplicated pet 0 |

Fix: new `managers/PetSelectionManager.js` holds the edited index explicitly — set only by
clicking a pill **on step 2**, cleared on save/deselect, shifted or cleared on delete. The
pills mirror it (`applyToPills()` after every rebuild and on step-2 entry); step-3 entry
re-selects all pills when "Same feeding for all" is checked; the pet form is only
pre-filled for an explicit edit. If the edited index no longer exists, submit falls back
to "add" with a `console.error` (the plan's "state assertion").

**Verification:** `scripts/qa/pet-selection.mjs` drives the real wizard in headless
Chrome over CDP (no deps): 17/17 checks pass, console clean. The same script on the
pre-fix build fails 8 checks, starting with `["Charlie","Bravo"]` (Alpha overwritten).
Not checked by hand on a real tablet/Safari.

Found while writing it (Bug 2 failure-mode inventory, not fixed): if the URL's `phone`
differs from the draft's, `form-processor.js` clears the draft and does **not** recreate
it, so `addPetToCheckin` returns `false` silently until step 1's `updateCheckinData`
recreates it. Harmless in the normal flow (step 1 always comes first), but it is a
silent no-op path.

### Bug 2 — general stabilization: DONE (2026-12-01)

Full write-up, inventory table and size audit: `CHECKIN_COOKIE_REFACTOR_README.md` →
"Stabilization findings".

1. **Failure-mode inventory** — 8 modes, all fixed (table in the README).
2. **Single write path** — already true (grep). Removed the three write-only id cookies
   in `SubmissionManager` (`user.id`, `pet.info.petid`, `dbCheckInId`; nothing read them).
3. **Schema version + quarantine** — `schemaVersion` in the draft;
   `CoreDataManager.validateStoredDraft()` at init: legacy drafts stamped, bad shape or a
   newer version moved to `pl_checkin_data_backup`. Deviation from the plan text: it runs
   once at init, not inside every load — reads are constant and must not write.
   Also fixed the phone rule in `form-processor.js` (found during Bug 1): only a draft
   with a **different, non-empty** phone is discarded, and a fresh one is created.
4. (2026-11-06) localStorage. Size now measured: 3-pet draft 3.3 KB, 6.5 KB in edit mode.
5. **Reactivity audit** — reactivity only fires through `FormDataManager.updateCheckinData`;
   the one UI-relevant bypass was `resetToOriginal()` → now triggers a check.
   **Double initialisation found:** `FormDataManager.js` auto-initialised on its own
   `DOMContentLoaded` before `form-processor.js` initialised again. It registered the UI
   listener twice (every change repainted twice) and painted the stored draft before
   ownership was checked — on the shared tablet, step 1 showed the **previous client's
   name, email and phone** (pre-existing; reproduced in headless Chrome). Auto-init
   removed, listener registration made idempotent, ownership check moved before
   `initialize()`.
   Also found: the console helpers in `AGENTS.md` §8 never existed (`FormDataManager` and
   `CookieReactivityManager` are not globals); §8 corrected.

**Verification:** `scripts/qa/draft-storage.mjs` 16/16 on this build (incl. "step 1 does
not show the previous client"); `/view-check-in` and `/check-in` load with a clean console; on the previous JS the
corrupt-draft case half-loads `pets: {broken: true}` and the script's own `.map` throws,
exactly as the wizard did. `scripts/qa/pet-selection.mjs` still 17/17. Console clean.
PHP suite unchanged (no PHP touched): 170/0.

### Still open

- The plan's **manual QA matrix on real devices** (Chrome + Safari on the tablet): full flow
  1 / 3 pets, reload at every step, back-navigation, add→edit→delete cycles, storage
  cleared mid-flow. Only desktop headless Chrome has been exercised.
