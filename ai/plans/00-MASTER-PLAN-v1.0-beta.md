# PetsLodge — Master Plan to v1.0-beta

> Audience: humans AND AI agents (Claude Code). Read `AGENTS.md` first for the project map.
> All agent docs live under `ai/` — see `ai/README.md` for the layout.
> Source of truth for scope: Notion board "Form PetsLogde v1.0" (reference only — do NOT edit Notion from code sessions).
> Notion view: https://well-ray-e7f.notion.site/2bfa050d37e481d2bc17fc714b3e0b69?v=31ca050d37e480f28652000c5c3487a4

## Goal

Ship **v1.0-beta**: all features below implemented, tested, and tagged. From that tag onward, every feature/fix is tracked against v1.0-beta.

## Workflow conventions (humans + agents)

1. **Plans live in `ai/plans/active/`.** One file per feature. Each plan is self-contained: architecture, files to touch, migrations, tests, acceptance criteria.
2. **Executed plans move to `ai/plans/done/`.** When a plan is fully done, `git mv` its file there and append an "Execution notes" section (what was done, deviations, gotchas). `ai/plans/done/` is the historical record.
3. **Test-first.** Every plan starts by writing/extending PHPUnit tests (`tests/Feature`, `tests/Unit`). Run with `docker compose exec app php artisan test`. A plan is not done with failing tests.
4. **Journal.** Append your session to **`ai/JOURNAL.md`** — what you did, what
   worked, what didn't, what you deliberately left alone. Read it before starting.
   Detailed per-plan notes still go in the plan's "Execution notes" section.
   (`ai/plans/active/` and `done/` are tracked normally; only the legacy
   `ai/plans/archive/` is gitignored.)
5. **Keep `AGENTS.md` fresh** — if a change makes it stale, update it in the same session.
6. **Git:** one branch per plan (`feature/01-terms-dashboard`, `fix/05-add-pet-edit-mode`). Merge to main when acceptance criteria pass. Tag `v1.0-beta` when Phases 1–4 are merged.
7. **Human-readable code**, commented, docs in `docs/` updated when APIs change.

## Phases and order of execution

| Phase | Plan file | What | Who | Status |
|---|---|---|---|---|
| 1 | `done/01-terms-conditions-dashboard.md` | T&C: migration, editable from pet-staff dashboard (`petstaff/*`) | Us | **Done** 2026-08-04 (`feature/01-terms-dashboard`) |
| 2 | `done/02-transactional-emails.md` | Emails via Hostinger SMTP: check-in, drop-in, drop-out + templates | Us | **Done** 2026-11-30 (`feature/02-transactional-emails`, code 2026-08-04) — production email through Hostinger received after the Plan 08 deploy |
| 3 (parallel) | `active/05-cookie-stabilization-bugs.md` | Cookie system stabilization + backend/UI bugs (incl. add-pet stuck in edit) | Us (taken over 2026-11-30) | **In progress** (`fix/05-cookie-stabilization`) — Bug 3 done: idempotent retry, dead `/api/checkin/submit` removed, public `/register` closed (`staff:create`); suite **170/0**. Bug 1 done (add-pet overwrite/duplicate; `PetSelectionManager`). Bug 2 done 2026-12-01 (draft `schemaVersion` + quarantine, phone rule, dead id cookies, size audit). **Code complete**; open: manual QA on the real tablet |
| 4 | `done/03-signature-module.md` | Signature pad for drop-in, stored in storage + URL in DB | Us | **Done** 2026-08-24 (`feature/03-signature-module`) — dedicated `signatures` table (not a `users` column), private disk, drop-in gated on signing. ⚠️ **Step 7 (printing config) still open for production**: PrintNode API key not yet held, and a privacy decision is pending on publicly-fetchable PDFs. Local flow unblocked via `PRINTNODE_FAKE=true`. |
| 5 | `done/04-multi-pet-health-food.md` | Per-pet warnings/health + per-pet food | Us | **Done** 2026-11-27 — health details persistence fixed (`6b7ef33`), browser QA passed, dead health-info views removed |
| 6 | `done/06-ui-polish-quick-wins.md` | Small Notion tasks: wording, misspellings, discount color, checkout ID, check-in time, pro check-in ID, branding | Anyone / fill-in work | **Done** 2026-12-08 — #2, #4, #5, #6, #7 done (#4 copy pending a human glance); #3 not reproducible; #8 deferred to v1.1; #1 is Simon's (Notion) |
| 7 | `done/07-printnode-base64-printing.md` | Print by uploading bytes (`pdf_base64`) instead of a public URL. Closes Step 7 of Plan 03: removes the public-PDF privacy hole (owner PII + health notes + signature), makes local printing possible, and drops `document_url` (which breaks across domains) | Us | **Done** 2026-08-25 (`feature/07-printnode-base64-printing`) — 27 tests; PDFs now private, `document_path` replaces `document_url`. Real PrintNode print later verified end to end from local Docker (see `ai/JOURNAL.md` 2026-08-25 follow-up). |

