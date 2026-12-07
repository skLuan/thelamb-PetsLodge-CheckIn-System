# Plan 09 — Check-in search by booking code (staff; clients planned)

**Status:** Part 1 (staff search + read-only detail) **built 2026-12-05** on
`feature/09-staff-check-in-search`. Part 2 (edit inside the detail page) is **planned
only**. The former Part 3 (client lookup by code) moved to `10-client-check-in-lookup.md`. Builds on Plan 06 #7 (`check_ins.booking_code`).

## Goal

Front-desk staff type what the client gives them — the check-in code from the email
(`PL-ACG5GK`), a phone number or a name — and land on that booking with everything
the app knows about it: owner, pets, health/feeding, items, grooming, status history,
signature and printed document.

## What exists to build on

- `check_ins.booking_code` — shared by every pet row of a booking, **indexed**, assigned on
  create (`CheckIn::booted`) and backfilled for older rows (`BookingCodeBackfill`).
- `CheckIn::SUMMARY_RELATIONS` + `CheckInTransformer::transformCheckInsToCookieFormat()` —
  already turn a booking's rows into the summary the drop-in page and PDF render.
- `/petstaff/*` routes in `web.php` under `auth` + `pet.staff.only` (redirects to `/`,
  does not 403). Signed check-ins: `canBeDeletedBy()`. Printed PDFs:
  `GET /petstaff/check-in/{checkIn}/document`. Signatures: `GET /signatures/{signature}`.
- `PetStaffDashboardController` already performs drop-in / checkout / cancel / reprint by row id.

## UX

1. **Search box at the top of `/petstaff/dashboard`** (GET form → `/petstaff/check-ins?q=…`).
2. **Results page** — one row per **booking** (not per pet): code, owner name + phone, pet
   names, status of each pet, check-in date, check-out date if any. Newest first.
   Exactly one match on a code → redirect straight to its detail page.
3. **Booking detail** `/petstaff/check-ins/{code}` — the booking summary (same partial as the
   drop-in summary), per-pet status, timeline (check-in → dropped-in → checked-out /
   cancelled with timestamps), signature thumbnail (authenticated route), link to the
   printed document, and the existing actions (Mark dropped-in, Check-out, Cancel,
   Re-print) wired to the existing row endpoints.

## Matching rules

