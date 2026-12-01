# PHP 8.5 framework upgrade candidate — 1 December 2026

This extends the verified free-access candidate on the separate branch
`feature/php85-laravel13-filament5`. No production upload, PHP handler change,
database mutation, global PHP installation or Android release has been performed.

## Versions and preserved checkpoints

| Component | Candidate |
| --- | --- |
| PHP used for local verification | 8.5.13, official Windows x64 NTS build, SHA-256 checked |
| Laravel | 13.44.1 |
| Filament and media plugin | 5.12.3 |
| Livewire | 4.4.10 |
| Guava Calendar | 3.2.2 |
| Spatie Permission | 8.5.2 |
| Pest / PHPUnit | 5.3.7 / 13.4.7 |

Source constraints require PHP `^8.5`, Laravel `^13.0`, Filament `^5.0` and Livewire
`^4.0`. Composer resolves using PHP 8.5.13. CI runs PHP 8.5. Volt remains installed
at its compatible release; existing Volt components are retained.

The original subscription version remains at `subscription-baseline-2026-11-30`
(`d7c7200`). The verified Laravel 12 free version remains at
`free-owner-access-candidate-2026-11-30` (`0e52815`). Their prepared archives remain
in the earlier `.local/free-access-candidate-20261130/output` directory. Neither
checkpoint is overwritten, merged into main or pushed by this preparation.

The first PHP 8.5 snapshot (`14dadd3`) is also preserved under its candidate tag.
Final archives include the subsequently published Filament 5.12.3 patch and are
identified by the `php85-free-owner-access-ready-2026-12-01-r2` tag and manifest.

## Compatibility changes

- Use Guava 3's calendar view enum and signed, non-editable events. Validate click
  signatures and restrict event models/actions before resolving owned records.
  Tests cover valid clicks, tampered identifiers and signed foreign records.
- Rename booking view data from `slots` to `timeSlots`, avoiding Livewire 4's
  reserved component slots variable. Existing time availability, capacity and
  booking validation tests verify the unchanged appointment rules.
- Render the sitemap XML declaration in the controller instead of inside the
  Blade template, avoiding the upgraded compiler's PHP/XML token collision.
- Use PHP 8.5's `Pdo\Mysql::ATTR_SSL_CA` constant. Explicitly retain the existing
  session serialization and cookie/cache naming; cache values remain arrays and
  scalars with class unserialization disabled.
- Adapt CSRF tests to Livewire 4's generated endpoint URLs. Adapt foreign-record
  assertions to Livewire 4's HTTP 404 responses and the verification subject
  assertion to Laravel 13's new wording. No access rule is relaxed.
- Accept `@` in private manifest paths for Carbon locale files while still rejecting
  absolute paths and traversal. Final archive inspection checks every filename
  against the deployment helper's accepted path format.

Free access, email verification, administrator approval, roles, ownership,
subscription history, booking state/conflict checks and the Android API contract
remain. The source adds no framework/permission migration; the combined upgrade
still checks the two earlier October salon migrations as documented.

## Verification and build

Use the final package's `VERIFICATION.json` for exact test counts and results.
The final full run passed 510 tests with 3,065 assertions; one Windows symlink test
was skipped. PHP formatting, Composer validation, Composer/npm audits and Vite
build passed. Both dependency audits reported zero advisories/vulnerabilities.
Verification covers the complete isolated Pest suite, PHP formatting, Composer
validation/audit, npm audit and a Vite production build. Production staging contains
134 locked packages and no development dependencies. Staging also publishes the
matching Filament and Guava browser assets.

`scripts/cpanel/verify-free-release.php` guards an in-memory SQLite database,
synthetic key, array mail/cache/sessions and disabled external delivery. It verifies
free registration without a trial, pending-owner denial, approval, salon/service
creation, public booking and owner approval, public HTTP/sitemap responses, owner
APIs, configuration/route/view caches and actual cached-route requests.

Local checks use `.local/php-8.5.13/php.exe`; the machine's default PHP/Herd runtime
is not changed. Runtime binaries, fixture records, logs and generated caches are
excluded from Git and upload archives. Production autoload metadata supports
standard PSR-4 fallback and is verified with the staged production dependencies.

The package builder accepts an optional third argument pointing to the previous
verified application ZIP. It can reuse only `google/apiclient-services` when its
version and source/dist references match the new lockfile, the prior archive
checksum and candidate commit match, and every reused file matches the prior
manifest. Other dependencies and source are read from the current stage. The new
manifest records this provenance; all new ZIP entries are verified again.

## Existing cPanel upgrade

The user confirmed that cPanel offers PHP 8.5. Its actual CLI path and extension
set remain unverified. The old `/usr/local/bin/php` evidence was PHP 8.4.26.

Use [the PHP 8.5 upgrade and rollback guide](../../deployment/cpanel/FREE-ACCESS-UPDATE.md).
The new package output is `.local/free-access-php85-candidate-20261201/output`:

- `01-php85-free-access-prepare.zip`
- `02-php85-free-access-application.zip`
- `03-php85-free-access-public.zip`
- source manifest, checksums, verification results and `READ-ME-FIRST.md`

The private helper's `--runtime` mode verifies PHP 8.5 CLI/extensions without
booting Laravel or touching the database. Enter maintenance using the current
PHP 8.4 application before switching this subdomain to PHP 8.5. Use the confirmed
PHP 8.5 CLI for the new code, scheduler and workers. Keep existing split entry
points, environment/key, records, media and uploads. Replace production dependencies
as a complete matching set, not by mixing folders from the two framework versions.

Recovery restores the previous source/dependencies/assets and matching PHP handler
and CLI. It preserves new transactions and additive salon schema. The helper
allows PHP 8.4 for maintenance entry and recovery only. Live MySQL behavior,
physical Android/browser acceptance, real SMTP/OAuth/push delivery and backup
restoration remain host/device checks; local tests do not certify those services.

## Primary upgrade references

- [Laravel 13 upgrade guide](https://laravel.com/docs/13.x/upgrade)
- [Filament 5 upgrade guide](https://filamentphp.com/docs/5.x/upgrade-guide)
- [Livewire 4 upgrade guide](https://livewire.laravel.com/docs/4.x/upgrading)
- [Guava Calendar releases](https://github.com/GuavaCZ/calendar/releases)
- [Official PHP Windows release metadata](https://windows.php.net/downloads/releases/releases.json)
