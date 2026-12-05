# Plan 09 — Check-in search by booking code (staff; clients planned)

**Status:** Part 1 (staff search + read-only detail) **built 2026-12-05** on
`feature/09-staff-check-in-search`. Part 2 (edit inside the detail page) and Part 3
(client lookup by code) are **planned only**. Builds on Plan 06 #7 (`check_ins.booking_code`).

## Goal

Front-desk staff type what the client gives them — the check-in code from the email
(`PL-2026-00123`), a phone number or a name — and land on that booking with everything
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

Input is trimmed and upper-cased.

| Input | Match |
|---|---|
| `PL-2026-00123`, `pl 2026 123` | normalise to `PL-YYYY-NNNNN` → `booking_code =` (index) |
| `2026-00123`, `00123`, `123` | number part → codes ending in that number (`booking_code LIKE '%-00123'`) |
| 7+ digits | `users.phone` contains it |
| anything else (≥ 2 chars) | owner name `LIKE %q%` or pet name `LIKE %q%` |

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
3. **Clients** keep finding their visit **by phone only** for now. Looking up by code is
   Part 3 below — planned, with the risk of someone opening another client's check-in.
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

## Part 3 (planned) — Clients find their check-in by code

**Risk the user raised:** someone types a code that isn't theirs and sees another client's
details. Codes are **sequential** (`PL-2026-00123`), so guessing a neighbour's code is
trivial — **the code alone must never be enough**.

**Model: Avianca's "Manage your booking"** — the reservation code **plus the passenger's
last name** opens the booking. The code is what you were given; the second field is what
you already know and a stranger with only the code doesn't.

- **Form on `/check-in`:** "Check-in code" + "Phone number" (our equivalent of the last
  name — every booking has one, it's unique per owner, and clients already use it here).
  Alternative: owner's last name, exactly like Avianca — weaker (shared surnames) but
  friendlier if clients don't want to type the phone. Decide one.
- **Match rule:** both must match the same booking (`booking_code` = normalised code AND
  `users.phone` = the phone, digits only). On success the client lands on the existing
  `/view-check-in` page for that booking only.
- **No enumeration:** one generic error for every failure ("We couldn't find a check-in with
  those details") — never "code exists but phone is wrong".
- **Rate limit:** `throttle` per IP and per code (e.g. 5 attempts / 10 min), lockout message
  is the same generic text.
- **Scope of what is shown:** the same as `/view-check-in` today; no staff-only data
  (documents, signatures). Consider masking the phone/email on that page when it was
  reached by code.
- **Tests first:** right code + right phone → the booking; right code + wrong phone, wrong
  code + right phone, unknown code → the same generic error and status; 6th attempt →
  throttled; a closed (checked-out) booking → decide: show read-only, or "this visit is
  closed".

Open decisions for Part 3: phone vs last name as the second field; whether closed visits
are viewable; whether to mask contact details.

## Out of scope

- Full-text search, fuzzy matching, exports.
- Changing how bookings are stored (still one row per pet; `booking_code` is the link).
