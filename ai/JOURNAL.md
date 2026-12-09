# PetsLodge — Agent Journal

> Running log of AI-agent work sessions. **Append, don't rewrite.** Newest session at the top.
> Purpose: give the next session (human or AI) context on what was done, what worked,
> what didn't, and what was deliberately left alone.
>
> Companion files: `CLAUDE.md` (operating guide), `AGENTS.md` (project map),
> `ai/plans/00-MASTER-PLAN-v1.0-beta.md` (roadmap). Older entries use the pre-2026-11-06
> paths (`AIplans/`, `plans/`, root `JOURNAL.md`) — mapping in `ai/README.md`.

---

## Session 2026-12-09 — Plan 11 follow-up (user feedback)

- Shared `x-check-in-summary` (step 6 + drop-in confirmation + staff detail) and the JS
  `SummaryRenderer`: Items to Store once, **above** the pets (was repeated per pet in
  Blade, last in JS). Items are now HTML-escaped in the JS renderer.
- Consent gates: first tick of T&C / data policy opens the modal (new
  `pop-ups/privacy-policy.blade.php`); AGENTS §6f rule 5. T&C close button no longer
  traps the user.
- Dashboard: started bookings only in Dropped-In, pending pets inside the warning with
  JS "Drop in" + "Drop all"; "Drop all pets" on Checked-In cards (`droppedInBooking`).
  Trap: `only()`/`except()` on an *Eloquent* collection of groups calls `getKey()` → use `toBase()`.
- **Local app is now on port 8070** (8080 answers 404 from something else): run QA with
  `QA_BASE_URL=http://localhost:8070`.
- Suite **219/0**; `wizard-ux.mjs` 37/37, `pet-selection` 17/17, `draft-storage` 16/16.

---

## Session 2026-12-07 — Plan 11: wizard UX, data-processing policy, dashboard by booking

**Branch:** `feature/11-wizard-ux-privacy` off `develop`. Plan: `ai/plans/active/11-wizard-ux-privacy-and-fixes.md`.

- **Drop-in reload (bug):** `CheckInHandler` waited for `DOMContentLoaded`, which had
  already fired when the inline script built it → native submit. Now binds immediately
  when the DOM is ready, guarded by `data-check-in-handler-bound`.
- **Grooming pets (bug):** `#groomingPetSelector` was never filled. `PopupManager.renderGroomingPetSelector()`
  renders one checkbox per pet, on step entry and on pet-list changes. Added
  `grooming.petsChosen` so "all pets" stays the default until the client picks (also set
  by `transformBookingForWizard` on edit). `removePetFromCheckin` re-indexes `grooming.pets`.
  Selector keys are stripped before step 5 and skipped by every service loop.
- **UX:** scroll-to-top on step change; State is a select (`config/us_states.php`,
  default Florida, legacy values kept as an extra option in Blade *and* both JS fillers);
  Add Pet and Submit moved onto the tabbar row (`syncTabbarExtras`); Next disabled on
  step 2 with no pets; step 3 is a Morning | Afternoon | Night grid grouped by pet (the
  old flat/grouped toggle is gone — "Same feeding for all" now only changes targets);
  inline `role=alert` error replaces the feeding `alert()`.
- **`/view-check-in`:** Items to Store above the pets. A pre-existing uncommitted change
  in that file (Edit hidden on signed bookings) was the user's and was kept.
- **Dashboard:** grouped by booking code, mixed bookings in both columns, pending warning.
- **Privacy policy:** `privacy_policies` + `check_ins.privacy_policy_id`, editor, public
  page + JSON, step 6 checkbox, step 5 422 without consent. AGENTS §6f.
- `DRAFT_SCHEMA_VERSION` 1 → 2: `draft-storage.mjs` now uses a `SCHEMA` constant.
  **Open tablet drafts get quarantined on deploy — deploy when no check-in is in progress.**
- Suite **216/0** (+11: `PrivacyPolicyTest`, `DashboardByBookingTest`). QA: new
  `scripts/qa/wizard-ux.mjs` 30/30, `pet-selection.mjs` 17/17, `draft-storage.mjs` 16/16,
  consoles clean. Drop-in checked by hand with a throwaway staff user (deleted afterwards).
- Pint: touched files clean; `CheckInService.php` still non-compliant from HEAD (only a
  one-word edit made, not reformatted).

### Left for a human

- Review the v1 policy text (`PrivacyPolicy::initialContent()`) — it is a placeholder
  draft, not legally reviewed. Publish the real wording from `/petstaff/privacy`.
- Merge/deploy timing (schema bump, see above).

---

## Session 2026-12-08 — Plan 06 closed; Plan 10 decisions; stored XSS in health notes fixed

**Worktree branch:** `claude/project-review-close-items-f02e11` off `develop` (`129e340`).
Uncommitted. The main checkout is on `feature/11-wizard-ux-privacy` with uncommitted Plan 11
work, so I avoided every file Plan 11 touches.

- **Plan 06 closed** → `ai/plans/done/`. #4: an agent proofread fixed three lines (drop-in
  confirmation sentence; "phone number" on `/check-in` and `/drop-in`). #3 not reproducible.
  #8 moved to the master plan's new **"Deferred to v1.1"** section; #1 stays Simon's.
- **Plan 10 decisions** (user): phone as second factor, **behind an on/off switch** so the
  lodge can keep phone-only; closed visits show a message only; no masking. 3 minor
  questions left in the plan.
- **Stored XSS fixed (user said "fix it here"):** client-entered `healthBehaviors` /
  `warnings` were concatenated into HTML and printed with `{!! $note !!}` in
  `CheckInSummary.blade.php` (step 6, staff booking detail) and
  `Drop-in-confirmation.blade.php`, so a client could run script in a staff browser. Now
  the notes are `label`/`text` pairs and the text goes through `{{ }}`. In
  `SummaryRenderer.js` **every** draft value was interpolated into `innerHTML` (name,
  email, feeding, items, grooming notes…); all go through the new
  `SummaryRenderer.escape()`. Tests: `HealthNotesEscapingTest` (2, both pages, red before
  the fix). JS checked in Node against the real module with a malicious draft: 23 raw tags
  before, 0 after. `vite build` OK. **Not checked in a browser:** the app on :8070 serves the
  main checkout, not this worktree.
  - Same raw pattern, **not touched, dead code:** `CheckInSummaryUpdater.js` (imported
    nowhere) and `PopupManager.updateGroomingSummary()` (`#groomingSummary` exists in no
    view). The PDF already escaped (`{{ $note }}`).
  - **Merge note:** Plan 11 has uncommitted edits to `CheckInSummary.blade.php` and
    `SummaryRenderer.js` (it escapes items in JS on its own). Expect small conflicts. Keep
    this branch's `escape()` on every value.