Codes are random since 2026-12-06 (`PL-ACG5GK`, Plan 06 #7 second take), so there is no
"number" to search by any more. Input is trimmed; case and spaces/dashes don't matter.

| Input | Match |
|---|---|
| `PL-ACG5GK`, `pl acg5gk`, `PL ACG5GK` | code only → `booking_code =` (index). Jumps straight to the booking if it exists. |
| `ACG5GK`, `acg5gk` (6 code characters, no prefix) | code **or** name/phone (a 6-letter name like "Andrea" is a valid code shape). Jumps only if it mixes letters and digits. |
| 4+ digits | `users.phone` contains them (the last 4 are enough) |
| 1–3 digits | nothing |
| anything else | owner name / email `LIKE %q%` or pet name `LIKE %q%` |

Group results by `booking_code`; cap at 50 bookings, paginate beyond.

## Backend sketch

- `routes/web.php`, inside the `pet.staff.only` group:
  `GET /petstaff/check-ins` → `CheckInSearchController@index` (`petstaff.check-ins.index`),
  `GET /petstaff/check-ins/{code}` → `@show` (`petstaff.check-ins.show`), `{code}` constrained
  to `PL-\d{4}-\d{5,}`.
- `App\Services\CheckInSearch` — parses the query (table above) and returns bookings
  (collections of rows grouped by code) with `SUMMARY_RELATIONS` eager-loaded. No raw
  input in SQL; `LIKE` values escaped.
- Views: `petstaff/check-ins/index.blade.php`, `petstaff/check-ins/show.blade.php`; the
  summary reuses `x-check-in-summary`.

## Tests first (`tests/Feature/CheckInSearchTest.php`)

- Guest / client → redirected to `/` (not 403); staff → 200.
- Exact code → redirects to detail; detail lists every pet of the booking, not other visits.
- Partial number, phone, owner name, pet name each find the booking.
- Results group pets of one booking into one result; two visits of one owner are two results.
- Closed (checked-out, cancelled) bookings are found too and show their status.
- A code that does not exist → 404 on detail, "no results" on search.
- LIKE wildcards in input (`%`, `_`) are treated literally.

## Decisions (user, 2026-12-05)

1. **History:** results show the **last 6 months**; "Show more" widens by 6 months at a
   time. An exact code is found whatever its age.
2. **Detail page:** read-only plus the existing status actions (drop-in, checkout, cancel,
   re-print, view PDF). Editing is Part 2 below — **inside that page**, not the wizard.
3. **Clients** keep finding their visit **by phone only** for now. Looking up by code
   (code + phone, Avianca-style) is planned in `10-client-check-in-lookup.md`, which also
   records the risk of today's phone-only lookup.
4. **Who:** `PET_STAFF` and `SUPER_ADMIN` (`pet.staff.only`). Search box on the dashboard.

## Execution notes — Part 1 built 2026-12-05

- `App\Services\CheckInSearch` (matching table above; `exactCode()` normaliser; LIKE values
  escaped; owner name/email grouped inside `whereHas` so an `orWhere` cannot escape the
  correlation), `CheckInSearchController@index/show`, routes
  `petstaff.check-ins.index` / `petstaff.check-ins.show` (`{code}` constrained to
  `PL-\d{4}-\d{5,}`), views `petstaff/check-ins/{index,show}.blade.php`, search form on the
  dashboard.
- Results: up to 50 bookings per window, grouped by code, newest first; empty query lists
  every booking in the window.
- Staff actions accept `return_to` = a booking code and redirect back to that page
  (`PetStaffDashboardController::backTo()`); anything else → dashboard, so the field
  cannot redirect off-site.
- `x-check-in-summary` now shows the booking code instead of the row id ("Check-in: PL-…").
- Tests: `CheckInSearchTest` (15). Suite 199/0. Checked in the browser as the local seeded
  staff user: dashboard box, results for an owner name, detail page.
- 2026-12-06: codes became random (`PL-ACG5GK`); search rewritten — no number search,
  code prefix optional, phone from 4 digits, a bare 6-letter term searches code **and**
  names. `CheckInSearchTest` now 19 tests.
- Deviation: no pagination beyond the 50-booking cap per window — "Show more" by months
  covers the stated need; add paging if a window ever exceeds 50.

## Part 2 (planned) — Edit inside the detail page

**Requirement (user):** the detail page's **Edit** button edits the booking **right there**;
it must not open the check-in wizard (`/edit-check-in/{id}`).

- **UX:** an "Edit" toggle on `/petstaff/check-ins/{code}` turns the read-only cards into
  forms in place (Alpine `x-data` per section): owner (name, email, phone, address,
  emergency contact), and per pet: info, health (`unusualHealthBehavior` +
  `healthBehaviors` + `warnings`), feeding and medication lists, items, grooming.
  "Save" / "Cancel" per section, so a typo in one pet doesn't need the whole booking.
- **Backend:** server-side only — no localStorage draft, no wizard managers.
  `PATCH /petstaff/check-ins/{code}/owner`, `PATCH /petstaff/check-ins/{code}/pets/{checkIn}`,
  `PUT …/pets/{checkIn}/feeding`, `PUT /petstaff/check-ins/{code}/items`,
  `PUT …/pets/{checkIn}/grooming`, each a FormRequest. Reuse the existing writers so the
  rules stay in one place: `CheckInPetService::healthConditionsFrom()`,
  `processFeedingAndMedication()` (replace-not-append), `CheckInService::processInventory()`,
  `processExtraServices()` (sync). Owner edits must keep `phone`/`email` unique.
  The `{checkIn}` must belong to `{code}` (404 otherwise).
- **Signed bookings:** the signature is consent to what was on file when signing. Decide
  before building: (a) allow edits and record them (a `check_in_edits` audit table:
  who, when, field, old → new), or (b) block edits on signed rows except notes. Recommended: (a).
- **Tests first:** each section saves and re-renders; a pet of another booking → 404;
  client/guest → redirect `/`; duplicate phone/email → 422 with the message on the page;
  feeding/items replace, not duplicate; edit of a signed booking is audited.

## Part 3 — moved

Client lookup by code now lives in `ai/plans/active/10-client-check-in-lookup.md`.

## Out of scope

- Full-text search, fuzzy matching, exports.
- Changing how bookings are stored (still one row per pet; `booking_code` is the link).
