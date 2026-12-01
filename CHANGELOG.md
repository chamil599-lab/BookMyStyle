# Changelog

Track user-visible changes here. Versions use MAJOR.MINOR.PATCH; Git release tags use the `v` prefix.

## [Unreleased]

### Security

- Refresh vulnerable Filament 4, Laravel 12, Livewire 3 and Symfony dependencies within the existing supported major versions for the free-access candidate. Re-run lockfile audits before deploying.

- Update Symfony Mime from 7.4.19 to 7.4.22 for CVE-2026-45070, discovered during the hosted-upgrade audit.

### Added

- A PHP 8.5 / Laravel 13 / Filament 5 / Livewire 4 upgrade candidate, with Guava Calendar 3 and Spatie Permission 8 compatibility. Retain free owner access and admin approval; use the matching PHP 8.5 cPanel archives and runtime/rollback instructions, not the prior candidate ZIPs.

- Owners can save an optional Map URL; salon pages show a map icon/link and use the saved destination for directions. The API exposes map_url. Requires the add_map_url_to_salons_table migration.

- Salon owners can select full-day closures on a calendar; active appointment conflicts must be resolved first. Closed dates are disabled for website bookings and enforced in shared booking validation. Requires the salon_closed_dates migration; see docs/salon-closed-dates.md.

- Repository version tracking and a documented release process.
- No-Terminal cPanel packaging, private CLI setup, and tested fresh-install administrator/plan initialization without demo accounts.
- Native mobile catalogue, owner/admin APIs, browser-approved mobile login, push-device support, booking reminders, and account deletion information.
- Filament subscription plan/checkout pages and updated booking/reporting views.
- A dated cPanel deployment record with confirmed host paths, PHP CLI, setup evidence and remaining integration checks.

### Changed

- Salon owners use the platform free by default with `SUBSCRIPTIONS_ENABLED=false`; email verification and administrator approval remain required. Disable plan limits, paid feature gates, billing screens, trials and expiry reminders while preserving subscription history and the ability to restore paid mode. Owner mobile API exposes explicit access-mode metadata. See `deployment/cpanel/FREE-ACCESS-UPDATE.md` for the existing-installation upgrade and rollback.

- Frontend theme matches Filament blue, with matching blue/white logo and favicons.
- Production configuration template documents current mail, session, reminder and Firebase settings.
- Reporting aggregates and archived-salon booking visibility are updated; salon HTML-stripping expectations are corrected in tests.

### Deployment

- The user uploaded the application to `https://bookmystyle.limach.lk` and confirmed the site loading, configuration/database checks and completed migrations on 21 October 2026.
- This host runs PHP 8.4.26 CLI at `/usr/local/bin/php`; `/usr/bin/php` is CGI/FastCGI.
- Keep existing keys/data/uploads when updating. New push tables require forward migrations; push/reminders require reviewed scheduler, queue and Firebase/mail configuration.
- Mobile production build/device acceptance, live mail/uploads, administrator/preparation verification and backup/restore checks remain open. No version tag or GitHub release is created by this record.

## [0.1.0] - 2026-10-16

### Added

- Initial version-number baseline for the existing Laravel, Blade/Livewire and Filament application.
- Existing booking, salon management and subscription functionality, with repository CI and deployment documentation.

This entry establishes development version tracking. It does not indicate a published release or production-readiness approval. No `v0.1.0` release tag has been created.
