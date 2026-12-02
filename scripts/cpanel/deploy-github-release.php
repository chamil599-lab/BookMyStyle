<?php

declare(strict_types=1);

// CLI-only installer for the already prepared private GitHub checkout.
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
ini_set('display_errors', '0');
ini_set('memory_limit', '512M');
$stage = '/home/limachlk/bookmystyle-release-03ce2a6';
$live = '/home/limachlk/bookmystyle';
$public = '/home/limachlk/public_html/bookmystyle.limach.lk';
$maintenance = false;
// Native file synchronization works on jailed hosts without rsync.
// Deletion is restricted to explicitly selected code trees; links are never followed.
$remove = static function (string $path) use (&$remove): void {
    if (is_link($path) || is_file($path)) {
        if (! unlink($path)) {
            throw new RuntimeException('Cannot remove an obsolete code entry.');
        }
    } elseif (is_dir($path)) {
        foreach (new FilesystemIterator($path, FilesystemIterator::SKIP_DOTS) as $entry) {
            $remove($entry->getPathname());
        }
        if (! rmdir($path)) {
            throw new RuntimeException('Cannot remove an obsolete code directory.');
        }
    } else {
        throw new RuntimeException('Unexpected code entry type.');
    }
};
$sync = static function (string $source, string $destination, bool $delete) use (&$sync, $remove): void {
    if (is_link($destination) || (file_exists($destination) && ! is_dir($destination))) {
        $remove($destination);
    }
    if (! is_dir($destination) && ! mkdir($destination, 0755, true)) {
        throw new RuntimeException('Cannot create a deployment directory.');
    }
    foreach (new FilesystemIterator($source, FilesystemIterator::SKIP_DOTS) as $entry) {
        $target = $destination.'/'.$entry->getFilename();
        if ($entry->isLink()) {
            $link = readlink($entry->getPathname());
            if (is_link($target) && readlink($target) === $link) {
                continue;
            }
            if (file_exists($target) || is_link($target)) {
                $remove($target);
            }
            if ($link === false || ! symlink($link, $target)) {
                throw new RuntimeException('Cannot copy a code symlink.');
            }
        } elseif ($entry->isDir()) {
            $sync($entry->getPathname(), $target, $delete);
        } elseif ($entry->isFile()) {
            if (is_link($target) || is_dir($target)) {
                $remove($target);
            }
            if (! copy($entry->getPathname(), $target)) {
                throw new RuntimeException('Cannot copy a deployment file.');
            }
            if (! chmod($target, ($entry->getPerms() & 0111) !== 0 ? 0755 : 0644)) {
                throw new RuntimeException('Cannot set deployment file permissions.');
            }
        } else {
            throw new RuntimeException('Unexpected release file type.');
        }
    }
    if ($delete) {
        foreach (new FilesystemIterator($destination, FilesystemIterator::SKIP_DOTS) as $entry) {
            $original = $source.'/'.$entry->getFilename();
            if (! file_exists($original) && ! is_link($original)) {
                $remove($entry->getPathname());
            }
        }
    }
};
$run = static function (array $command, string $cwd) use (&$maintenance): void {
    $process = proc_open($command, [0 => ['file', '/dev/null', 'r'], 1 => STDOUT, 2 => STDERR], $pipes, $cwd);
    if (! is_resource($process) || proc_close($process) !== 0) {
        throw new RuntimeException('Command failed: '.basename($command[0]).($maintenance ? '; maintenance remains active.' : ''));
    }
};
$artisan = static function (array $arguments) use ($run, $live): void {
    $run(array_merge([PHP_BINARY, '-d', 'memory_limit=512M', $live.'/artisan'], $arguments), $live);
};
try {
    if (($argv[1] ?? '') !== '--deploy-without-backup') {
        throw new RuntimeException('Usage: php scripts/cpanel/deploy-github-release.php --deploy-without-backup');
    }
    if (PHP_VERSION_ID < 80500 || PHP_VERSION_ID >= 80600 || realpath(dirname(__DIR__, 2)) !== $stage) {
        throw new RuntimeException('Run with PHP 8.5 from the expected private release checkout.');
    }
    foreach ([$live, $public, $stage] as $directory) {
        if (realpath($directory) !== $directory || ! is_writable($directory)) {
            throw new RuntimeException('Unexpected or unwritable deployment path.');
        }
    }
    foreach ([$live.'/database', $live.'/bootstrap', $live.'/bootstrap/cache', $public.'/css', $public.'/js', $public.'/fonts'] as $directory) {
        if (file_exists($directory) && realpath($directory) !== $directory) {
            throw new RuntimeException('A deployment parent directory is redirected.');
        }
    }
    if (! is_file($live.'/.env') || is_link($live.'/.env') || is_file($stage.'/.env')) {
        throw new RuntimeException('Expected a private live environment and no staging environment.');
    }
    $lock = fopen($stage.'/.deployment.lock', 'c');
    if (! $lock || ! flock($lock, LOCK_EX | LOCK_NB)) {
        throw new RuntimeException('Another deployment is running.');
    }
    $run(['git', 'diff', '--exit-code', 'HEAD', '--', 'app', 'config', 'resources', 'routes', 'database', 'composer.json', 'composer.lock', 'artisan', 'scripts/cpanel/deploy-github-release.php'], $stage);
    $run([PHP_BINARY, '/home/limachlk/bin/composer', 'check-platform-reqs', '--no-dev'], $stage);
    $installed = json_decode((string) file_get_contents($stage.'/vendor/composer/installed.json'), true, 512, JSON_THROW_ON_ERROR);
    $locked = json_decode((string) file_get_contents($stage.'/composer.lock'), true, 512, JSON_THROW_ON_ERROR);
    $versions = array_column($installed['packages'] ?? [], 'version', 'name');
    if (($installed['dev'] ?? true) !== false || count($versions) !== count($locked['packages'])) {
        throw new RuntimeException('Expected complete production-only dependencies.');
    }
    foreach ($locked['packages'] as $package) {
        if (($versions[$package['name']] ?? null) !== $package['version']) {
            throw new RuntimeException('Installed dependencies differ from the lock file.');
        }
    }
    $archive = $stage.'/03-php85-free-access-public.zip';
    if (! is_file($archive) || hash_file('sha256', $archive) !== '32bbb1e3b779b078e3b8629f997f54c8a6f071c6aa9df262defd99b9946bcebd') {
        throw new RuntimeException('The verified public assets ZIP is missing or changed.');
    }
    $zip = new ZipArchive;
    if ($zip->open($archive) !== true) {
        throw new RuntimeException('Cannot read public assets ZIP.');
    }
    for ($i = 0; $i < $zip->numFiles; $i++) {
        $name = $zip->getNameIndex($i);
        if (! is_string($name) || ! preg_match('~^(build/|css/(filament|guava)/|js/(filament|guava)/|fonts/filament/)[a-zA-Z0-9_./@-]+$~', $name)
            || str_contains($name, '..') || ! is_file($stage.'/public/'.$name)
            || hash_file('sha256', $stage.'/public/'.$name) !== hash('sha256', $zip->getFromIndex($i))) {
            throw new RuntimeException('Staged public assets failed verification.');
        }
    }
    $zip->close();
    foreach (['app', 'config', 'resources', 'routes', 'vendor', 'database/migrations', 'database/seeders'] as $directory) {
        if (! is_dir($stage.'/'.$directory) || is_link($stage.'/'.$directory)
            || (file_exists($live.'/'.$directory) && (is_link($live.'/'.$directory) || realpath($live.'/'.$directory) !== $live.'/'.$directory))) {
            throw new RuntimeException('Unexpected application directory: '.$directory);
        }
    }
    foreach (['build', 'css/filament', 'css/guava', 'js/filament', 'js/guava', 'fonts/filament'] as $directory) {
        if (! is_dir($stage.'/public/'.$directory)
            || (file_exists($public.'/'.$directory) && realpath($public.'/'.$directory) !== $public.'/'.$directory)) {
            throw new RuntimeException('Unexpected public asset directory.');
        }
    }
    $preserved = [];
    foreach ([$live.'/bootstrap/app.php', $public.'/index.php', $public.'/.htaccess'] as $path) {
        if (! is_file($path)) {
            throw new RuntimeException('A hosted entry point is missing.');
        }
        $preserved[$path] = hash_file('sha256', $path);
    }
    echo "Preflight passed. Starting deployment without a backup, as requested.\n";
    $artisan(['down', '--retry=60']);
    $maintenance = true;
    $environment = file_get_contents($live.'/.env');
    if ($environment === false) {
        throw new RuntimeException('Cannot read private environment.');
    }
    foreach (['SUBSCRIPTIONS_ENABLED', 'SUBSCRIPTION_REMINDERS_ENABLED'] as $key) {
        $environment = preg_replace('/^[\t ]*(?:export[\t ]+)?'.preg_quote($key, '/').'[\t ]*=.*(?:\r?\n|$)/m', '', $environment);
        $environment = rtrim($environment, "\r\n")."\n".$key."=false\n";
    }
    if (file_put_contents($live.'/.env', $environment, LOCK_EX) !== strlen($environment)) {
        throw new RuntimeException('Cannot update free-access settings.');
    }
    unset($environment);
    foreach (['app', 'config', 'resources', 'routes', 'vendor', 'database/migrations', 'database/seeders'] as $directory) {
        echo 'Installing '.$directory."...\n";
        $sync($stage.'/'.$directory, $live.'/'.$directory, true);
    }
    foreach (['artisan', 'composer.json', 'composer.lock'] as $file) {
        if (! copy($stage.'/'.$file, $live.'/'.$file)) {
            throw new RuntimeException('Cannot copy application metadata.');
        }
    }
    foreach (['build', 'css/filament', 'css/guava', 'js/filament', 'js/guava', 'fonts/filament'] as $directory) {
        // Retain old hashed assets and never synchronize public storage.
        if (! is_dir($public.'/'.$directory) && ! mkdir($public.'/'.$directory, 0755, true)) {
            throw new RuntimeException('Cannot create asset directory.');
        }
        $sync($stage.'/public/'.$directory, $public.'/'.$directory, false);
    }
    foreach (['config.php', 'packages.php', 'services.php', 'routes-v7.php'] as $file) {
        $path = $live.'/bootstrap/cache/'.$file;
        if (is_file($path) && ! unlink($path)) {
            throw new RuntimeException('Cannot clear a generated cache file.');
        }
    }
    $artisan(['package:discover']);
    foreach (['2026_10_29_000001_create_salon_closed_dates_table.php', '2026_10_29_000002_add_map_url_to_salons_table.php'] as $migration) {
        $artisan(['migrate', '--force', '--path=database/migrations/'.$migration]);
    }
    foreach (['config:cache', 'route:cache', 'view:cache'] as $command) {
        $artisan([$command]);
    }
    $config = require $live.'/bootstrap/cache/config.php';
    if (($config['subscriptions']['enabled'] ?? null) !== false || ($config['operations']['subscription_reminders_enabled'] ?? null) !== false) {
        throw new RuntimeException('Compiled free-access configuration failed verification.');
    }
    foreach ($preserved as $path => $hash) {
        if (hash_file('sha256', $path) !== $hash) {
            throw new RuntimeException('A hosted entry point changed unexpectedly.');
        }
    }
    $artisan(['queue:restart']);
    $artisan(['up']);
    $maintenance = false;
    echo "DEPLOYMENT COMPLETED. Verify homepage, owner/admin login, uploads, booking and Android access.\n";
} catch (Throwable $error) {
    fwrite(STDERR, 'STOPPED: '.$error->getMessage()."\n");
    if ($maintenance) {
        fwrite(STDERR, "The site remains in maintenance. Do not run artisan up until the failure is resolved.\n");
    }
    exit(1);
}