- **Running a worktree's tests in Docker:** the container mounts the main checkout, so
  symlinking `vendor` alone runs the worktree's tests against the **main checkout's
  `app/`**. The Composer autoloader resolves `App\` from `/var/www`, which produced 19 bogus
  failures. That needs a bootstrap that re-points `App\` / `Database\` / `Tests\` (PSR-4
  and classmap) to the worktree, plus `public/build` linked for the Vite manifest. With
  both: **205/0**, then **207/0** with the XSS tests. All links were removed afterwards
  (the bootstrap file was temporary; recreate it from this description if needed).
  Building the worktree's assets works with `node ../../../node_modules/vite/bin/vite.js
  build`, but only after the container-made `vendor` symlink is gone: Windows can't read it
  and Tailwind scans `vendor/`.

### Left for a human

- Glance at the three #4 copy lines (rule: English copy reviewed by a person).
- Deploy the XSS fix soon (production is affected). Merging it with Plan 11 will conflict in
  `CheckInSummary.blade.php` and `SummaryRenderer.js`.
- Open step 6 and the drop-in confirmation in a browser once this is merged, to confirm
  the summary looks the same.
- Plan 10's remaining questions: unlock-session length, returning-client view, and the
  switch's default value on production.

---

## Session 2026-12-06 — Random booking codes, Plan 10, `/view-check-in` console fix

**Branch:** `feature/06-random-booking-code` off `develop`.

- User asked for Avianca-style codes: now `PL-` + 6 random unambiguous characters
  (`PL-ACG5GK`), assigned in a `creating` hook; a migration regenerated the old
  sequential codes (production had no real bookings — user's call). Details: Plan 06
  "Second take".
- Staff search adapted: no "number" search; prefix optional; phone from 4 digits. Two
  traps caught while writing it: a bare 6-letter name ("Andrea") is a valid code shape,
  so without the prefix code **and** names are searched; and 1–3 digits must return
  nothing explicitly — an empty condition group is dropped by Laravel and would have
  listed every booking.
- Client lookup stays phone-only on purpose; code + phone planned in
  `ai/plans/active/10-client-check-in-lookup.md` (Part 3 of Plan 09 moved there), which
  records the user's point that a phone number alone is not a secret either.
- `/view-check-in`: no longer loads `form-processor.js`; popup initialiser guarded.
  Console clean in the browser pane; the page only loads `app.js` now.
- Suite **205/0**; `pet-selection.mjs` 17/17, `draft-storage.mjs` 16/16, consoles clean.

### Left for a human

- Plan 10's open decisions (phone vs last name, closed visits, masking, session length).
- Plan 09 Part 2: audit vs block edits on signed bookings.

---

## Session 2026-12-05 (c) — #7 deployed; Plan 09 Part 1: staff search

- #7 committed (`b92d2c0`) and deployed via push to `main` (gate: 184 passed; migration
  `add_booking_code_to_check_ins_table` DONE on production). No backup — the user said
  production holds no real data yet and losing it is acceptable.
- User's decisions for Plan 09: 6-month window + "Show more"; detail read-only + current
  actions; staff and super admin only; search box on the dashboard. Planned (not built):
  edit inside the detail page (not the wizard), and client lookup by code — paired with
  the phone, Avianca-style, because sequential codes are guessable.
- Built Part 1 on `feature/09-staff-check-in-search`: `CheckInSearch`,
  `CheckInSearchController`, two views, dashboard form, `return_to` on staff actions,
  summary component shows the code. `CheckInSearchTest` 15; suite **199/0**. Checked in
  the browser pane as the local seeded staff user.
- Caught while writing it: an `orWhere` inside `whereHas('user')` would have matched every
  check-in whenever any user's email matched — grouped it.

### Left for a human

- Decide Plan 09 Part 2 (audit vs block edits on signed bookings) and Part 3 (phone vs last
  name; closed visits viewable?; mask contact details?).
- Still open: `/view-check-in` console error (`initializeFeedingMedicationPopup`), not fixed.
  *(Fixed 2026-12-06.)*

---

## Session 2026-12-05 (b) — Plan 06 #7: booking code `PL-2026-00031`

**Branch:** `feature/06-booking-code` off `develop` — **uncommitted, not deployed**.

- Decisions with the user: one code per booking, `PL-{year}-{first row id}`, shown on
  `/view-check-in`, staff dashboard, drop-in (page + PDF), confirmation + drop-in emails.
  Details and implementation in Plan 06 Execution notes; AGENTS §6e is the rule set.
- Additive migration with backfill (`BookingCodeBackfill`), verified on the dev DB incl.
  rollback. Tests: `BookingCodeTest` 14 new; suite **184/0**.
- Trap hit: bare `Event::fake()` silences the model hook — recorded in CLAUDE.md §4.
- Searched-for feature (staff search) **planned only**: `ai/plans/active/09-staff-check-in-search.md`.
- Visual check of `/view-check-in` in the browser pane: "Check-in PL-2026-00031 for:" with
  all 4 pets. Dashboard and drop-in only checked by tests (they need a staff login).
- Pre-existing bug noted, not fixed: `/view-check-in` with a booking throws in
  `PopupManager.initializeFeedingMedicationPopup()` (no popup on that page).

### Left for a human

- **Before deploying this branch: back up the production DB** — the migration writes a
  code to every existing `check_ins` row (additive, reversible, but it is the first data
  write on live rows).
- Answer Plan 09's open questions before the search is built.

---

## Session 2026-12-05 — Bug 2 deployed; deploy now gated by the test suite

**Branches:** `develop` ← merge of `fix/05-cookie-stabilization` (`80bc8ff`, suite 170/0),
`main` fast-forwarded and pushed; then `feature/08-test-gate`.

- The user had already committed Bug 2 (`9d752fb`) and set `DEPLOY_ON_PUSH=true` as a
  **repo** variable on 2026-12-01, so the push of `main` deployed by itself (run
  47555485700, all steps green). My manual dry run ran right after it. Production bundle
  `form-processor-C4FFY-Q2.js` checked: contains the quarantine key, the new phone rule
  and a single `DOMContentLoaded` listener.
- **Gap found:** with push-to-deploy on, nothing ran the tests. Added `tests.yml` (PHPUnit
  on MySQL 8 in CI) and made `deploy` `need` it. First CI run: 170 passed. Details in
  Plan 08 → "Test gate".
- Repo was renamed to `skLuan/thelamb-PetsLodge-CheckIn-System`; `origin` updated locally.
- Plan 08 criteria ticked with evidence (push deploys, routes, leak loop, symlink,
  migrations, consecutive deploys). Console check on prod: one 403 on the `/check-in`
  document in headless Chrome only (curl with the same UA → 200; likely the `hcdn` bot
  check) — left for a human look.
- Mail DNS verified (read-only lookups): SPF includes Hostinger, DKIM `hostingermail-a`
  active, DMARC `p=none`, MX Hostinger. Table in Plan 08.

### Left for a human

- Open https://petlodge.fun/check-in in a normal browser and check the console is clean.
- Still from before: staff user via `staff:create`, tablet QA (Plan 05),
  signatures backup, `LODGE_*` on the server. Optionally delete the no-op
  `DEPLOY_ON_PUSH` on the `production` environment.

---

## Session 2026-12-01 — Plan 05 Bug 2: draft schema, quarantine, phone rule

**Branch:** `fix/05-cookie-stabilization` (fast-forwarded to `develop` first). Not deployed.

- Docker was down at the start of the QA run (new day); `docker compose up -d`.
- Done (details: Plan 05 Execution notes + `CHECKIN_COOKIE_REFACTOR_README.md` →
  "Stabilization findings"): `schemaVersion` + `validateStoredDraft()` at init with
  quarantine to `pl_checkin_data_backup`; the phone rule now only discards another
  client's draft and recreates one; removed 3 write-only id cookies;
  `resetToOriginal()` now repaints; size audit (3-pet draft 3.3 KB, 6.5 KB in edit mode).
- **Privacy bug found (pre-existing):** with another client's draft stored, step 1 showed
  the **previous client's name, email and phone** — `FormDataManager.js` auto-initialised
  and painted before `form-processor.js` discarded the draft (and the module initialised
  twice, doubling every UI repaint). Auto-init removed, ownership check moved before
  `initialize()`, listener registration idempotent. Covered by `draft-storage.mjs`.
- **Stale doc found:** `AGENTS.md` §8's `FormDataManager.…` console helpers never worked —
  the managers are not globals. Only `debugCheckin()` / `debugCookies()` exist. Fixed §8.
- QA: `scripts/qa/draft-storage.mjs` 16/16 (old JS: corrupt draft half-loads and `.map`
  throws); `pet-selection.mjs` 17/17; console clean. Shared CDP client extracted to
  `scripts/qa/cdp.mjs`. PHP untouched, suite still 170/0 from the merge.
- QA Chrome stopped by filtering on `--remote-debugging-port=9333` only (not a blanket
  `taskkill`, unlike 2026-11-30).

### Left for a human

- Plan 05's manual QA matrix on the real tablet (Chrome + Safari). The plan stays in
  `active/` until then; everything else in its Definition of Done is ticked.
- Deploy this branch when ready (`develop` → `main` → `gh workflow run deploy.yml --ref main`).

---

## Session 2026-11-30 (d) — Merge everything, deploy to production

- Only `fix/05-cookie-stabilization` had commits not in `develop`; every other branch
  (local and remote) was already contained. Merged it (`b5dfa41`), suite **170/0**,
  fast-forwarded `main`, pushed `develop`, `main` and `fix/05-cookie-stabilization`.
- Deployed `main` by `workflow_dispatch` (dry run, then real). Details and the three
  runs in Plan 08 → "Second deployment": 5 junk files in the server root deleted (user
  confirmed); first real run failed because the GitHub **`production` environment**
  overrode `HOSTINGER_PHP` with `8.3`; fixed on the environment; third run green.
- Production now has: idempotent retry, no `/register`, no `/api/checkin/submit`,
  `staff:create`, the Bug 1 pet-selection fix, and the Plan 06 copy changes.

### Left for a human

- Create the first staff login on the server with `staff:create` (see CLAUDE.md §5).
- Decide whether pushes to `main` should deploy: set `DEPLOY_ON_PUSH=true` as a
  **repository** variable (the environment one does nothing), or delete it from the
  environment to avoid confusion.
- Smoke-test one real check-in on production with 2 pets (Bug 1 + retry fixes).

---

## Session 2026-11-30 (c) — Plan 05 Bug 1: "Add Pet" overwrote / duplicated pets

**Branch:** `fix/05-cookie-stabilization` (Bug 3 work committed as `4b08c80`, `0c32068`,
`d9d3c92`; this part as `41a175e` + docs). Nothing pushed.

- Root cause and fix in the plan's Execution notes: add-vs-update was decided by a global
  `.pill.selected` that step 3 also writes ("Same feeding for all", feeding-target pills)
  and that step 2's pill rebuilds wipe. New `PetSelectionManager` holds the edited index
  explicitly. Reproduced exactly as reported: "Add Pet" after step 3 → `["Charlie","Bravo"]`.
- **No browser MCP this session**, so QA was done by driving headless Chrome over the
  DevTools protocol from Node: `scripts/qa/pet-selection.mjs`, 17/17 on the fix, 8 FAIL on
  the old build (git stash → build → run → pop → rebuild). Console clean.
- Gotcha that cost time: loading `/new-form?phone=X` on a fresh browser clears the draft
  (phone mismatch) without recreating it — later "Add Pet"s are silent no-ops. Real users
  always pass step 1 first, which recreates it. Recorded in Plan 05 (Bug 2 inventory).
- ⚠️ Stopping the headless Chrome used a broad `taskkill /IM chrome.exe` filter first; if the
  user had Chrome open it may have been closed.

### Left for a human

- Try Bug 1's scenario once on the real tablet/Safari (the QA ran in desktop headless Chrome).

---

## Session 2026-11-30 (b) — Plan 05 Bug 3: idempotent retry, suite all green, `/register` closed

**Branches:** `develop` ← fast-forward to `feature/08-hostinger-deploy` + merge of
`chore/06-ui-polish` (`764aee8`, journal conflict resolved by keeping both entries; suite
156/4 on the merge, unchanged). Work on `fix/05-cookie-stabilization` off it — **uncommitted**.
Nothing pushed.

**Environment:** `.env.docker` was still the empty *directory* Docker created on 2026-11-27,
so `app`/`queue` could not start. Rebuilt it from `.env` with `DB_HOST=mysql` (gitignored).
⚠️ The live PrintNode key it used to hold is gone — `.env` had `PRINTNODE_FAKE=false`
and whatever key `.env` carries.

**Plan 05 taken over from the mid dev (user's call).** Details in the plan's Execution notes:

- Step 2 created a new pet on every replay, so a half-failed multi-pet submission retried
  with Submit duplicated pets and open stays. Now reuses a pet **with an open stay** only.
- `/api/checkin/submit` (always 500) removed; `CheckInSubmissionTest` rewritten around the
  real step1→5 flow.
- **Security:** Breeze `/register` made every account `ADMIN` and is public on
  petlodge.fun (only saved by a 500 on the missing `phone`). Removed; new
  `php artisan staff:create`.
- `ExampleTest` fixed to the intended redirect.
- Suite **170 passed / 0 failed** (was 156/4). Pint on the 10 touched PHP files.
- Docs: `AGENTS.md` §4/§5/§6b, `CLAUDE.md` (baseline, `.env.docker` trap, **"app is not
  live yet" was stale — it is live**), 5 specs, master plan rows 3 and 8, Plan 08 test-gate note.

Gotcha: a `cat > file` with no heredoc in a Bash call waited on stdin and hung the tool;
pass `< /dev/null` to `docker compose exec -T`.

### Left for a human

- Re-enter the real PrintNode key in `.env.docker` if local printing is needed.
- After this branch is deployed: create the first staff login on the server with
  `/opt/alt/php83/usr/bin/php artisan staff:create …`.
- Plan 05 Bug 1 (add-pet edit mode) and Bug 2 need browser QA.
- The CI test gate (Plan 08) can now be enabled — the suite is green.

---

## Session 2026-11-30 — Plan 02 closed (production email received)

**Branch:** `feature/08-hostinger-deploy` (uncommitted; docs only).

The user reported that the email **arrived in production** after the Plan 08 deploy. That
was Plan 02's last open acceptance criterion:

- `git mv ai/plans/active/02-transactional-emails.md ai/plans/done/`, criteria ticked,
  closing Execution notes appended.
- Master plan row 2 → **Done** 2026-11-30.
- The email came from a **real production check-in**, so the queue + hPanel cron path is
  proven too → ticked Plan 08's "queued email arrives" criterion.
- `CLAUDE.md` §5: removed "Hostinger SMTP send never happened".

No code touched, no tests run. The pre-existing staged `pet-staff` → `petstaff` changes on
this branch were left as they were.

### Left for a human

- SPF/DKIM on `petlodge.fun` (`dig TXT petlodge.fun`).
- `LODGE_*`: phone added to `.env.production`; address/email/website pending. Copy them
  to the **server** `.env` and run `config:cache`, or the footer stays name-only.

---

## Session 2026-11-27 — Plan 08: first deployment to Hostinger (LIVE)

**Branches:** `feature/08-hostinger-deploy` and `develop` both fast-forwarded to `8f8924d`
(plus this session's docs commit). `main` untouched.

**https://petlodge.fun/ is live.** The domain was re-pointed, so `public_html` was empty
and the layout-migration script was not needed (kept in `scripts/hostinger/` for reference).
Bootstrapped by hand (`.env`, `public_html -> public`), then GitHub Actions run #8 deployed:
all steps green, smoke test passed, `.env`/`vendor`/`artisan`/`laravel.log` not reachable,
assets load from `/build/assets/`, 13 migrations ran.

- Added `scripts/hostinger/{migrate,rollback}-layout.sh` and `.github/workflows/deploy.yml`
  (manual runs default to `dry_run=true`; push-to-main deploys only if `DEPLOY_ON_PUSH=true`
  — **not set**, so a push to `main` does nothing yet).
- GitHub secrets `HOSTINGER_SSH_{HOST,PORT,USER,KEY}`, `HOSTINGER_DEPLOY_PATH` and variable
  `HOSTINGER_PHP=/opt/alt/php83/usr/bin/php` are set (default `php` over SSH is 8.2).
- The old `~/.ssh/petlodge_deployment` private key was an empty placeholder; a new deploy key
  was generated and registered in hPanel as `github-actions`.
- `.env.production`'s `APP_KEY` was a 32-hex string, not `base64:`. A real key is on the
  server only; the local file is unchanged.
- The dry run caught `screenshots/`, `scripts/` etc. being uploaded and a `*deleting` of
  Hostinger's placeholder file — excluded before the live run.
- Seeded **reference data only** (statuses, genders, castrated, kinds, moments, T&C). Did
  **not** run `DatabaseSeeder`: `UserSeeder` hardcodes `password123` accounts.
- A `git commit` landed on the wrong branch because the working tree had switched to
  `chore/06-ui-polish` mid-session; fixed with `git branch -f`. Unrelated uncommitted
  changes in the working tree were not touched or committed.
- Not tested: a real check-in end to end, PDF/signature on the server, or email.

### Left for a human

1. **Create the first staff/admin user** — there are none (`users=0`), so nobody can log in
   to `/petstaff/*`. No default-password seeder was run on purpose.
2. **Queue cron in hPanel → Cron Jobs** (no `crontab` on the host; every minute):
   `cd /home/u189079842/domains/petlodge.fun && /opt/alt/php83/usr/bin/php artisan queue:work --stop-when-empty --tries=3 --backoff=30 --max-time=55 >> storage/logs/queue.log 2>&1`
   Use the php83 path — the plain `/usr/bin/php` is 8.2.
3. Confirm mailbox `no-reply@petlodge.fun` exists and `MAIL_PASSWORD` is right; run
   `php artisan mail:test you@example.com` on the server. SPF/DKIM.
4. Edit the T&C at `/petstaff/terms` — seeded text still has `[Insert Address]`.
5. Fill `LODGE_ADDRESS/PHONE/EMAIL` in the server `.env`, then re-run `config:cache`.
6. Set repo variable `DEPLOY_ON_PUSH=true` when you want pushes to `main` to deploy.
7. Back up `storage/app/signatures/` (legal evidence, outside the DB and git).
8. Rotate/replace the local `.env.production` `APP_KEY` so it matches the server's, or
   delete the file — it is gitignored but now misleading.
9. Plan 08 stays in `active/` until the cron + one real email/check-in are verified.

---

## Session 2026-11-26 (b) — PHP 8.3, domain typo fixed, Plan 08 rewritten from prior art

**Branch:** `feature/04-multi-pet-health-food` (uncommitted, on top of `6b7ef33`).

### Domain: `petlogde.fun` → `petlodge.fun`

The old spelling was a typo. Production is **https://petlodge.fun/**. Replaced in **36
places across 10 files**: `.env`, `.env.docker`, `.env.example`, `.env.production`,
`CLAUDE.md`, `ai/JOURNAL.md`, the master plan, `02-transactional-emails.md`, Plan 08 and
`docs/DEPLOYMENT_GUIDE.md`. No occurrence left anywhere outside `vendor/`.

**Left for a human:** the Hostinger mailbox must now be `no-reply@petlodge.fun`.
`AGENTS.md` §6b: Hostinger rejects mail whose From is not the authenticated mailbox, so a
mailbox still on the old spelling breaks every client email silently.

### PHP 8.3

`Dockerfile` → `php:8.3-fpm-alpine`, matching the Hostinger server. Local, CI and
production are now all 8.3. Verified `PHP 8.3.37` in both the app and queue containers,
extensions intact (`pdo_mysql redis intl gd zip bcmath`), vendor still on ext4 with dev
deps. Suite: **156 passed / 4 failed** — identical to the 8.2 baseline, same known-red
four.

**Bug found in our own documented procedure.** The reseed command written yesterday
(`docker compose down && docker volume rm petslodge_vendor_data && docker compose up -d
--build`) **fails**: `app` and `queue` both mount `vendor_data`, Docker seeds it per
container, and on an empty volume they race —
`failed to mkdir .../vendor/_data/brick: file exists`. Correct sequence, now in both
`AGENTS.md` §3 and `docker-compose.yml`:

```bash
docker compose down
docker volume rm petslodge_vendor_data
docker compose build
docker compose up -d app   # seed with ONE service
docker compose up -d       # then the rest
```

### Plan 08 rewritten against two working deployments

The user pointed at `skLuan/PersonalLaravelWepPage` (luane.online) and
`skLuan/thelamb.studio-web`, both already deploying Laravel to Hostinger via GitHub
Actions. Both were read in full; Plan 08 is now mostly "copy what those do". Key
corrections to the earlier draft:

- **Laravel root = the domain dir** `~/domains/petlodge.fun/`, not a `laravel/`
  subdirectory. The earlier draft argued `--delete` could wipe `public_html`; luane.online
  solves that with `--exclude='/public_html'` and has been running that way. Consistency
  with a deployment the user already operates wins.
- **`public_html -> public`** (whole-dir symlink), created by a one-time
  `migrate-layout.sh` ported from the personal repo — which does exactly the move
  PetsLodge needs (the app is currently served *from* `public_html`, exposing `.env`,
  `vendor/` and `storage/`). Dry-run by default, backs up first, has a rollback script.
- thelamb uses a different docroot strategy (`link-docroot.sh`, per-entry symlinks into a
  real `public_html`) because Hostinger only allows **subdomains inside `public_html`**.
  Noted as the switch-to option if staging is ever wanted.
- **Decision 6 answered with evidence: no `route:cache`, no `optimize`.**
  `routes/web.php` has 3 closure routes (`/check-in`, `/dashboard`,
  `/admin/monitoring-dashboard`); closures cannot serialize. Laravel 10's `optimize` runs
  `config:cache` + `route:cache` (`Foundation/Console/OptimizeCommand.php`), so it is out
  too. Use `config:cache` + `view:cache`, which is exactly what luane.online does.
- Adopted from thelamb: SSH key CRLF normalisation + `ssh-keygen -y` validation (a key
  copied on Windows fails with `error in libcrypto`), `ssh-keyscan`, server-side `.env`
  preflight (APP_KEY set, APP_DEBUG false), `trap 'artisan up' EXIT`, `HOSTINGER_PHP`
  override, and the warning that `HOSTINGER_DOCROOT`/`SITE_URL` must be **variables, not
  secrets** or `vars.` reads them empty.
- Adopted from the personal repo: the **leak loop** smoke test asserting `/.env`,
  `/vendor/autoload.php`, `/storage/logs/laravel.log` etc. are not 200.
- **Decision 5: SSH**, not FTP — FTP would rule out `ln -s`, `migrate --force` and the
  smoke tests.
- Tests cannot gate the deploy yet: 4 known-red tests mean the gate could never pass.

### Left for a human

- Plan 08 is still **unexecuted**. Step 0 (the layout migration) is manual and must be
  done before any CI runs.
- Hostinger mailbox rename (above).
- `.env.production:90` still says "PrintNode pulls the PDF over HTTP, so APP_URL must be
  the public https URL" — stale since Plan 07 (`AGENTS.md` §6d rule 6: APP_URL no longer
  affects printing). Left alone; one-line comment fix.
- `composer.json` still has no `config.platform.php` pin.
- Nothing committed this session.

---

## Session 2026-11-26 — Docker performance audit, tabbar hardening, deploy plan

**Branch:** `feature/04-multi-pet-health-food` (uncommitted, on top of the 2026-11-25 work).

### Docker performance — the app was ~2.9 s per request

Measured, not guessed. The user suspected the queue container or MySQL load; both were
innocent:

| Probe | Result |
|---|---|
| Bare 302 redirect (`/`) | **2.83 s** avg over 15 requests |
| MySQL connect / query | 2.3 ms / 0.28 ms — idle |
| Redis | < 1 ms, queue depth 0 |
| `stat()` on the bind mount vs container fs | **5.87 ms** vs **0.007 ms** (840×) |

Cause: `/var/www` is a WSL2 **9p** mount of `C:\`. A Laravel bootstrap includes 455 PHP
files (421 in `vendor/`); 455 × 5.87 ms ≈ 2.67 s, which matches the observed time.
`php artisan serve` runs under the CLI SAPI where `opcache.enable_cli` is Off, so nothing
was cached between requests.

A/B test of the obvious fix showed opcache alone is **not** enough — the cost is the
`stat()` calls, not compilation:

| Config | avg | requests > 0.5 s |
|---|---|---|
| opcache off (as shipped) | 2.834 s | 15/15 |
| opcache on, `validate_timestamps=1` | 2.783 s | 15/15 |
| opcache on, `validate_timestamps=0` | 0.088 s | 0/15 |

Shipped instead (keeps hot-reload, no repo move):
- `vendor_data` **named volume** over `/var/www/vendor` → **2.83 s → 0.17 s**.
- Dockerfile drops `--no-dev` (the volume is seeded from the image; without dev deps
  `artisan test` in the container has no PHPUnit).
- `docker-entrypoint.sh`: `SKIP_MIGRATIONS` → **`SKIP_SHARED_SETUP`** (old name still
  honoured), now also gating cache clearing and `storage:link`. The queue container was
  running `view:clear` on the **shared** bind mount, wiping the compiled Blade views the
  app serves from — and `--max-time=3600` makes it do that hourly. That was the real
  "the app got slow after I added the queue". Also fixes a latent `storage:link` race
  where the loser exits non-zero under `set -e`.

**Not done:** moving the repo into a WSL2 distro (the proper fix, ~0.1 s). There is no
user distro installed — only Docker Desktop's internal `docker-desktop` VM, which is not
a safe home for the project.

### `tabbar.js` — stale assets, then a real fragility

Reported error: `can't access property "classList", document.getElementById(...) is null`.
Diagnosed as a **stale bundle**: the built file looped `step1..step7` while the markup has
6 steps since health-info moved into the pet step. `public/build` is gitignored, so the
`git pull` never refreshed it.

Fixed the fragility, not just the symptom — the count was hard-coded in four places.
`tabbar.js` now **derives its steps from the DOM** (`.step[id^='step']`), guards every
`getElementById`, and clamps `?step=`. Browser-verified (this closes the 2026-11-25
"browser QA" item): fresh-tab console clean, walk `step1→6` plus four extra clicks with no
uncaught errors, rewind to step1, `?step=99` clamps to 6.

### Dead health-info views removed

Closes the other 2026-11-25 open item. Deleted, all three referenced by nothing:
`components/steps/health-info.blade.php` (held the duplicate `id="step4"`),
`components/forms/health-info.blade.php`, and `app/View/Components/forms.health-info.php`
— the last could never autoload anyway (`class formsHealthInfo` in a file named
`forms.health-info.php` breaks PSR-4). `MultiPetHealthFoodTest` still 4/4 green afterwards;
`/new-form` and `/check-in` still 200.

### Trap found: a leftover `public/hot`

A `public/hot` dated 2026-11-06 pointed `@vite` at `127.0.0.1:5173` with nothing
listening, so **no JS or CSS loaded at all** (`ERR_CONNECTION_REFUSED`). Deleted; it is
gitignored and regenerated by `npm run dev`. Worth knowing: if the dev server dies
without cleaning up, the whole front end goes dark until you restart it or remove the file.

### Docs

- `AGENTS.md`: vendor volume + `SKIP_SHARED_SETUP`; the asset traps (`public/build`
  gitignored, `public/hot`, why `npm run dev` should stay off Docker); new **§6a Per-pet
  health** (the `healthBehaviorDetails` → `healthBehaviors` → `health_conditions` rename
  chain, legacy `"1"` rows, dead step4); `steps/` corrected from 7 components to 6;
  `tabbar.js` given its own row; two new debugging symptoms.
- New **`ai/plans/active/08-github-actions-hostinger-deploy.md`**.

### Tests

Full suite after the deletions: **156 passed / 4 failed (542 assertions)** — identical to
the 2026-11-25 baseline, no new failures. The 4 are the documented known-red set
(`AGENTS.md` §4), confirmed by running them in isolation: `Feature\ExampleTest`,
`Auth\RegistrationTest > new users can register`, and both `CheckInSubmissionTest` cases.
No PHP was changed this session, so no Pint run.

### Left for a human

- **Plan 08 is unexecuted** — review it before anyone builds the workflow. It needs
  decisions on SSH-vs-FTP and on the `public_html` strategy.
- ~~`public/.htaccess` is gitignored~~ — **fixed**: `.gitignore` now carries
  `!public/.htaccess` and the file is tracked.
- **PHP drift.** The server runs **8.3** (user-confirmed), the Dockerfile builds 8.2, and
  `composer.json` has no platform pin. CI resolving `vendor/` against the wrong version
  fails at runtime, not at build time. Plan 08 §"PHP version drift" — preferred fix is to
  move local Docker to 8.3 so all three match.
- **Hostinger shared hosting cannot change the document root** (verified against
  Hostinger's docs). Plan 08's first draft recommended it; corrected to a
  `public_html` → `laravel/public` symlink, with a split-public fallback.
- Nothing committed this session.
- The repo-into-WSL2 move is still the real fix for local performance.

---

## Session 2026-11-27 — Plan 04 closed, Plan 06 quick wins

**Branch:** `chore/06-ui-polish` (from `feature/08-hostinger-deploy`; uncommitted). The
uncommitted Plan 08 work (`.github/`, `scripts/hostinger/`, deploy docs) was already in the
working tree and travelled with the checkout — untouched.

- Plan 04 → `ai/plans/done/` (user confirmed QA passed and the health-info views were
  deleted in `6b7ef33`); obsolete draft `04b` removed.
- Plan 06: #2 Drop-in wording, #5 discount highlight, #6 no check-in ID in the checkout
  email, plus `error` flashes on the staff dashboard. #3 not reproduced, #4 needs a human
  proofread. Details in the plan's Execution notes.
- **Blocker (environment):** `.env.docker` is an **empty directory** (created 16:33 by Docker
  after the host file disappeared), so `app`/`queue` fail with "mount a directory onto a
  file". Fix: `Remove-Item .env.docker`, restore the real file, `docker compose up -d
  --force-recreate app queue`. Test suite not run this session for that reason.
- Gotcha: PowerShell `Set-Content -Encoding UTF8` adds a BOM and mangles emoji in Blade —
  use the Edit tool.

---

## Session 2026-11-25 — Plan 04 audit + health-details fix

**Branch:** `feature/04-multi-pet-health-food` (from `feature/07-…` @ `033f61f`; uncommitted).

- Audit: per-pet health (inside `#petInfoForm`) and per-pet food are already live; the
  standalone health step is not rendered, so draft `04b` is obsolete. Details in the
  plan's "Current data flow" section.
- Fix: `pets.health_conditions` stored `"1"` instead of the "Which?" text. New
  `CheckInPetService::healthConditionsFrom()`; transformer + `pet-section` handle legacy rows;
  warnings alone no longer make the edit form say "Yes".
- Tests: `MultiPetHealthFoodTest` (4, red→green). Suite **156 passed / 4 failed** (known-red).
- Not done: browser QA, removal of the dead health-info views.

---

## Session 2026-11-06 (d) — Signed check-ins: staff-only delete; drop-in ignores cancelled

**Branch:** `feature/07-printnode-base64-printing` (uncommitted, on top of (c)).

**Requests:** (1) a signed check-in may only be deleted by pet staff or above;
(2) cancelled check-ins must not appear in drop-in.

### What changed

- `User::isPetStaff()` (`PET_STAFF`/`SUPER_ADMIN`, case-insensitive) — `PetStaffOnly`
  now uses it, so "staff or above" has one definition. `ADMIN` (monitoring) is not included.
- `CheckIn::signatures()`, `isSigned()` (uses `withExists('signatures')` when loaded),
  `canBeDeletedBy(?User)`. Drop-in writes a signature on every row of the booking, so
  "signed" is per row.
- `deleteCheckIn` / `deleteBooking` (all or nothing): a non-staff delete of a signed row →
  `403 {message}` for JSON, redirect with `error` otherwise. The view hides those buttons
  ("🔒 Signed — only pet staff can delete") and the JS alert now shows the server's message.
- Prune moved from `api.php` to **web** `POST /check-in/booking/prune`
  (`check-in.booking.prune`) — the api group is stateless and could never see the staff
  session. Signed rows are kept unless staff is editing; reported as
  `kept_signed_check_in_ids`, and `SubmissionManager` alerts the user.
- Drop-in: `bookingSiblings()` now uses `open()` (anchor still always included);
  `showDropConfirmation` and `DropInController::checkUser` pick the anchor with `open()`;
  `CheckInApiController::checkUser`'s `hasCheckIn` uses `open()`. That last one is also the
  `/check-in` phone-entry check — an owner whose only check-in was cancelled is now treated
  as having none there too.

### Verification

- New tests: 3 in `DropInFlowTest` (cancelled pet not on the page / not the anchor; only
  cancelled → no pad and `hasCheckIn: false`; signing skips a cancelled row), 5 in
  `ViewCheckInBookingTest` (client/guest 403 on a signed pet and on a booking with one;
  PET_STAFF and SUPER_ADMIN can; prune keeps signed unless staff; view hides the buttons).
  8 red before, green after.
- Full suite **152 passed / 4 failed** (same 4 known-red). Pint clean on touched model /
  test / middleware files (Pint also fixed one `! ` spacing nit in `PetStaffOnly.php`).
- `npm run build` OK; headless Chrome: edit → remove a pet → submit still prunes through the
  new web route (CSRF + session OK). Throwaway owner `0999000111` deleted afterwards.

### Left alone (noted, not fixed)

- `signatures.check_in_id` is still `cascadeOnDelete`: when staff deletes a signed
  check-in the signature rows go with it (the PNG stays on disk). Keeping them would need
  a migration (`nullOnDelete`) — product decision.
- Unsigned deletes are still allowed for anyone with the link (client self-service).

### Left for a human

- Decide whether `ADMIN` should also count as "pet staff or above".
- Decide on the signature cascade above.

---

## Session 2026-11-06 (c) — One check-in per booking on `/view-check-in`

**Branch:** `feature/07-printnode-base64-printing` (uncommitted, on top of (b); no new branch).

**Report:** `/view-check-in?phone=…` showed one card per pet (#0031 Leouch, #0032
Mauro), each with its own Edit/Delete and the shared items repeated. The client expects
ONE check-in holding every pet they brought.

### What changed (no schema change — still one `check_ins` row per pet)

- `CheckIn::CLOSED_STATUSES`, `scopeOpen()` (`check_out IS NULL` + status not
  CHECKED_OUT/CANCELLED) and `scopeOpenBookingOf($userId)`. `CheckInService` now uses
  them instead of its private copy.
- `viewCheckIn`: one card for the booking — header (first row's id, all pet names, Edit,
  Delete), one section per pet (`components/view-check-in/pet-section.blade.php`, Remove
  shown when >1 pet), inventory once (de-duplicated; step 5 copies it onto every row).
  Cancelled rows no longer show (they did before).
- `editCheckIn`: prefills the wizard with the **whole booking**
  (`CheckInTransformer::transformBookingForWizard()` = `transformCheckInsToCookieFormat()`
  + `grooming.pets` indexes — without it `SubmissionManager` grooms every pet);
  `editing_check_in_id` = the booking's first id. Kept out of the shared method because
  `pdf-for-print.blade.php` prints every truthy grooming key.
- Pet removed in the wizard while editing → deleted on save (user's choice):
  `SubmissionManager` collects the saved pet ids and calls new
  `POST /api/checkin/booking/prune` (`pet_ids` min:1) → `CheckInService::pruneBooking()`.
  Non-critical like the session update.
- New `DELETE /delete-booking/{id}` (whole booking); `deleteCheckIn` (one pet) now goes
  through `CheckInService::deleteCheckIn()` (transaction).

### Verification

- `tests/Feature/ViewCheckInBookingTest.php` (6 tests, through the routes): 5 red before,
  all green after (the per-pet delete one is a regression guard).
- Full suite **144 passed / 4 failed** — the same 4 known-red.
- Pint clean on the new test, `CheckIn.php`, `CheckInTransformer.php`.
  `CheckInFormController.php` / `CheckInService.php` / `CheckInApiController.php` were already
  non-compliant at HEAD — not reformatted.
- `npm run build` OK. Headless Chrome (CDP, scratchpad script) against a throwaway owner
  `0999000111` in the dev DB (deleted afterwards): one card with 2 pets + item once; Edit
  loads both pets with `grooming.pets=[1]`; removing one in the draft + Submit → prune
  deleted its row, view shows one pet; Remove and Delete buttons work.

### Left alone (noted, not fixed)

- `/view-check-in` loads `form-processor.js` without the wizard DOM →
  `PopupManager.initializeFeedingMedicationPopup` throws `Cannot read properties of null`.
  Pre-existing (the script slot is unchanged from HEAD).
- `CheckIn::bookingSiblings()` (drop-in, signatures) still includes CANCELLED rows.
  *(Fixed in (d).)*
- `PetManager.removePetFromCheckin()` does not re-index `grooming.pets`, so removing a pet
  can shift grooming to the wrong pet. Pre-existing, also affects new check-ins.
- `signatures.check_in_id` is `cascadeOnDelete` — deleting a signed check-in (one pet or
  booking) deletes its signature rows, which are legal evidence. Pre-existing; the delete
  routes are also unauthenticated. *(Signed deletes are staff-only since (d); the cascade remains.)*

### Left for a human

- Browser QA on the tablet: a 2–3 pet booking → view → Edit → remove one pet → Submit;
  per-pet Remove; Delete check-in.
- Decide whether deleting a signed check-in should be blocked (see signatures above).

---

## Session 2026-11-06 (b) — Bug: "Cookie data too large, cannot save"

**Branch:** `feature/07-printnode-base64-printing` (uncommitted, on top of the edit-duplication fix below; no new branch created).

**Report:** adding items in the check-in form logged `Cookie data too large, cannot save.
Size limit exceeded.` (`CoreDataManager.js:84`) and the change was dropped.

### Root cause

`CookieManager.canSetCookie()` capped `pl_checkin_data` at 4096 chars **after**
`encodeURIComponent` (JSON punctuation ×3 → ~2–2.5 KB real JSON). Edit mode stores a full
`editingMode.originalData` copy in the same cookie, doubling it. The server never reads
this cookie (no `$request->cookie` in `app/`), yet it was uploaded on every request.

### Fix (option chosen with the user: localStorage, 7-day expiry — Plan 05 item 4)

- New `resources/js/cookies-and-form/StorageManager.js`: localStorage with an envelope
  `{v, expiresAt, data}`; expired/corrupt entries are removed and read as `null`; falls
  back to `CookieManager` if localStorage is unavailable.
- `CoreDataManager` reads/writes through it; 4 KB pre-check removed; soft
  `FORM_CONFIG.STORAGE_WARN_SIZE` warning instead of `COOKIE_SIZE_LIMIT`.
  `migrateLegacyCookie()` moves an existing cookie draft into localStorage and deletes the
  cookie; `clearCheckinData()` removes both.
- `UtilitiesManager.getCookieSize()` / `debugCheckinData()` report the stored size.
- Reactivity untouched (it already reads via `CoreDataManager.getCheckinData()`); init
  order in `form-processor.js` untouched.
- Docs: `AGENTS.md` (§1, §5, §6, §8), `docs/DATA_FLOW.md`, Plan 05 item 4.

### Verification

- `npm run build` OK (the dynamic-import warnings are pre-existing).
- Node sanity script with a fake localStorage/cookie jar: migration, a 7.3 KB-encoded
  8-pet payload saved and read back, expiry, corrupt entry, clear — all pass.
- PHP suite: **136 passed / 4 failed** — same 4 known-red, no new failures (JS-only change).
- **Not verified in a real browser** (no browser available this session).

### Follow-up bug: reload wiped feeding added while editing

**Report:** after adding food in an edit, reloading showed an empty feeding step.
**Cause (pre-existing, not from the localStorage move):** `CheckInFormController::editCheckIn`
puts `checkin_data` in the Laravel session and nothing ever removes it, so
`Process.blade.php` re-emits it on **every** load and `form-processor.js` re-merged it
each time. `deepMerge` replaces arrays → `pets` came back from the DB without the new
feeding. The merge also wrote via `CoreDataManager` (no reactivity trigger), so the
screen and the stored draft disagreed.
**Fix:** `form-processor.js` stores a `sessionSeed` (djb2 fingerprint of the session
payload) in the draft and skips the merge when it matches; after a real merge it writes
the seed through `FormDataManager.updateCheckinData()`, which re-renders the UI.
**Verified** in headless Chrome over CDP against the dev DB: edit #28 → add item → two
reloads keep it in storage and on screen; then edit #29 → new payload merges (5 foods
shown); no console errors.
**Server side, same session (user asked):** `editCheckIn` now `flash()`es
`wizard.prefill` + `wizard.editing_check_in_id` (one request — the redirect), and
`Process.blade.php` reads only those. The persistent `checkin_data` / `editing_mode` /
`editing_check_in_id` are no longer read by the wizard, so reloads and the drop-in
flow's `checkin_data` (`DropInController` lines ~59/134) can't leak in. Editing mode
survives reloads through the draft's `editingMode`. Test:
`tests/Feature/WizardPrefillSessionTest.php` (2 tests, red before / green after).

### Follow-up bug 2: feeding empty after reload "sometimes"

**Report:** add pet + food + items, reload → feeding step empty; reload again → fine.
**Cause (pre-existing):** `UIManager.updateUIFromCookieData` only renders the step in
`?step=`. Reloading on Inventory (step 4) and pressing Previous — or reloading on step 2
and pressing Next — entered the feeding step without anything rendering its lists. The
second reload happened *on* step 3, so it "worked". Reproduced in headless Chrome.
**Fix:** `NavigationManager.updateTabbarForStep()` (called by `tabbar.js` on every step
change) re-renders the feeding and inventory steps on entry, like it already did for the
final summary.
**Verified (headless Chrome, edit #29):** reload at 4 → Previous, reload at 3, reload at
2 → Next all show the 5 DB foods + the added one; storage keeps it; no console errors.
Full suite **138 passed / 4 failed** (same 4 known-red). Pint: new test clean;
`CheckInFormController.php` already failed Pint at HEAD — not reformatted.

### Left alone (noted, not fixed)

- `updateCheckinData()` calls async `createInitialCheckin()` without `await` (the Promise
  is always truthy). Harmless today because the write is synchronous.
- `SubmissionManager` still sets small cookies `user.id`, `pet.info.petid`, `dbCheckInId`.
- Lots of docs/comments still say "cookie" for the localStorage entry; AGENTS.md §6 says so.

### Left for a human

- Browser QA: 4–5 pets with feeding/medication + 10+ inventory items on `/new-form`;
  reload at each step; submit; `/edit-check-in/{id}` with `hasDataChanged()` /
  `resetToOriginal()`; DevTools → Local Storage shows `pl_checkin_data`, Cookies no longer do.
- Tablets in production need a fresh `npm run build` deployed, otherwise they keep the old bundle.

---

## Session 2026-11-06 — Bug: editing a check-in duplicated its pets

**Branch:** `feature/07-printnode-base64-printing` (fix sits uncommitted on top of it).

**Report:** edit a 1-pet check-in, add a second pet, save → the owner ended up with
**3** check-ins (and 3 pets), not 2.

### Root cause (three compounding defects)

1. `CheckInTransformer::transformCheckInToCookieFormat()` never put the pet's DB id in
   the cookie, so step 2 (`processPetInfo`) saw no `petId` and **created a new pet**.
2. Step 3 (`submitPetHealth`) **always** `CheckIn::create()`d a "temporary" row. Step 4
   then looked up the pet's open row and returned the oldest — so even with a `petId`,
   an edit would have left an orphan row (with the foods/medicines on it).
3. Steps 3 and 5 **appended** foods, medicines and items every save; extra services used
   `syncWithoutDetaching`, so unticking one while editing never removed it.

Result: original row untouched + a copy of the edited pet + the added pet = 3.

### Fix

- Transformer emits `info.petId` (same key `FastCheckinManager` already sends).
- `CheckInService::findActiveCheckIn()` / `findOrCreateActiveCheckIn()` — steps 3 and 4
  now resolve the **same** row. "Active" = `check_out IS NULL` **and** status not
  `CHECKED_OUT`/`CANCELLED` (cancel leaves `check_out` null — previously a cancelled row
  could be revived by a new check-in).
- Step 3 wrapped in `DB::transaction`; foods/medicines/items are **replaced** per
  check-in; extra services use `sync()`. The payloads are full lists, never deltas.
- `tests/Feature/EditCheckInSubmissionTest.php` (4 tests) replays the step2→5 sequence;
  confirmed red against the old code, green with the fix.

### Verification

- Full suite: **136 passed / 4 failed** — the same 4 known-red tests, no new failures.
- Pint: the new test file is clean. The touched service/controller files were already
  non-Pint-compliant before this change; not reformatted, to keep the diff reviewable.
- **Not verified in a browser.** Nobody re-ran the real edit flow end-to-end in the UI.

### Left alone (noted, not fixed)

- Step 4 still overwrites `check_in = now()` and status → `CHECKED_IN` on an existing
  row, so editing changes the recorded arrival time and would revert a `PRINTED` /
  `DROPPED_IN` row. Pre-existing; needs a product decision.
- Step 3 stores `health_conditions = $healthData['unusualHealthBehavior']` (a boolean)
  instead of `healthBehaviors`. Pre-existing.
- The bad rows the bug already created in the dev DB were **not** cleaned up.

---

## Session 2026-11-06 — Docs: centralize agent docs under `ai/`, add `CLAUDE.md`

**Branch:** `feature/07-printnode-base64-printing` (docs only, no code touched)
**Status:** ✅ done. Nothing committed; moves are staged via `git mv`.

### What changed

- New **`ai/`** folder holds everything written for agents: `JOURNAL.md`, `plans/`
  (master plan + `active/` / `done/` / `archive/`), `specs/` (was `openspec.md` +
  `openspec/features/`), `implementation/` (was `implementation/` + root
  `view-check-in-plan.md`). Index and old→new path table: `ai/README.md`.
- `AIplans/` → `ai/plans/` (master) and `ai/plans/active/`; executed plans 01/03/07 →
  `ai/plans/done/`; the untracked legacy docs from `plans/` → `ai/plans/archive/`.
- `.kilo/plans/…stellar-engine.md` (a Kilo draft for per-pet `#healthInfoForm`) →
  `ai/plans/active/04b-health-form-per-pet-draft.md`. **Not executed** — `Pill.js` has
  no `HealthFormManager` import. It covers half of Plan 04.
- New root **`CLAUDE.md`**: imports `AGENTS.md` and adds the session start/finish
  checklists plus the traps distilled from this journal.
- `.gitignore`: `/plans/` → `/ai/plans/archive/`. This removes the old trap where
  archived plans had to be force-tracked inside an ignored folder; only the legacy
  archive stays local-only. `.dockerignore`: `openspec/` → `ai/`.
- Refreshed stale facts: `AGENTS.md` test baseline 62/4 → **132/4**; the master plan's
  Plan 07 row no longer claims the real PrintNode print is unverified.
- Living docs re-pointed (`AGENTS.md`, master plan, Plan 02, `README.md`,
  `ai/specs/openspec.md`). Journal entries and done plans keep their old paths on purpose.

### Left alone

- Human docs stay put: `README.md`, `docs/`, `DOCKER_README.md`, `DEPLOYMENT_LOG.md`,
  `CHECKIN_COOKIE_REFACTOR_README.md`.
- `README.md` still links to `ai/plans/archive/*`, which is gitignored — those links were
  already dead on GitHub before the move.
- If the `openspec` CLI is ever adopted, it expects an `openspec/` folder at the root.

---

## Session 2026-08-25 — Plan 07: Print by upload (`pdf_base64`), not by public URL

**Branch:** `feature/07-printnode-base64-printing`
**Plan:** `AIplans/07-printnode-base64-printing.md` → archived to `plans/`
**Status:** ✅ complete. 27 new tests; full suite **119 passed / 4 failed** — the same
4 pre-existing failures (92 + 27 = 119). ❗ One acceptance criterion open: no print has
gone through the **real** PrintNode API — the key is still not in hand.

### What this closed

Step 7 of Plan 03. `PrintNodeService` sent `contentType: pdf_uri`, so PrintNode's cloud
servers fetched the PDF from a URL built out of `APP_URL`. Three consequences, all now
gone: the printed summary had to sit on a **public** disk (owner name/phone/address, pet
health notes, and the client's signature, readable by anyone with the URL); printing was
impossible from localhost regardless of credentials; and production needed three
separate things true at once, each failing as an opaque PrintNode fetch error.

`sendPrintJob()` now takes **raw PDF bytes** and uploads them as `pdf_base64`.

### Facts worth keeping (from the PrintNode docs, not guessed)

- `content` for `pdf_base64` is **raw base64 with NO `data:` prefix**. Signature
  payloads in Plan 03 use the *prefixed* form — copying that shape here corrupts the
  document. There is a test asserting the prefix is absent.
- A successful `POST /printjobs` returns **HTTP 201 with the bare job id** (`623`), not
  a JSON object. `json_decode('623', true)` gives an int, so `$response['data']` is a
  **scalar** — anything doing `$response['data']['id']` is wrong.
- Body cap is **50MB** (~37.5MB of document after base64 overhead). A check-in summary
  is ~40KB — about 0.1% of the limit. An earlier draft of the plan called for an
  elaborate size guard; with the real number in hand it is a one-line sanity check.

### The bug the first test pass missed

`readyToPrint`'s **failure** branch still returned `'pdfUri' => $pdfUri` after the
success path was rewritten — a variable that no longer existed. Any print failure would
have raised `Undefined variable $pdfUri`, turning a clean "printer rejected the job"
message into a 500. The tests covered `sendPrintJob()` failing *at the service level*
but never a print failure *through the controller*. Fixed, and
`a_printer_failure_is_reported_without_crashing` now covers it.
**Lesson: test the failure branch through the same entry point the user hits.**

### Design change against the plan

**`PrintNodeService` gained an injectable Guzzle client.** The plan said to assert the
payload against "a mocked Guzzle handler" without saying how — and the client was built
inline in the constructor, so there was no seam. Tests now pass a `Client` wrapping
`MockHandler` + `Middleware::history()`, which is what makes the payload assertions real
rather than a mock of our own service.

### What changed

| Area | File |
|---|---|
| Migration (destructive) | `2026_08_25_120000_replace_document_url_with_document_path_on_check_ins.php` |
| PDF | `PdfService` — private disk (`DISK = 'local'`), returns a **path**, adds `pdfBytes()`, uuid+`Y/m` sharding |
| Printer | `PrintNodeService` — `pdf_base64`, injectable client, `MAX_DOCUMENT_BYTES`; `getFullPdfUri()` deleted |
| Fake | `FakePrintNodeService` — takes bytes, logs size instead of a URL |
| Flows | `DropInController::readyToPrint`, `PetStaffDashboardController::reprint` |
| New route | `GET /petstaff/check-in/{checkIn}/document` → `PetStaffDashboardController::document` |
| UI | Dashboard: `@if` on `document_path`, plus a "View PDF" link |
| Tests | `tests/Feature/PrintingTest.php` (27) |
| Docs | `AGENTS.md` §6d + map, `docs/API_REFERENCE.md` |

### Destructive, on purpose

The app is not live (confirmed with the user), so **no backfill, no legacy fallback, no
phased rollout**: `document_url` was dropped outright and the 26 stale PDFs in
`storage/app/public/pdfs/` were deleted. `down()` restores the *column* but not the
*values* — the migration is structurally reversible, not data-reversible, and says so.
**If real check-ins ever exist before a similar change, this approach is wrong.**

### Verification

- **Payload:** `pdf_base64`; content decodes to bytes starting `%PDF-`; no `data:`
  prefix; no URL in the request at all.
- **Signature gate intact** — unsigned drop-in still 422s and generates no PDF.
- **Reuse** — a second print doesn't regenerate (asserted by file count on the fake
  disk, not by mock expectations).
- **Privacy** — `public` disk holds no PDF after a full drop-in; confirmed in the real
  dev app too (only Laravel's own `.gitignore` remains).
- **Real end-to-end** (dev DB, `PRINTNODE_FAKE=true`): check-in 26 →
  `pdfs/2026/08/a319aaca-….pdf`, **39,690 bytes** with the signature embedded.
- **Migration reversible** both ways, asserted at column level.

### Follow-up: real API key, and two reported problems debugged

**The real key works.** It was added to `.env` — but the container reads **`.env.docker`**
(mounted read-only over `/var/www/.env`), so the container still resolved an empty key
and `PRINTNODE_FAKE=true`. Copied across, fake disabled, restarted. `getPrinters()` then
listed 4 online printers, and a real job printed successfully (39,690B delivered,
state `done`). **`pdf_base64` printing from local Docker is confirmed working** — the
thing that was structurally impossible before Plan 07.

#### Reported problem 1: "the PDF only shows the signature" — **self-inflicted, now fixed**

The near-empty PDF stored on check-in 26 was generated by **my own verification call**,
which passed a stub payload `['id' => 26, 'pets' => []]`. The template was never broken:
rendered with real transformer data it produces **6 sections / 12,915 bytes of HTML**;
with that stub, **1 section / 5,402 bytes**. Because `readyToPrint` *reuses*
`document_path`, the junk document was then frozen in place and reprinted forever.

Two real fixes came out of it:

1. **The summary is now built SERVER-SIDE** (`DropInController::summaryData()`), from the
   check-in via `CheckInTransformer` — not from the browser's `info` payload. The
   document carries a client signature and is a legal record; a thin, stale or partial
   payload must not be able to produce a hollow-but-signed-looking document. The posted
   payload survives only as a fallback if the check-in can't be read.
2. **Emoji removed from `pdf-for-print.blade.php`** (12 of them). dompdf's default font
   has no emoji glyphs, so every one printed as `?` / `??` on the physical page —
   visible in the user's screenshot as "? Check-In Summary". A test now fails if any
   emoji reappears in that template.

Check-in 26's document was deleted and regenerated: **40,543 bytes, all 6 sections**.

#### Reported problem 2: "check-ins 27/28 have no PDF" — **working as designed**

Not a bug. **The check-in wizard never generates a PDF.** `SubmissionManager` finishes
step 5 and redirects to `/view-check-in`; `readyToPrint` is called *only* from the
drop-in confirmation page. Check-ins 27/28 also have **zero signature rows**, so the
Plan 03 gate would have refused them anyway. The print job the user saw succeed was
check-in 26's (39,690B matches exactly).

> ⚠️ **Genuine gap found while investigating, NOT fixed (out of scope).** A multi-pet
> booking creates one `check_ins` row per pet (27 and 28 are one booking), but
> `showDropConfirmation` loads a single check-in
> (`whereNull('check_out')->latest()->first()`) and `CheckInTransformer` emits
> `'pets' => [$petData] // Single pet per check-in`. So a 2-pet drop-in prints **one
> pet's summary** and attaches a document to **one row**. This is the same shape of
> problem Plan 02 solved for emails with a coalescing listener. **Product decision
> taken: one document listing every pet** — implemented, see below.

#### Follow-up: the drop-in flow tested end to end, and why no signature was stored

`tests/Feature/DropInFlowTest.php` (7 tests) now walks the flow staff actually use:
phone → confirmation page → sign → Print → signature stored → PDF rendered with
template **and** signature → bytes to the printer. The happy path was already correct;
three real bugs sat around it.

1. **The confirmation page could render with `data-check-in-id=""`.** This is the whole
   reason user 28 had no signature row. `showDropConfirmation` looks up
   `whereNull('check_out')->latest()->first()`; when every check-in is already checked
   out (or the phone is unknown) that returns null, and the page **still rendered a
   signature pad and a Print button**. The pad then posts `check_in_id: ''`, the
   endpoint 422s, and the client signs into the void with nothing on screen explaining
   it. Now the page renders an explicit "No active check-in" notice and **omits the pad
   and the button entirely**.
2. **Stale `session('checkin_data')` outranked the database.** The old code only hit the
   DB `if (empty($checkinData))`, so leftover wizard data — possibly with a different
   booking's id, or none — decided what got signed. The DB is now authoritative whenever
   the user has an active check-in; the session is a fallback only.
3. **`CheckInSummary.blade.php` read `$checkinData['date']` with a bare index**, which
   500s the whole page on an undefined-key warning as soon as the summary is rendered
   for an owner with no active check-in. Pre-existing; surfaced by fix 1. Now null-safe.

Also confirmed by direct measurement, using the real check-ins 27/28: with both active,
`showDropConfirmation` picked **27 only**, the summary contained **1 pet (Pulsiani)**, and
check-in 28 (Mauro) got **no signature and no document**. The multi-pet gap was therefore
not theoretical — it is exactly what the user hit.

#### Multi-pet bookings: one signature, one document, every pet

User chose (from three options) **one document listing every pet** — matching how Plan 02
already coalesces the confirmation email, and how staff describe the thing ("one check-in
with two pets").

| Piece | Change |
|---|---|
| `CheckIn::bookingSiblings()` | The booking = the owner's rows with `check_out IS NULL`, plus this row, ordered by id. A collected pet is never dragged into a later booking. |
| `CheckIn::SUMMARY_RELATIONS` | The eager-load list, previously copy-pasted in three places. |
| `CheckInTransformer::transformCheckInsToCookieFormat()` | Merges a booking into one structure: all pets, inventory unioned, grooming merged. `id` stays the FIRST row's — the anchor the pad and print endpoint address the booking by. |
| `SignatureController::store` | One signing event writes a row per covered check-in, all referencing the **same image file** — literally what happened. Only for `context = 'drop-in'`; a `check-in` signature stays scoped to its own row. Response gained `checkInIds`. |
| `DropInController::readyToPrint` | `bookingSiblings()->update(['document_path' => …])` — one PDF, recorded on every row, so either dashboard entry can re-print or view it. |

**Verified against the real data** (27 = Pulsiani, 28 = Mauro, both re-activated): the page
renders **one** pad anchored to 27 and names both pets; signing returns
`checkInIds: [27, 28]` with **one** image file; printing returns 200 and both rows carry
the **same** `document_path`.

`tests/Feature/DropInFlowTest.php` is now 11 tests. Full suite **132 passed / 4 failed**
(the usual four).

> ⚠️ **Not changed:** the check-in wizard still never produces a PDF — only drop-in does.
> If a printed summary should exist at check-in time too, that is a separate decision.

### ❗ Left for a human

1. ~~The PrintNode API key.~~ **Done** — real printing verified end to end.
   ⚠️ Note: `.env.docker` now holds the live key. It is gitignored, so it will not be
   committed, but it is a real secret sitting in the working tree.
2. The dashboard's new **"View PDF" link was not clicked in a browser** (needs a staff
   login); the route is covered by feature tests for staff / guest / 404.
3. `APP_URL` **no longer affects printing at all** — but it still matters for email
   `asset()` links (Plan 02). Don't treat that as fixed by this work.
4. Nothing committed; changes sit on `feature/07-printnode-base64-printing`.

---

## Session 2026-08-24 (2) — Plan 03: Signature module for drop-in

**Branch:** `feature/03-signature-module` (off `vbeta.1`, which already carries alex's
merged form/pill refactor and the Plan 02 email work)
**Plan:** `AIplans/03-signature-module.md` → archived to `plans/`
**Status:** ✅ complete. 23 new tests green; full suite **85 passed / 4 failed** — the
same 4 pre-existing failures, no new ones (62 + 23 = 85).

### The design question the plan asked us to settle

Notion said "guardar firma en user table". We went with the plan's recommendation
instead: a dedicated **`signatures`** table. A signature is per-visit consent tied to a
specific T&C version, so a single `users.signature_url` column would be overwritten
every visit and destroy the legal audit trail — which is precisely what Plan 01's
append-only T&C versioning was built to support. Each row records who signed, which
visit, and `terms_and_conditions_id` for the exact text that was on screen.

**Who signs is not who is logged in.** The tablet is operated by staff (`/drop-in*` is
behind `pet.staff.only`), so `user_id` comes from `$checkIn->user_id`, never
`auth()->id()`. There is a test asserting this specifically — it is the easy thing to
get wrong, and it would silently attribute every client's consent to a staff member.

### Deviations from the plan (all deliberate)

1. **`POST /api/signatures` was impossible as specified.** The `api` middleware group
   in `Kernel.php` is stateless — `EnsureFrontendRequestsAreStateful` is commented out
   — so `pet.staff.only` would never see a staff session there. Both signature routes
   went into the existing `['auth','pet.staff.only']` group in `web.php` as
   `POST /signatures` and `GET /signatures/{signature}`.
2. **No separate "Accept" button.** The drop-in page already has one terminal action.
   The existing **Print button is disabled until the pad has strokes** and saves the
   signature as its first step; `savedSignatureId` stops a print retry from storing a
   duplicate.
3. **Staff-only authorization, not "owner or staff".** Clients have no login in this
   app — `CLIENT` users are created by staff and never authenticate — so an owner
   branch in a policy would have been dead code.
4. **The gate also rejects a request with no `check_in_id` at all**, not just one whose
   check-in is unsigned. Without an id there is nothing to attach consent to.

### Security decisions worth remembering

- **A `data:image/png;base64,` prefix proves nothing** — it is client-supplied and
  trivially placed in front of JPEG bytes. Validation checks the **decoded PNG magic
  number**, and caps the *encoded* length before decoding so a hostile payload is
  rejected without ever being allocated. Cap: 1 MB decoded. Tests cover
  JPEG-behind-a-PNG-label, a non-PNG mime, garbage base64 and oversize — each also
  asserting nothing reached the disk.
- **Signatures never touch the `public` disk.** They go to
  `storage/app/signatures/YYYY/MM/{uuid}.png` and are readable only through the
  authenticated show route. A test asserts the public disk stays empty after a store,
  because `PdfService` right next door *does* write to `public` — copying that pattern
  would have quietly published every client's signature.
- **Rows are append-only.** Re-signing inserts; nothing is updated or deleted.

### Traps hit this session

1. **signature_pad's default background is transparent.** dompdf renders a transparent
   PNG as black-on-black in the printed summary — the signature would have looked blank
   on every printout. The pad now draws on explicit white.
2. **dompdf cannot fetch `signatures.show`** (it is authenticated and dompdf has no
   session), so `pdf-for-print.blade.php` inlines the image via `Signature::dataUri()`
   rather than linking it.
3. **`./vendor/bin/pint app/` reformats the entire directory.** It modified 17 files
   this plan never touched; reverted with `git checkout --`. Only `DropInController`
   and `PdfService` keep the incidental reformatting, since this plan edited them
   anyway. **Point Pint at your files, not at `app/`.** (Pint also reports parse errors
   on `app/View/Components/forms.inventory.php` and `pop-ups.terms-conditions.php` —
   pre-existing files with dots in their names that are not valid PHP class files.
   Left alone.)
4. **`readyToPrint` built its services with `new`**, so the gate test would have hit
   the real PrintNode API. Changed to `app(PdfService::class)` /
   `app(PrintNodeService::class)` — same behaviour, now mockable.
5. **The `Drop-in-confirmation` inline script runs before `app.js` finishes loading**
   (app.js is a deferred module). Used the same `setTimeout` retry the drop-in page
   already uses for `window.CheckInHandler`.
6. **Canvas devicePixelRatio.** The bitmap must be rescaled on every resize or strokes
   land offset from the pen. The naive fix clears the canvas — which would erase a
   half-drawn signature when a tablet rotates — so `resize()` round-trips the strokes
   through `toData()` / `fromData()`.

### What was built

| Area | File |
|---|---|
| Migration | `database/migrations/2026_08_24_140000_create_signatures_table.php` |
| Model | `app/Models/Signature.php` (`url()`, `dataUri()`, `forDropIn()` scope) |
| Controller | `app/Http/Controllers/SignatureController.php` |
| Routes | `routes/web.php` — `signatures.store`, `signatures.show` (staff group) |
| Gate | `DropInController::readyToPrint` — `422 {requiresSignature:true}` |
| JS | `resources/js/components/SignaturePad.js` (`window.SignatureCapture`), imported from `app.js` |
| Blade | `resources/views/components/signature-pad.blade.php` |
| Wiring | `resources/views/Drop-in-confirmation.blade.php` |
| PDF | `resources/views/pdf-for-print.blade.php` + `PdfService::signatureFor()` |
| Tests | `tests/Feature/SignatureTest.php` — 23 tests |
| Docs | `docs/API_REFERENCE.md` (signatures + readyToPrint), `AGENTS.md` §6c + map |

`npm install signature_pad` → v5.1.4, in `dependencies`. Bundle rebuilt and verified to
contain it. (`npm audit` reports 13 pre-existing vulnerabilities in the dependency tree
— not introduced by this package; left alone.)

### Verification performed

- **23 SignatureTest cases green**, covering the schema, owner-vs-staff attribution,
  the four rejected-payload shapes, both authorization directions on both routes, the
  drop-in gate in all three states, and the PDF embed.
- **Full suite 85 passed / 4 failed** — identical pre-existing failures.
- **Migration reversible:** migrate → rollback → re-migrate, all clean on the dev DB.
- **Page wiring covered by test, not by eyeball:** `/drop-in/confirmation` renders the
  canvas, the correct `data-check-in-id`, the store URL, and a print button reading
  "Sign to Print Check-in".
- **`npm run build` succeeds**; `signature_pad` present in `public/build/assets/app-*.js`.
- Dev DB survived the suite (the `phpunit.xml` pin from the previous session holds).

### Follow-up in the same session: the pad was exercised for real, and printing

The user drew a signature in the browser and hit Print. **The signature module worked**
— row 1 stored against check-in 26, owner 27, T&C v1, PNG on the private disk — but the
click returned `Unable to create a directory at /var/www/public/storage`. Two separate
problems came out of that, neither caused by Plan 03:

1. **`public/storage` was a dangling symlink** pointing at
   `/mnt/host/c/DockerWorkspace/...`, a path from an older Docker mount layout.
   `PdfService` writes to the `public` disk, so *every* drop-in print was already
   broken. `docker-entrypoint.sh` had a repair step whose guard was
   `[ ! -L public/storage ]` — **`-L` only asks "is this a symlink?", and a dangling
   symlink still is one**, so the repair never fired. Now tested with `-e`/`-d`, which
   follow the link, plus an `rm -f` (storage:link cannot overwrite an existing path).
   Verified by re-breaking the link exactly as found: old guard skipped, new guard
   repaired.

2. **PrintNode can never work from localhost.** `sendPrintJob()` uses
   `contentType: pdf_uri` — PrintNode's *cloud servers* fetch the PDF from a URL built
   from `APP_URL`. A local URL is unreachable to them, so this is structural, not a
   credentials problem. Added `PRINTNODE_FAKE=true` → `FakePrintNodeService`, bound in
   `AppServiceProvider::bindPrinter()`. It logs at **warning** level and returns the
   real response shape with `fake: true`. Opt-in and **ignored in production**, because
   auto-faking a missing key would let production claim success forever while nothing
   printed. `PetStaffDashboardController::reprint` moved from `new` to `app()` so
   re-prints are covered too. 7 tests in `tests/Feature/FakePrinterTest.php`.

   The full production checklist — and an **unresolved privacy question** (making PDFs
   publicly fetchable exposes owner name/phone/address, health notes and the embedded
   signature behind an unguessable URL; `pdf_base64` would avoid it entirely) — is
   written up as **Step 7 in `plans/03-signature-module.md`**.

   That step was then scoped into its own plan, **`AIplans/07-printnode-base64-printing.md`**
   (added to the master plan as Phase 7). Scoping it surfaced a latent bug worth
   knowing about even before the plan runs: **`check_ins.document_url` stores an
   absolute URL built from `APP_URL`** (`http://localhost:8080/storage/pdfs/...`), and
   `reprint` feeds it straight back to PrintNode — so **every existing Re-Print row
   breaks the moment the app changes domain**. Also confirmed while scoping: only two
   code paths print (drop-in + re-print), nothing in the frontend consumes the PDF URL,
   and the dashboard uses `document_url` only as a boolean for the Re-Print button —
   which is what makes moving PDFs to private storage low-risk.

Suite after this work: **92 passed / 4 failed** (85 + 7), same pre-existing failures.

**Verified end-to-end with the fake:** `readyToPrint` for check-in 26 returned `200`
with a `fake-…` job id, and the PDF embed is real — the same check-in renders at
**36,111 bytes with 2 image XObjects** signed vs **1,882 bytes** when the signature file
is missing (the `dataUri()` null-guard degrades instead of erroring).

### ❗ Left for a human

1. ~~Nobody has drawn on the pad.~~ **Done in-session** — a real signature was drawn,
   stored and embedded in the PDF. Touch input on a tablet is still unexercised (this
   was a desktop browser), as is the devicePixelRatio path on a retina screen.
2. **Decide whether existing unsigned check-ins matter.** The gate is retroactive: any
   check-in created before this change has no signature, so its drop-in will be refused
   until someone signs. Fine for a beta with test data; confirm before production.
3. **`storage/app/signatures/` must be writable and backed up** on Hostinger — it is
   legal evidence, it is *not* in the database, and it is not in git.
3b. **Printing in production is still unfinished** — the PrintNode **API key is not in
   hand** (account credentials are). See Step 7 of `plans/03-signature-module.md` for
   the checklist and the privacy decision that should be made before going live.
4. Nothing committed; changes sit on `feature/03-signature-module`.
5. Notion card for Phase 4 still needs a human.
6. Still open from the previous session: the Hostinger mail send, and **`.env.v0` is
   still staged with a live `PRINTNODE_API_KEY`** — `git rm --cached .env.v0` before
   any commit.

---

## Session 2026-08-24 — Plan 02 (cont.): Hostinger SMTP + Docker/queue infrastructure

**Branch:** `vbeta.1`
**Plan:** `AIplans/02-transactional-emails.md` (steps 4–5: queue config + production SMTP)
**Status:** infrastructure complete and verified against mailpit. ❗ Still no send
through Hostinger — the mailbox password was not available this session.

### Decision that reshaped the plan: production is Hostinger SHARED HOSTING

Confirmed with the user. This invalidates the plan's queue design:

| Plan assumed | Reality on shared hosting |
|---|---|
| `QUEUE_CONNECTION=redis` in prod | **No Redis.** Must be `database`. |
| A supervisor/Docker worker daemon | **No long-lived processes.** Must be a per-minute cron. |

Local Docker still uses Redis + a worker container; only production differs.

### Production-breaking bugs found (would have meant ZERO emails in prod)

1. **The `jobs` table did not exist.** Only `create_failed_jobs_table` was ever
   migrated, yet `.env.production` already said `QUEUE_CONNECTION=database`. Every
   queued email would have died with `Base table or view not found: 'jobs'`.
   Added `2026_08_24_100000_create_jobs_table.php` (rollback verified both ways).
2. **`.env.production` was a Laravel 11 env file in a Laravel 10 app.** It used
   `MAIL_SCHEME`, `CACHE_STORE`, `BROADCAST_CONNECTION` — all silently ignored here.
   It also had `MAIL_MAILER=log` (mail written to disk, delivered to nobody),
   `APP_ENV=local` and `APP_DEBUG=true` in production (a stack trace would render
   the live DB credentials in the browser). Rewritten for Laravel 10 + Hostinger.
3. **The queue container could never survive.** `docker-compose.yml` paired
   `restart: no` with `--max-time=3600`. That flag makes the worker exit *on
   purpose* every hour; with no restart policy the first clean exit ends mail
   delivery permanently. Found it already dead (`Exited (137)`). Now
   `restart: unless-stopped`.

### The trap that cost the most time: `artisan serve` discards your environment

Laravel 10's `ServeCommand::$passthroughVariables` whitelists ~13 variables
(`APP_ENV`, `PATH`, `XDEBUG_*`, …) and **drops everything else** before spawning the
HTTP server. So `APP_KEY`, `DB_*`, `MAIL_*` set under `environment:` in
`docker-compose.yml` reach the CLI and the queue worker but **never a web request**.

The old compose was quietly relying on the `.env` baked into the image; its
`environment:` block was decorative for HTTP. Had Hostinger credentials been put
there, the worker would have sent mail and the web app would not — the worst kind
of split-brain bug to debug.

**Fix:** one source of truth. `.env.docker` is now mounted read-only over
`/var/www/.env`, and **no** `APP_/DB_/MAIL_` variables are exported from compose.
Verified `app` and `queue` resolve identical mail config.

### ⚠️ I wiped the development database — read this before running tests

`php artisan test` inside the container **truncated the dev `petslodge` database.**
`.env.testing` (created last session, gitignored) no longer exists, `phpunit.xml`
named no database, so `RefreshDatabase` ran against the live dev DB. The previous
session's journal warned about exactly this; I ran the suite without checking.

Lost: ~3 dev users, their pets and all existing check-in rows. Recovered by
re-seeding (lookup tables, statuses, terms and admin users are all back); the
ad-hoc check-in test data is gone and must be re-created by hand through the form.
**No production data was involved.**

**Root cause fixed so it cannot recur** — `phpunit.xml` now pins
`<env name="DB_DATABASE" value="petslodge_testing" force="true"/>`, and the
`petslodge_testing` database was created. `force="true"` is essential *and was not
sufficient on its own*: a real environment variable arrives via `$_SERVER`, which
Laravel's env repository reads before PHPUnit's override, so compose's
`DB_DATABASE=petslodge` still won. Removing the DB_* exports from compose (see
above) is what actually made the override stick. Verified: dev DB now survives a
full suite run, and `petslodge_testing` holds the 21 tables.

### What was built

| Area | File |
|---|---|
| Queue table for prod | `database/migrations/2026_08_24_100000_create_jobs_table.php` |
| Diagnostics | `app/Console/Commands/MailTest.php` — `php artisan mail:test` |
| Compose | `docker-compose.yml` — one-source-of-truth env, restart policies, bind mount, hot entrypoint |
| Entrypoint | `docker-entrypoint.sh` — `SKIP_MIGRATIONS` guard |
| Test isolation | `phpunit.xml` — pinned test database |
| Env | `.env`, `.env.docker`, `.env.example`, `.env.production` — documented MAIL_*/LODGE_* blocks |
| Docs | `docs/DEPLOYMENT_GUIDE.md` §§1,3,4,5 rewritten for shared hosting |

