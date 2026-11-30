# Free owner access candidate — 30 November 2026

This is local preparation evidence. No cPanel upload, production migration,
environment change or Android release has been performed.

## Hosting records reviewed

- `DEPLOY_CPANEL.md`
- `deployment/cpanel/UPLOAD-STEPS.md` (fresh installation; do not reuse for this upgrade)
- `docs/deployment/cpanel-2026-10-21.md`
- `deployment/cpanel/SALON-FEATURES-UPDATE.md`
- `deployment/cpanel/BACKUPS.md`
- `docs/releases.md`

Confirmed historical layout: private app `/home/limachlk/bookmystyle`, public files
`/home/limachlk/public_html/bookmystyle.limach.lk`, CLI `/usr/local/bin/php` (PHP 8.4).
The earlier notes record user-reported hosting results, not independent proof of
every integration or of subsequent candidate uploads.

## Candidate behavior and scope

Free owner access is the default, controlled by `SUBSCRIPTIONS_ENABLED=false`.
Preserve login, verified email, admin approval, roles, record ownership, validation,
booking slot checks and concurrency checks. Disable subscription limits, paid
calendar/analytics gates, web billing pages, payment mutations, automatic trials
and expiry reminders. Preserve subscription/payment records.

The subscription source checkpoint is the annotated tag
`subscription-baseline-2026-11-30`, commit `d7c7200`. Work continues separately on
`feature/free-owner-access`. The candidate does not merge or replace `main`, change
`VERSION`, publish a semantic release, push Git refs or deploy automatically.

The current audit found new advisories beyond the earlier Mime patch. The lockfile
now resolves Filament 4.17.2, Laravel 12.74.0, Livewire 3.8.12 and patched Symfony
7.4 packages, with compatible transitive updates. Composer constraints and major
framework versions remain unchanged. Four pre-existing formatting issues were
also corrected to satisfy the full repository style check.

## Local verification

| Check | Result |
| --- | --- |
| Full Pest suite after dependency patches | 510 passed, 1 Windows symlink skip, 3,062 assertions |
| Composer lockfile audit | Zero advisories and zero abandoned packages |
| Composer validation | Valid; existing exact-version warning for guava/calendar 2.0 retained |
| npm audit | Zero vulnerabilities |
| Vite production build after dependency patches | Passed |
| Full repository PHP formatting | Passed |
| Isolated production dependency installation | 135 production packages, no development packages |
| Production-only workflow | Registration without trial; pending owner denied; approved owner creates salon/service; public booking and owner approval pass |
| Production-only HTTP | Health, homepage, Filament login, catalogue, unauthenticated 401, owner overview/bookings/reports/calendar pass |
| Config/route/view cache generation | Passed in isolated staging |

The verification script uses a guarded in-memory SQLite database and a synthetic
key, array sessions/cache/mail and disabled delivery integrations. It uses the
staged production dependencies and builds matching Filament assets. Its cached
route checks restore the fixture application and Eloquent connection after
Laravel's config cache command boots a separate application. This is test harness
isolation, not a production code change.

## Packaging and rollout

`scripts/cpanel/package-free-update.php` packages committed application source,
locked production dependencies and built assets, verifies every ZIP entry, and
writes SHA-256 sums plus an exact-commit manifest. Output is private under
`.local/free-access-candidate-20261130/output`. Local debug logs are excluded.

Use [the existing-installation free-access upgrade guide](../../deployment/cpanel/FREE-ACCESS-UPDATE.md).
It includes earlier prepared source updates because their upload was not confirmed.
The free feature adds no schema change; the combined source requires the two
October salon migrations, which the helper checks and can apply individually
through the documented maintenance sequence. Other pending migrations are not
run implicitly. The archives preserve the host-specific bootstrap/entry points,
environment, key, storage and uploads and include a complete production vendor
installation for replacement during maintenance.

The private helper verifies file hashes and compiled free-mode configuration before
reopening. It supports source recovery without restoring an older database over
new bookings. Retain source, dependency, environment and public-file backups and
review restoration before production rollout.

## Still unverified

Physical Android behavior, live MySQL upgrade/locking, production upload execution
restrictions, SMTP/OAuth delivery, queue operation, host media-link configuration,
backup restoration and production acceptance remain host/device checks. The
Android source is absent; use [the client/API checklist](../migration/free-owner-mobile-api.md).
Older clients with local subscription checks can require an app update. No strict
production-readiness certification is claimed by these local checks.
