# PHP 8.5 / Laravel 13: free owner access update

Target: `https://bookmystyle.limach.lk`. This is an upgrade candidate, not a fresh
installation and not a record of a production deployment. It follows the confirmed
[October hosting layout](../../docs/deployment/cpanel-2026-10-21.md) and the earlier
[salon upgrade procedure](SALON-FEATURES-UPDATE.md). Do not follow the fresh-install
key generation or administrator initialization steps in `UPLOAD-STEPS.md`.

## Contents and prerequisites

This candidate targets PHP 8.5, Laravel 13, Filament 5 and Livewire 4. It supersedes
the prepared Laravel 12 free-access ZIPs. Do not mix files or dependencies between
those candidates. The user confirmed cPanel offers PHP 8.5; the PHP 8.5 CLI path
and extensions still need the runtime check below. Guava Calendar 3, its matching
browser assets, and Spatie Permission 8 are included. Permission tables are retained;
no new permission migration is introduced by this upgrade.

The application archive includes current application/configuration/routes/views,
the locked production dependency installation, and migration source files. The
public archive includes the new Vite build and matching Filament assets. It does
not replace the hosted `bootstrap/app.php`, `public/index.php`, `.htaccess`, `.env`,
storage, media links or uploads. Development dependencies, local data and secrets
are excluded. The manifest records the exact source commit and file hashes.

This cumulative package includes earlier prepared salon/map/content/API changes
because uploading those earlier candidates was not confirmed. The free feature
itself needs no schema changes. The two October salon migrations must nevertheless
exist for the current source: closed dates and `salons.map_url`. The helper reports
whether they are recorded and can run only those two forward migrations. It never
initializes accounts, seeds records, resets tables or rotates the key. Review this
combined scope before rollout; do not treat it as a subscription-only file patch.

The historically confirmed CLI `/usr/local/bin/php` was PHP 8.4. Do not assume it
becomes PHP 8.5 when changing the domain setting. `/usr/bin/php` is CGI/FastCGI.
Confirm the host's PHP 8.5 CLI executable independently, for example
`/opt/alt/php85/usr/bin/php` on CloudLinux or an EasyApache PHP 8.5 CLI path if
provided by the host. These are candidates, not verified paths on this account.
Both the domain PHP handler and the cron/worker PHP executable must use PHP 8.5.
Ensure there is enough private disk space for the archives, extracted dependencies
and a full backup. Verify backup restoration before relying on it. See [backups](BACKUPS.md).
The Android project is absent here; review [the API/client checks](../../docs/migration/free-owner-mobile-api.md)
and test the installed app before approving a production rollout.

## Back up and upload preparation

Back up the database, private application including `.env` and its existing
`APP_KEY`, production dependencies, uploaded media and split public files. Keep
the backup outside `public_html` and keep an off-server copy. Preserve the old
public build assets for rollback. Stop existing workers during the maintenance
window and resume them through the host's established process afterward.

Extract `01-php85-free-access-prepare.zip` directly into `/home/limachlk/bookmystyle`.
It adds `ops/update-free-access.php`, `ops/free-access-manifest.json` and two migration
files. Delete the uploaded ZIP. Do not put this archive or helper under public_html.

## Run each mode with a temporary cron

First locate the host's PHP 8.5 CLI using a temporary cron. Substitute a candidate
path and run `--runtime`; this mode does not load Laravel or query the database:

```sh
/opt/alt/php85/usr/bin/php /home/limachlk/bookmystyle/ops/update-free-access.php --runtime >> /home/limachlk/bookmystyle-free-update.log 2>&1
```

After it runs, inspect the private report at:

```text
/home/limachlk/bookmystyle/storage/app/deployment/free-access-update-report.json
```

Proceed only when `mode` matches the command just run and `status` is `completed`.
Remove each temporary cron immediately after success. Stop on failure; keep logs
private. An older report does not prove the latest command ran.

Require a matching `--runtime` completed report showing `php: 8.5.x` and an empty
`missing_extensions` list. If the command path is absent or the report fails, stop
and obtain the correct PHP 8.5 CLI path/extensions from the host. Remove the cron.
Use the verified PHP 8.5 path for the following commands, scheduler and workers.

Enter maintenance using the existing PHP 8.4 CLI before switching the domain:

```sh
/usr/local/bin/php /home/limachlk/bookmystyle/ops/update-free-access.php --down >> /home/limachlk/bookmystyle-free-update.log 2>&1
```

Confirm its completed report and `maintenance: true`, then remove the cron. Select
PHP 8.5 for this subdomain in cPanel. Leave unrelated domains' PHP settings alone.
The helper allows PHP 8.4 only for `--down` and `--resume`; the new release checks
and preparation require PHP 8.5.