`php artisan mail:test [address] [--template=confirmation|drop-in|drop-out]` prints
the *effective* config (not what `.env` claims — those differ whenever config is
cached), warns about the specific Hostinger mistakes (port/encryption mismatch,
`MAIL_FROM_ADDRESS` ≠ `MAIL_USERNAME`, empty password, localhost `APP_URL`), and
sends **synchronously** so SMTP errors surface instead of being swallowed by the
app's deliberate try/catch. Note `PendingMail::sendNow()` does not exist in
Laravel 10 — the immediate path is `$mailable->to(...)->send(app(Mailer::class))`.

### Other fixes made along the way

- **Resolved the `routes/web.php` merge conflict** (`UU`, left over from a stash).
  It was a hard blocker — conflict markers are a PHP parse error. The stashed side
  redirected `/pet-staff` → `/pet-staff/dashboard`, a URL that does not exist (the
  real prefix is `/petstaff`, no hyphen — route *names* keep the hyphen). Resolved
  so both spellings land on `/petstaff/dashboard`; verified 302 for each.
- **Migration race between containers.** `app` and `queue` share an entrypoint and
  start together, so both ran `migrate` simultaneously and the loser died on
  "table already exists". Added `SKIP_MIGRATIONS=true` for the queue container.
- **Bind mount added** (`.:/var/www`). Code was previously baked into the image, so
  every template tweak needed a full rebuild. The entrypoint is now run from the
  mount too (`entrypoint: ["sh", "/var/www/docker-entrypoint.sh"]`) so edits to it
  apply on `restart`. `.env.docker` needed its empty `APP_KEY` filled — the bind
  mount shadows the image's generated one, which 500s every request.