| 8 | `active/08-github-actions-hostinger-deploy.md` | Automated deploy to Hostinger via GitHub Actions. Solves the four shared-hosting blockers: gitignored `public/build` (assets must be built in CI), gitignored `public/.htaccess`, disabled `symlink()`, and `public_html` → `public` | Us | **Deployed 2026-11-27** — https://petlodge.fun live via Actions (`feature/08-hostinger-deploy`, fresh domain so no layout migration) — `.github/workflows/deploy.yml` + `scripts/hostinger/{migrate,rollback}-layout.sh`. Laravel root = `domains/petlodge.fun/`, SSH, `config:cache`+`view:cache` (no `route:cache`). Queue cron + email verified 2026-11-30. Push-to-main deploys on since 2026-12-01; **test gate added 2026-12-05** (PHPUnit in CI before every deploy). **Awaiting human:** staff user (`staff:create`), drop-in PDF/signature check on prod, signatures backup (SPF/DKIM/DMARC verified 2026-12-05) |
| 9 | `active/09-staff-check-in-search.md` | Staff search by booking code / phone / name, booking detail page | Us | **Part 1 built** 2026-12-05 (search on the dashboard, 6-month window + "Show more", read-only detail with the existing actions). Planned: Part 2 edit inside the detail page |
| 10 | `active/10-client-check-in-lookup.md` | Clients open their check-in with code + phone (Avianca-style) instead of phone alone | Us | **Planned** 2026-12-06 — today anyone with a client's phone can open their check-in. Decided 2026-12-08: phone as 2nd factor, behind an on/off switch (phone-only stays possible), closed visits show a message, no masking; 3 minor questions open |
| 11 | `active/11-wizard-ux-privacy-and-fixes.md` | Wizard UX (scroll, State select, Add Pet/Submit on the tabbar, step-3 table, inline error), versioned data-processing policy enforced at step 5, dashboard grouped by booking, drop-in reload + grooming-pets bugs | Us | **Implemented** 2026-12-07 (`feature/11-wizard-ux-privacy`) — 216/0; not yet merged/deployed |
Phases 1→2 are sequential for us; Phase 3 runs in parallel (mid dev). 4–6 follow. In-progress Notion items ("Cambio de hora en el check in" — Simon) stay with their owners; they're listed in `06` for tracking only.

## Deferred to v1.1

| From | Item | Why deferred |
|---|---|---|
| Plan 06 #8 | Branding colour pass (Tailwind config / CSS variables) | Paused on the board; needs a brand decision from Lamb |
| Plan 06 #3 | Stray `?` in a formatted string | Not reproducible (2026-11-27, 2026-12-08); reopen with a screenshot |

## Definition of Done (every plan)

- [ ] Tests written first and passing (`php artisan test`)
- [ ] Migrations reversible (`migrate:rollback` works)
- [ ] No regressions in the check-in flow (run `tests/Feature/CheckInSubmissionTest.php`)
- [ ] Docs updated (`docs/`, `AGENTS.md` if structure changed)
- [ ] Plan file moved `ai/plans/active/` → `ai/plans/done/` with Execution notes
- [ ] Notion task updated by a human (agents don't touch Notion)

## Versioning

- Work happens on feature branches off `main`.
- When Phases 1–4 land: `git tag v1.0-beta`. Bugs found after tagging are tracked as `v1.0-beta` fixes; new scope goes to a future `v1.1` plan file.

## Architecture snapshot (for agents landing cold)

- Laravel 10, PHP 8.1, MySQL 8 (Docker, app on :8080), Redis, Breeze+Sanctum.
- Check-in form state = cookie `pl_checkin_data` (single source of truth), managed by `resources/js/cookies-and-form/` (CookieManager, FormDataManager, managers/*, reactivitySystem/*).
- API: `routes/api.php` → `CheckInApiController` (step1–step5 sequential submission endpoints).
- Staff flows: `routes/web.php` → `DropInController`, `PetStaffDashboardController` (dropped_in / checkout / cancel / reprint).
- Admin dashboard (`/dashboard`, middleware `admin.only`) is a Breeze stub; the working staff UI is `/pet-staff/dashboard` (`pet.staff.only`) — Phase 1 hangs the T&C editor off it under `pet-staff/*`.
- Models: User, Pet, CheckIn, Food, Medicine, Item, ExtraService, EmergencyContact, Status, etc.