1. **`--check`** verifies the existing production application, database, key,
   split public path and migration hashes. Inspect `pending_feature_migrations`.
2. **`--down`** was completed before the domain runtime switch; keep maintenance active.
3. **`--migrate`**, only if the check reported pending feature migrations, runs
   just the two October salon migrations. Confirm success before replacing code.
   MySQL DDL may not roll back automatically on failure; inspect actual schema
   state before retrying. Do not run all pending migrations implicitly.

## Replace code and assets while in maintenance

1. In File Manager, rename the existing private `vendor` directory to a private
   backup name, such as `vendor-before-php85-20261201`. Keep it for rollback.
   The application will remain unavailable until the new dependencies are extracted.
2. Extract `02-php85-free-access-application.zip` directly into `/home/limachlk/bookmystyle`,
   allowing replacement of included source and Composer files. It includes a complete
   production `vendor` directory; do not merge old dependency files into it.
3. Extract `03-php85-free-access-public.zip` directly into
   `/home/limachlk/public_html/bookmystyle.limach.lk`, allowing replacement of the
   included build manifest and Filament assets. Keep older hashed build files.
4. Delete uploaded ZIPs. Keep the existing host-specific bootstrap, entry points,
   `.env`, storage, database and uploads. No Composer or npm command runs on cPanel.
5. In the existing private `.env`, set exactly one entry for each:

```dotenv
SUBSCRIPTIONS_ENABLED=false
SUBSCRIPTION_REMINDERS_ENABLED=false
```

Do not copy the example environment over production or change its key/credentials.
Using File Manager, remove only these generated files if present, so bootstrapping
uses the new configuration/dependencies: `bootstrap/cache/config.php`,
`bootstrap/cache/packages.php`, `bootstrap/cache/services.php`, and
`bootstrap/cache/routes-v7.php`. Preserve `.gitignore` and all other runtime data.

Run the temporary cron with **`--prepare`**. It requires maintenance mode and the
feature schema, checks every application/public file against the manifest, builds
configuration/route/view caches, verifies free mode and disabled reminder settings
in the compiled configuration, then reopens the site. Require a matching completed
report with `maintenance: false` and `cached_free_access_configuration_verified`.
Remove the cron and resume any previously stopped workers.

## Hosted acceptance checks

- `/up`, homepage, salon detail, images, `/filament/login` and public catalogue load.
- A new owner verifies email and remains blocked until an administrator approves
  the account. No trial or payment request is created during registration.
- An approved owner with no subscription can create/edit salons and services,
  manage bookings, and open analytics/calendar. Expired plans do not block access.
- Customer booking, owner approval/rejection, closed dates and overlapping-slot
  validation work. Owners cannot access another owner's records.
- Owner/admin menus and dashboards show no billing or upgrade prompts. Admin
  account approval remains visible and functional.
- Android overview returns `subscriptions_enabled: false`, `access_mode: free`
  and enabled capabilities. Test a physical device for local subscription checks.
- Verify outgoing verification/reset mail, a controlled upload, token expiry and
  logs without enabling public debug mode. Local tests do not prove these services.

Keep the manifest/report privately with deployment evidence. After success remove
the private helper and uploaded manifest from `ops`; remove all temporary cron jobs.
Do not claim the site is deployed until these host checks have been completed.

## Rollback

Keep the site in maintenance and stop temporary cron jobs. Restore the pre-update
source/configuration/routes/views, `composer.json`, `composer.lock`, complete
production `vendor`, previous public manifest and Filament assets from the backup.
Restore the previous environment settings while preserving the same `APP_KEY`.
Restore the previous domain PHP handler and matching CLI/worker executable when
recovering the PHP 8.4 application. Use that previous CLI for recovery `--resume`.
Merely switching `SUBSCRIPTIONS_ENABLED=true` is not a full source rollback.

If rolling back to the subscription version, owners who registered during free
operation have no trial/subscription and may be locked out. Review their access
before reopening. Retain new salons/bookings and the two additive schema changes;
do not restore an older database over new transactions or drop new columns/tables.

Keep the private update helper, its manifest and migration files until recovery is
complete. Remove only the generated configuration/package/service/route cache files
listed above after source/dependency restoration, then run the helper once with
**`--resume`**. This rebuilds caches and reopens the restored source; it deliberately
does not verify new-version file hashes. Confirm the matching completed report,
remove the cron and helper, then verify login/bookings/images. Restoring old
dependencies can reintroduce their known advisories; record that recovery risk.