### Verification performed

- **Full suite: 62 passed / 4 failed** — identical to the documented baseline, the
  same 4 pre-existing failures, no new ones.
- **Queued path end-to-end:** dispatched a real `PetDroppedIn`; worker log shows
  `SendDropInNotification RUNNING → DONE` then `DropInMail RUNNING → DONE`, and the
  message landed in mailpit — correct subject, recipient, and `no-reply@petlodge.fun`
  sender. Re-verified *after* the config refactor.
- **All 3 templates** sent via `mail:test --template=…`; confirmation body checked
  for pet name, check-in ID, date and footer. Blank `LODGE_*` fields are correctly
  omitted rather than rendered empty.
- **Migration reversible:** rollback dropped `jobs`, re-migrate recreated it.
- Endpoints after the routes fix: `/check-in` 200, `/new-form` 200,
  `/pet-staff` and `/petstaff` both 302 → `/petstaff/dashboard`.

### ❗ Left for a human

1. **The Hostinger send has still never happened.** Put the mailbox password into
   `MAIL_PASSWORD` in the server's `.env` (`.env.production` is otherwise complete)
   and run `php artisan mail:test you@petlodge.fun`.
2. **Create the `no-reply@petlodge.fun` mailbox** in hPanel if it does not exist.
3. **Add the cron job** — the exact line is in `docs/DEPLOYMENT_GUIDE.md` §3.
   Confirm the PHP binary path first (`ls /usr/bin/php*`); Hostinger sometimes
   needs a versioned path.
