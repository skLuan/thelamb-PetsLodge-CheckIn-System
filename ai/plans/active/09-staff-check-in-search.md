# Plan 09 — Staff check-in search (by booking code)

**Status: planned only (2026-12-05) — no code yet.** Builds on Plan 06 #7 (`check_ins.booking_code`).
**Branch (when started):** `feature/09-staff-check-in-search` off `develop`.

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

## Open questions (decide before coding)

1. Show **all history** (every past visit) or only the last N months?
2. Should the detail page allow editing the booking (reuse `/edit-check-in/{id}`), or stay
   read-only plus the existing status actions?
3. Should the client-facing `/view-check-in` also accept the code (today it is by phone)?
4. Any role beyond `PET_STAFF` / `SUPER_ADMIN` that should search?

## Out of scope

- Full-text search, fuzzy matching, exports.
- Changing how bookings are stored (still one row per pet; `booking_code` is the link).
