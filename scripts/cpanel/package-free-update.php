<?php

declare(strict_types=1);

// Build a cumulative upgrade from committed source plus isolated production dependencies.
if (PHP_SAPI !== 'cli') {
    exit(1);
}
ini_set('memory_limit', '768M');
$root = dirname(__DIR__, 2);
$stage = realpath($argv[1] ?? '');
$output = realpath($argv[2] ?? '');
if (! $stage || ! $output || ! str_starts_with($stage, realpath($root.'/.local').DIRECTORY_SEPARATOR)
    || ! str_starts_with($output, realpath($root.'/.local').DIRECTORY_SEPARATOR)
    || iterator_count(new FilesystemIterator($output, FilesystemIterator::SKIP_DOTS)) !== 0) {
    throw new RuntimeException('Provide isolated staging and empty output directories under .local.');
}
$git = static function (array $arguments) use ($root): string {
    $process = proc_open(array_merge(['git', '-c', 'safe.directory='.str_replace('\\', '/', $root), '-C', $root], $arguments),
        [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
    if (! is_resource($process)) {
        throw new RuntimeException('Cannot start source verification.');
    }
    fclose($pipes[0]);
    $result = stream_get_contents($pipes[1]);
    stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    if (proc_close($process) !== 0) {
        throw new RuntimeException('Git source verification failed.');
    }

    return $result;
};
if (trim($git(['status', '--porcelain', '--untracked-files=no'])) !== '') {
    throw new RuntimeException('Commit tracked source before packaging.');
}
$commit = trim($git(['rev-parse', 'HEAD']));
$sourceArchivePath = $stage.'/committed-source.zip';
$git(['archive', '--format=zip', '--output='.$sourceArchivePath, $commit]);
$sourceArchive = new ZipArchive;
if ($sourceArchive->open($sourceArchivePath) !== true) {
    throw new RuntimeException('Cannot read committed source archive.');
}
$source = static function (string $path) use ($sourceArchive): string {
    $contents = $sourceArchive->getFromName($path);
    if ($contents === false) {
        throw new RuntimeException('Committed source file missing: '.$path);
    }

    return $contents;
};
$application = [];
// Full application source handles earlier prepared updates that may not have been uploaded.
// Keep the host-specific bootstrap, environment, storage and entry points untouched.
foreach (array_filter(explode("\n", trim($git(['ls-files', 'app', 'config', 'resources', 'routes', 'database/migrations', 'database/seeders', 'artisan', 'composer.json', 'composer.lock'])))) as $path) {
    $application[$path] = $source($path);
    if (! is_file($stage.'/'.$path) || ! hash_equals(hash('sha256', $application[$path]), hash_file('sha256', $stage.'/'.$path))) {
        throw new RuntimeException('Staged source differs from committed source: '.$path);
    }
}
$installed = json_decode(file_get_contents($stage.'/vendor/composer/installed.json'), true, 512, JSON_THROW_ON_ERROR);
$locked = json_decode($application['composer.lock'], true, 512, JSON_THROW_ON_ERROR);
if (($installed['dev'] ?? true) !== false) {
    throw new RuntimeException('Staging requires production dependencies only.');
}
$versions = array_column($installed['packages'], 'version', 'name');
if (count($versions) !== count($locked['packages'])) {
    throw new RuntimeException('Unexpected installed production packages.');
}
foreach ($locked['packages'] as $package) {
    if (($versions[$package['name']] ?? null) !== $package['version']) {
        throw new RuntimeException('Production dependency versions differ from lockfile.');
    }
}
$readTree = static function (string $base, string $prefix, array $skipDirectories = []): array {
    $files = [];
    $iterator = new RecursiveCallbackFilterIterator(new RecursiveDirectoryIterator($base, FilesystemIterator::SKIP_DOTS),
        static fn ($entry) => ! in_array(str_replace('\\', '/', substr($entry->getPathname(), strlen($base) + 1)), $skipDirectories, true));
    foreach (new RecursiveIteratorIterator($iterator) as $file) {
        $relative = str_replace('\\', '/', substr($file->getPathname(), strlen($base) + 1));
        if ($file->isLink() || ! $file->isFile()) {
            throw new RuntimeException('Unexpected artifact link.');
        }
        // Composer may leave temporary downloaded archives alongside metadata.
        if (preg_match('~^composer/(tmp-|.*\.(zip|tmp)$)~', $relative)) {
            continue;
        }
        $files[$prefix.$relative] = file_get_contents($file->getPathname());
    }

    return $files;
};
$reusedGoogle = [];
$reuseEvidence = null;
if (isset($argv[3])) {
    $baseArchive = realpath($argv[3]);
    if (! $baseArchive || ! str_starts_with($baseArchive, realpath($root.'/.local').DIRECTORY_SEPARATOR)) {
        throw new RuntimeException('The reusable archive must be private and inside .local.');
    }
    $checksumFile = file_get_contents(dirname($baseArchive).'/SHA256SUMS.txt');
    if (! preg_match('~^([a-f0-9]{64})  '.preg_quote(basename($baseArchive), '~').'$~m', $checksumFile, $match)
        || ! hash_equals($match[1], hash_file('sha256', $baseArchive))) {
        throw new RuntimeException('Reusable archive checksum mismatch.');
    }
    $baseManifest = json_decode(file_get_contents(dirname($baseArchive).'/free-access-manifest.json'), true, 512, JSON_THROW_ON_ERROR);
    if (($baseManifest['source_commit'] ?? null) !== trim($git(['rev-parse', 'free-owner-access-candidate-2026-11-30^{}']))) {
        throw new RuntimeException('The reusable archive is not the verified previous candidate.');
    }
    $baseZip = new ZipArchive;
    if ($baseZip->open($baseArchive) !== true) {
        throw new RuntimeException('Cannot open reusable archive.');
    }
    $basePackages = json_decode($baseZip->getFromName('vendor/composer/installed.json'), true, 512, JSON_THROW_ON_ERROR)['packages'];
    $findGoogle = static fn (array $packages): array => array_values(array_filter($packages, fn ($package) => $package['name'] === 'google/apiclient-services'))[0] ?? [];
    $baseGoogle = $findGoogle($basePackages);
    $currentGoogle = $findGoogle($locked['packages']);
    if ($currentGoogle === [] || ($baseGoogle['version'] ?? null) !== $currentGoogle['version']
        || ($baseGoogle['source']['reference'] ?? null) !== ($currentGoogle['source']['reference'] ?? null)
        || ($baseGoogle['dist']['reference'] ?? null) !== ($currentGoogle['dist']['reference'] ?? null)) {
        throw new RuntimeException('Cannot reuse a different dependency version or source.');
    }
    for ($index = 0; $index < $baseZip->numFiles; $index++) {
        $path = $baseZip->getNameIndex($index);
        if (! str_starts_with($path, 'vendor/google/apiclient-services/')) {
            continue;
        }
        $contents = $baseZip->getFromIndex($index);
        if ($contents === false || ! isset($baseManifest['application'][$path])
            || ! hash_equals($baseManifest['application'][$path], hash('sha256', $contents))) {
            throw new RuntimeException('Reusable dependency content mismatch.');
        }
        $reusedGoogle[$path] = $contents;
    }
    $baseZip->close();
    if ($reusedGoogle === []) {
        throw new RuntimeException('Reusable dependency is empty.');
    }
    $reuseEvidence = ['package' => 'google/apiclient-services', 'version' => $currentGoogle['version'],
        'source_commit' => $baseManifest['source_commit'], 'archive_sha256' => $match[1]];
    echo 'Reused '.count($reusedGoogle)." verified unchanged Google SDK files.\n";
}
$application += $readTree($stage.'/vendor', 'vendor/', $reusedGoogle === [] ? [] : ['google/apiclient-services']) + $reusedGoogle;
$public = $readTree($stage.'/public/build', 'build/');
foreach (['css/filament', 'js/filament', 'fonts/filament', 'css/guava', 'js/guava'] as $directory) {
    if (is_dir($stage.'/public/'.$directory)) {
        $public += $readTree($stage.'/public/'.$directory, $directory.'/');
    }
}
foreach ($public as $path => $contents) {
    if (! in_array(strtolower(pathinfo($path, PATHINFO_EXTENSION)), ['json', 'css', 'js', 'woff', 'woff2', 'ttf', 'svg', 'png', 'jpg', 'webp'], true)) {
        throw new RuntimeException('Unexpected public artifact.');
    }
}
$vite = json_decode($public['build/manifest.json'], true, 512, JSON_THROW_ON_ERROR);
foreach ($vite as $entry) {
    foreach (array_merge([$entry['file']], $entry['css'] ?? [], $entry['assets'] ?? []) as $asset) {
        if (! isset($public['build/'.$asset])) {
            throw new RuntimeException('Incomplete Vite assets.');
        }
    }
}
$migrations = [];
foreach (['2026_10_29_000001_create_salon_closed_dates_table.php', '2026_10_29_000002_add_map_url_to_salons_table.php'] as $name) {
    $path = 'database/migrations/'.$name;
    $migrations[$path] = $application[$path];
}
$hashes = static fn (array $files): array => array_map(fn ($content) => hash('sha256', $content), $files);
$manifest = ['update' => 'free-owner-access-php85-2026-12-01', 'source_commit' => $commit, 'php' => '8.5',
    'reused_dependency' => $reuseEvidence,
    'subscription_baseline' => trim($git(['rev-parse', 'subscription-baseline-2026-11-30^{}'])),
    'migrations' => $hashes($migrations), 'application' => $hashes($application), 'public' => $hashes($public)];
$json = json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)."\n";
$prepare = $migrations + ['ops/update-free-access.php' => $source('deployment/cpanel/update-free-access.php'),
    'ops/free-access-manifest.json' => $json];
$checksums = '';
foreach (['01-php85-free-access-prepare.zip' => $prepare, '02-php85-free-access-application.zip' => $application, '03-php85-free-access-public.zip' => $public] as $name => $files) {
    $zip = new ZipArchive;
    if ($zip->open($output.'/'.$name, ZipArchive::CREATE | ZipArchive::EXCL) !== true) {
        throw new RuntimeException('Cannot create archive.');
    }
    foreach ($files as $path => $contents) {
        if (str_contains($path, '..') || str_starts_with($path, '/') || ! $zip->addFromString($path, $contents)) {
            throw new RuntimeException('Invalid archive path.');
        }
        $zip->setExternalAttributesName($path, ZipArchive::OPSYS_UNIX, 0100644 << 16);
    }
    if (! $zip->close()) {
        throw new RuntimeException('Cannot finish archive.');
    }
    $check = new ZipArchive;
    if ($check->open($output.'/'.$name) !== true || $check->numFiles !== count($files)) {
        throw new RuntimeException('Archive inspection failed.');
    }
    foreach ($files as $path => $contents) {
        if (! hash_equals(hash('sha256', $contents), hash('sha256', $check->getFromName($path)))) {
            throw new RuntimeException('Archive content mismatch.');
        }
    }
    $check->close();
    $checksums .= hash_file('sha256', $output.'/'.$name).'  '.$name."\n";
    echo $name.' '.filesize($output.'/'.$name).' bytes, '.count($files)." files verified.\n";
}
file_put_contents($output.'/SHA256SUMS.txt', $checksums);
file_put_contents($output.'/free-access-manifest.json', $json);
file_put_contents($output.'/READ-ME-FIRST.md', $source('deployment/cpanel/FREE-ACCESS-UPDATE.md'));
$sourceArchive->close();
echo 'Candidate source: '.$commit."\n";