4. **Run `php artisan migrate --force` on production** to create `jobs`.
5. **Verify SPF/DKIM** for petlodge.fun (`dig` commands in §1) or Gmail spam-files it.
6. **`LODGE_ADDRESS` / `LODGE_PHONE` / `LODGE_EMAIL` are still empty.** Emails ship
   with a name-only footer until filled. Nothing invented was put in them.
7. **Security: `.env.v0` is staged for commit and contains a live
   `PRINTNODE_API_KEY` and an `APP_KEY`.** It was added to `.gitignore` during this
   session, but that does not untrack an already-staged file. Unstage it
   (`git rm --cached .env.v0`) before committing, or the key lands in history.
8. Nothing was committed. Plan 02 is **not** archived to `plans/` — it stays in
   `AIplans/` until a real Hostinger message is delivered.

---

## Session 2026-08-04 (2) — Plan 02: Transactional emails (check-in / drop-in / drop-out)

**Branch:** `feature/02-transactional-emails` (branched off `feature/01-terms-dashboard`,
**not** `develop` — Plan 01 is still unmerged and its `UserFactory` fix is required by
these tests).
**Plan:** `AIplans/02-transactional-emails.md`
**Status:** ✅ code complete, tests green, verified end-to-end over real SMTP.
❗ **One item open:** no email has been sent through *Hostinger* yet — credentials
were not provided before the session ended. See "Not verified" below.

