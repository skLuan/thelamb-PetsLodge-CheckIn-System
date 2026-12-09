# Plan 10 — Clients find their check-in securely (code + phone)

**Status: planned only (2026-12-06) — no code.** Decisions taken 2026-12-08 (below). Split out of Plan 09 (was its Part 3).
**Branch (when started):** `feature/10-client-check-in-lookup` off `develop`.

## Why

Today a client sees their visit on `/view-check-in` by **phone number alone** (`/check-in`
→ phone → `/view-check-in?phone=…`). That page shows the owner's name, email, address,
emergency contact, pets and health notes, and offers Edit / Delete.

**The user's concern (2026-12-06):** anyone who knows a client's phone number can open
that client's check-in. A phone number is not a secret — it is on business cards, chats,
the client's own WhatsApp. The same problem would exist with the booking code alone:
codes travel in emails, screenshots and the printed summary left on the counter.

Decision for now: **keep the phone-only lookup as it is** and solve it properly here, later.

## Reference: Avianca "Manage your booking"

The booking reference (e.g. `ACG5GK`) **plus the passenger's last name**. The code is what
the airline gave you; the second field is something a stranger holding only the code
doesn't have. Since 2026-12-06 our codes are already shaped like that: `PL-` + 6 random
characters without look-alikes (Plan 06 #7, second take), so they cannot be guessed or
walked — one half of the problem is solved.

## Proposal

1. **`/check-in` asks for two things:** the check-in code and the phone number. Both must
   belong to the same booking (`booking_code` = the normalised code — prefix optional, any
   case — **and** `users.phone` = the phone, digits only).
2. **Phone alone no longer opens a booking.** It may still start a **new** check-in (the
   wizard pre-fill for returning clients) — decide whether that pre-fill should also show
   less data until the code is given.
3. **One generic error** for every failure — "We couldn't find a check-in with those
   details" — never "code exists but phone is wrong" (no enumeration).
4. **Rate limit** per IP and per code (e.g. 5 attempts / 10 min), same generic message when
   throttled.
5. **Access is remembered per booking, not per phone:** after a successful match, store the
   booking code in the session; `/view-check-in` shows only bookings the session has
   unlocked. Today the page trusts `?phone=` in the URL — anyone can change it.
6. **Edit / Delete** from `/view-check-in` require the same unlocked session (today they are
   reachable by id).
7. Where the client gets the code: the confirmation email (already shows it), the printed
   summary (already), and the post-submit screen of the wizard (add it there).

## Tests first (`tests/Feature/ClientCheckInLookupTest.php`)

- right code + right phone → the booking; code typed lower-case / without `PL-` → same.
- right code + wrong phone, wrong code + right phone, unknown code → identical generic
  error and status code.
- `/view-check-in?phone=…` without an unlocked session → no booking data.
- 6th attempt in the window → throttled with the generic message.
- Edit / Delete of a booking the session has not unlocked → refused.
- Staff (`pet.staff.only`) keep full access through Plan 09's search, unaffected.

## Decisions (user, 2026-12-08)

1. **Second factor: phone.** Code + phone, as proposed above.
2. **It must be switchable.** The lodge may prefer to keep today's phone-only lookup, so the
   code requirement sits behind a boolean, e.g. `config('lodge.client_lookup_requires_code')`
   ← `LODGE_LOOKUP_REQUIRES_CODE` (default to be settled when building — `false` keeps
   production as it is today). With it `false`, `/check-in` asks only for the phone and
   behaves as now; with it `true`, everything in "Proposal" applies. Tests cover both modes.
   Note for the build: the session-unlock (proposal 5) and the Edit/Delete guard (6) are
   worth having in **both** modes — in phone-only mode the session is unlocked by the phone.
3. **Closed visits** (checked-out / cancelled) show a "this visit is closed" message, no
   data.
4. **No masking:** `/view-check-in` shows email/address/phone in full — the client has
   already proved code + phone, and needs to check and correct their own details.

## Still open

1. How long the unlocked session lasts (proposed: the browser session).
2. What a returning client sees when they type only their phone to start a new check-in.
3. Default value of the switch on production.

## Out of scope

- Client accounts / passwords / magic links.
- Staff search (Plan 09, built).