### The finding that changed the plan

The plan said to hang the confirmation email off `CheckInApiController::submitCheckIn`
(`/api/checkin/submit`). **That endpoint is dead code.** It calls
`CheckInService::submitCheckIn()`, a method that **does not exist** on the service —
every call throws `BadMethodCallException`, is swallowed by the controller's try/catch,
and returns 500.

> This also **corrects the previous session's journal entry**, which guessed the two
> red `CheckInSubmissionTest` cases were failing due to unseeded lookup tables. They
> aren't — it's the missing method. Verified in `storage/logs/laravel.log`:
> `Call to undefined method App\Services\CheckInService::submitCheckIn()`.
> Real fix belongs to Plan 05; left alone here (scope).

The **live** submission path is `SubmissionManager.submitSequentialCheckIn()` →
step1…step5. So the confirmation fires at the **end of step 5** (`submitExtraInfo`).

### The multi-pet problem (and the agreed solution)

Steps 2–5 run **inside a per-pet loop**. A 3-pet booking therefore creates 3 `check_ins`
rows and would fire 3 confirmation emails — contradicting the plan's "exactly once".

Decision (confirmed with the user): **one email per submission, listing every pet.**

Implementation — a coalescing queued listener:
1. New column `check_ins.confirmation_sent_at` (nullable timestamp).
2. `SendCheckInConfirmation` runs on a **120-second delay** (`withDelay()`), by which
   point every pet's row exists.
3. It claims each un-announced check-in for that owner **row by row** with a
   conditional `UPDATE ... WHERE confirmation_sent_at IS NULL`, so under concurrency
   each row lands in exactly one email.
4. Sibling jobs find nothing to claim and exit silently.
5. A 30-minute window stops it sweeping up an unrelated older booking whose email failed.

`CheckInConfirmationMail` therefore takes a **`Collection` of check-ins**, not one.

### What was built

| Area | Files |
|---|---|
| Events | `app/Events/CheckInCompleted.php`, `PetDroppedIn.php`, `PetDroppedOut.php` |
| Listeners (all `ShouldQueue`, tries=3, backoff=30) | `app/Listeners/SendCheckInConfirmation.php`, `SendDropInNotification.php`, `SendDropOutNotification.php` |
| Mailables (all `ShouldQueue`) | `app/Mail/CheckInConfirmationMail.php`, `DropInMail.php`, `DropOutMail.php` |
| Templates | `resources/views/emails/layouts/base.blade.php` + `check-in-confirmation`, `drop-in`, `drop-out` |
| Migration | `2026_08_04_120000_add_confirmation_sent_at_to_check_ins_table.php` |
| Config | `config/lodge.php` (footer contact details) |
| Wiring | `EventServiceProvider` map; dispatches in `CheckInApiController::submitExtraInfo` and `PetStaffDashboardController::dropped_in` / `checkout` |
| Infra | `docker-compose.yml`: new `queue` **and** `mailpit` services |

Every dispatch is wrapped in try/catch + `Log::warning` — a dead SMTP server can never
500 a check-in or a checkout. Listeners skip (and log) owners with missing/malformed
email rather than erroring.

### Traps worth remembering

1. **`docker-compose.yml` had no mailpit service** even though `.env` pointed
   `MAIL_HOST=mailpit`. Local mail could never have worked. Added it (UI :8025).
2. **There was no queue worker.** `QUEUE_CONNECTION=redis` was already set on the `app`
   service, so queued mail would have silently piled up in Redis forever. Added a
   `queue` service — **without it, no email is ever delivered.**
3. **No booking date range exists in the DB.** `check_ins.check_in` is the *creation*
   timestamp and `check_out` is only set at pickup — there is no stored departure date.
   The confirmation email therefore shows "Checked in: <date>", **not** a date range.
   If a real arrival/departure range is wanted, that's a schema change (future plan).
4. **`dropped_in()` sets `check_out = now()`** — same as `checkout()`. That looks wrong
   (a pet *arriving* shouldn't get a check-out time) but it is pre-existing behaviour;
   left alone deliberately. Candidate for Plan 05.
5. **No lodge contact details exist anywhere in the codebase.** Rather than invent an
   address/phone, `config/lodge.php` reads them from `.env` and the footer **omits any
   blank line**, so nothing fake can reach a client. The user must fill `LODGE_*` in.
6. Pint rewrites `new Foo()` → `new Foo` and `'a' . 'b'` → `'a'.'b'`; it touched
   pre-existing lines in `PetStaffDashboardController::reprint`. Expected, not a bug.

### Verification performed

- **Tests:** `--filter=TransactionalEmailTest` → **20 passed**. Full suite →
  **62 passed / 4 failed** — the same 4 pre-existing failures, **no new ones**
  (baseline was 42 passed / 4 failed; 42 + 20 = 62).
- **Migration reversible:** `migrate:rollback --step=1 --env=testing` then re-migrate,
  both clean.
- **Real SMTP end-to-end** (not just `Mail::fake`): ran mailpit in Docker, dispatched
  the real events against the testing DB with a genuine SMTP transport.
  A **3-pet booking + drop-in + drop-out produced exactly 3 messages** —
  `Booking confirmed for Luna, Rocky & Milo`, `Luna has arrived safely`,
  `Thank you for visiting — Luna`. Confirmation body contained all 3 pets, the
  grooming appointment day, and the footer address/phone. `confirmation_sent_at`
  left 0 rows unannounced.
- **Rendered previews** (open in a browser) in this session's scratchpad:
  `confirmation-single.html`, `confirmation-multi.html`, `drop-in.html`, `drop-out.html`.

### Not verified / left for a human

- ❗ **No mail has gone through Hostinger.** Needs a real mailbox + password in the
  production `.env`, then the send test in
  `docs/DEPLOYMENT_GUIDE.md → Transactional Email & Queue Setup §4`.
  Also still to confirm on the real domain: **SPF/DKIM** (`dig TXT`) and that
  **`APP_URL` is the public https URL** — the header logo is an `asset()` link and
  breaks in every client if `APP_URL` is still `http://localhost`.
- `LODGE_ADDRESS` / `LODGE_PHONE` / `LODGE_EMAIL` / `LODGE_WEBSITE` are **empty**;
  until filled, emails ship with a footer containing only the lodge name.
- Emails were not opened in Gmail/Outlook/Apple Mail — rendering checked in a browser
  and in mailpit only.
- Nothing committed; changes sit on `feature/02-transactional-emails`.
- Notion card for Phase 2 still needs a human.

### Environment notes (differs again from last session)

- Docker Desktop was **down at session start**, then the user started a standalone
  `mysql_general` container (`mysql:latest`, 3306). The project's compose stack was
  **never** running — app/artisan ran on the Windows host (PHP 8.1.10 CLI).
- `.env.testing` → `petslodge_testing` still works and is still what protects the dev DB.
- `php artisan test` errors with `Access denied for user 'root'@'172.19.0.1'` if the
  MySQL container isn't up yet. Start MySQL first.

---

## Session 2026-08-04 — Plan 01: Terms & Conditions DB-backed + dashboard editor

**Branch:** `feature/01-terms-dashboard`
**Plan:** `AIplans/01-terms-conditions-dashboard.md`
**Status:** ✅ complete — all 6 plan steps + acceptance criteria met. Not committed (waiting on review).

### Environment findings (important for future sessions)

| Finding | Detail |
|---|---|
| Docker is **not** running | `docker compose ps` returns nothing. The app is served locally (`php artisan serve` at `http://127.0.0.1:8000`), not at the `:8080` documented in `AGENTS.md`. Artisan/composer run **directly on the Windows host** (PHP 8.1.10 CLI), not via `docker compose exec`. |
| MySQL is local | `127.0.0.1:3306`, user `root`, DB `petslodge`. Reachable from the host. |
| No SQLite extension | `php -m` has `pdo_mysql` only — the commented-out sqlite lines in `phpunit.xml` cannot be used. |
| Tests would have wiped the dev DB | `phpunit.xml` sets no DB, so `RefreshDatabase` targeted the **live `petslodge` DB**. Created a dedicated `petslodge_testing` database + `.env.testing` (gitignored) pointing at it. Laravel auto-loads `.env.testing` when `APP_ENV=testing`. |

### Baseline test suite (before any Plan 01 work)

First run: **23 failed / 5 passed**. Root cause: `UserFactory` didn't supply `phone`,
`address`, `role`, all of which are `NOT NULL` in `create_users_table` (`phone` is also
unique). Every test that called `User::factory()` died on insert.

**Fixed** `database/factories/UserFactory.php` — added the three columns plus
`petStaff()` / `superAdmin()` states (needed for this plan's auth-matrix tests).
Result: **4 failed / 24 passed**.

The remaining 4 failures are **pre-existing and unrelated to Plan 01**. Left alone
deliberately (scope discipline) — logged here so nobody re-discovers them:

| Test | Failure | Likely cause / owner |
|---|---|---|
| `ExampleTest > the application returns a successful response` | expects 200 on `/`, gets 302 | Stale Breeze stub — `/` now redirects to `/check-in`. Trivial fix, belongs to Plan 06. |
| `Auth\RegistrationTest > new users can register` | user not authenticated after POST | Registration now requires the extra user fields; the test posts the old payload. |
| `CheckInSubmissionTest > it can submit complete checkin data` | 500 | Test uses `RefreshDatabase` **without seeding** the lookup tables (`genders`, `kind_of_pets`, `statuses`, `moment_of_days`), so `'dog'`/`'male'` lookups fail. Belongs to Plan 05. |
| `CheckInSubmissionTest > it updates existing user and creates checkin` | 500 | Same cause. |

> ⚠️ The master plan's Step-1 gate says "`CheckInSubmissionTest` still green (baseline)".
> It is **not** green and was not green before this session. The usable gate is
> "no *new* failures", which is what's being enforced instead.

### What was done

#### Step 0 — setup ✅
- Branch `feature/01-terms-dashboard` created off `develop`.
- `.env.testing` + `petslodge_testing` DB created; `.env.testing` added to `.gitignore`.
- `UserFactory` repaired (see above) + `petStaff()` / `superAdmin()` states added.

#### Step 1 — tests first ✅
`tests/Feature/TermsAndConditionsTest.php`, 18 tests written before any implementation.
Confirmed red for the right reasons (missing seeder/model/route classes, not syntax errors).

#### Step 2 — migration + model + seeder ✅
`terms_and_conditions` table (append-only versioning), `TermsAndConditions` model with
`active()` scope and `publishNewVersion()`, and `TermsAndConditionsSeeder` holding the
legal text verbatim. Rollback verified by CLI (`migrate:rollback --step=1 --env=testing`
then re-migrate — both clean); a rollback *test* fights `RefreshDatabase`, so it was
deliberately left as a CLI check.

#### Step 3 — controller + routes ✅
`TermsAndConditionsController` (`edit` / `update` / `show`). Routes added inside the
existing `['auth','pet.staff.only']` group; public `GET /api/terms/active`.

#### Step 4 — view composer + popup swap ✅
`AppServiceProvider` composes `$activeTerms` into `components.pop-ups.terms-conditions`.
143 lines of hardcoded HTML in the popup replaced by `{!! $activeTerms->content ?? "" !!}`.

#### Step 5 — dashboard button + editor view ✅
"Edit Terms & Conditions" button on the staff dashboard; `pet-staff/terms-edit.blade.php`
with an HTML textarea, Alpine live preview, and a "Version N, last updated by X" banner.

#### Step 6 — docs + archive ✅
`docs/API_REFERENCE.md` gained an "HTTP Endpoints" section; `AGENTS.md` updated;
plan moved to `plans/01-terms-conditions-dashboard.md` with full Execution notes;
master plan Phase 1 marked done.

### Traps this session hit (worth remembering)

1. **`/check-in` is NOT the check-in form.** It's just the phone-entry page. The real
   multi-step form is `Process.blade.php`, served at `/new-form`,
   `/new-form-pre-filled` and `/edit-check-in/{id}` — that's where the T&C popup lives
   (`<x-pop-ups.terms-conditions />`). The plan said to test the popup on `/check-in`;
   that would never have worked.
2. **Staff URL prefix is `/petstaff/` (no hyphen) but route names are `pet-staff.*`
   (with hyphen).** The plan text said `/pet-staff/terms`; the codebase says otherwise.
   Followed the codebase. Always use `route()`, never a literal URL.
3. **`PetStaffOnly` redirects to `/`, it does not `abort(403)`.** Any test asserting 403
   on a staff route will fail.
4. **`PetStaffDashboardController::index()` explodes without seeded statuses** —
   `Status::where('name','CHECKED_IN')->first()->id` on `null`. Any test hitting the
   dashboard must `seed(StatusSeeder::class)` first. (The missing null-guard is a real
   fragility; left alone as out of scope — candidate for Plan 05.)
5. **`strip_tags` alone is not XSS-safe** — it removes `<script>` tags but leaves the
   JavaScript behind as visible text. Script/style/iframe/object/embed blocks are removed
   whole *before* `strip_tags` runs.
6. **`plans/` is gitignored.** A plain `mv` into it makes the archived plan invisible to
   git. Used `git mv` instead, which keeps the file tracked despite the ignore rule —
   do the same for plans 02-06. `JOURNAL.md` (tracked, unignored) is the durable record
   either way.

### Verification performed

- **Tests:** `php artisan test --filter=TermsAndConditions` → **18 passed**.
  Full suite → **42 passed, 4 failed** (the same 4 pre-existing failures; no new ones).
- **Legal text integrity:** whitespace-insensitive diff of the pre-migration blade HTML
  (from `git show HEAD:...`) against the seeded DB content → **identical, 7219 chars each**.
- **Live app** (`http://127.0.0.1:8000`): `/new-form` popup renders all 7 legal headings
  from the DB, no console errors. `GET /api/terms/active` → `{version:1, title:"Terms &
  Conditions", content: 8868 chars}`.
- **Dev DB migrated + seeded** (`petslodge`): `terms_and_conditions` v1 active, 8874 chars.

### Not verified / left for a human

- `/petstaff/terms` was **not** opened in a browser — it needs a staff login and this
  session does not enter passwords. Feature tests cover 200 / version banner / dashboard
  link, but the **Alpine live preview pane was not visually confirmed**. Worth an eyeball.
- Nothing was committed. Changes sit on `feature/01-terms-dashboard`.
- Notion card for Phase 1 still needs a human to mark it done.

### Environment gotcha for the next session

If `AGENTS.md` tells you to run `docker compose exec app php artisan ...` — check
`docker compose ps` first. In this session Docker was down and everything ran on the
Windows host with the local PHP 8.1 CLI and local MySQL.


## 2026-11-27 � Step 1 duplicate-email check
- New `POST /api/check-email` (`CheckInApiController::checkEmail`): email taken by a user with a *different* phone (owners are matched by phone). `submitUserInfo` now returns 422 'This email already exist' instead of a SQL 1062 500.
- Front: `resources/js/components/EmailAvailability.js` checks on blur and blocks Next on step 1 (imported by `tabbar.js`); error `<p id=emailTakenError>` in `forms/owner-info.blade.php`.

