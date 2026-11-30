<?php

use Illuminate\Contracts\Console\Kernel;

// Private CLI-only daily backup for the documented split cPanel layout.
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

umask(0077);
$appPath = '/home/limachlk/bookmystyle';
$publicPath = '/home/limachlk/public_html/bookmystyle.limach.lk';
$backupPath = '/home/limachlk/bookmystyle-backups';
$work = null;
$lock = null;

function runBackupProcess(array $command): void
{
    // Discard tool diagnostics because database/archive errors may contain private data.
    $process = proc_open($command, [0 => ['file', '/dev/null', 'r'], 1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $pipes);
    if (! is_resource($process) || proc_close($process) !== 0) {
        throw new RuntimeException('Backup tool failed; existing backups retained.');
    }
}

try {
    if (! is_dir($backupPath) && ! mkdir($backupPath, 0700, true)) {
        throw new RuntimeException('Cannot create private backup directory.');
    }
    if (is_link($backupPath) || realpath($backupPath) !== $backupPath) {
        throw new RuntimeException('Unexpected backup directory.');
    }
    $lock = fopen($backupPath.'/.lock', 'c');
    if ($lock === false) {
        throw new RuntimeException('Cannot open backup lock.');
    }
    if (! flock($lock, LOCK_EX | LOCK_NB)) {
        exit(0);
    }

    require $appPath.'/vendor/autoload.php';
    $app = require $appPath.'/bootstrap/app.php';
    $app->make(Kernel::class)->bootstrap();
    $connection = $app->make('db')->connection();
    $config = $connection->getConfig();
    if (($config['driver'] ?? null) !== 'mysql') {
        throw new RuntimeException('This backup script requires MySQL.');
    }
    if (! is_file($appPath.'/.env') || ! is_dir($publicPath)) {
        throw new RuntimeException('Expected application files are missing.');
    }

    $work = $backupPath.'/.pending-'.bin2hex(random_bytes(8));
    mkdir($work, 0700);
    $option = static fn (string $value): string => '"'.str_replace(['\\', '"', "\n", "\r"], ['\\\\', '\\"', '\\n', '\\r'], $value).'"';
    $client = "[client]\n";
    foreach (['host' => 'host', 'port' => 'port', 'username' => 'user', 'password' => 'password', 'unix_socket' => 'socket'] as $key => $setting) {
        if (isset($config[$key]) && $config[$key] !== '') {
            $client .= $setting.'='.$option((string) $config[$key])."\n";
        }
    }
    if (file_put_contents($work.'/client.cnf', $client) === false) {
        throw new RuntimeException('Cannot prepare database backup.');
    }
    runBackupProcess(['mysqldump', '--defaults-extra-file='.$work.'/client.cnf', '--single-transaction', '--quick', '--skip-lock-tables', '--no-tablespaces', '--result-file='.$work.'/database.sql', '--', $connection->getDatabaseName()]);
    if (! is_file($work.'/database.sql') || filesize($work.'/database.sql') === 0) {
        throw new RuntimeException('Database backup is empty.');
    }
    unlink($work.'/client.cnf');

    // Backups are outside both source trees, preventing recursive archive growth.
    runBackupProcess(['tar', '-czf', $work.'/backup.tar.gz',
        '--exclude=bookmystyle/.git', '--exclude=bookmystyle/.local',
        '--exclude=bookmystyle/node_modules', '--exclude=bookmystyle/storage/logs',
        '-C', $work, 'database.sql',
        '-C', dirname($appPath), basename($appPath),
        '-C', dirname($publicPath), basename($publicPath)]);
    runBackupProcess(['tar', '-tzf', $work.'/backup.tar.gz']);
    $archive = $backupPath.'/bookmystyle-'.gmdate('Ymd-His').'-'.bin2hex(random_bytes(3)).'.tar.gz';
    if (! rename($work.'/backup.tar.gz', $archive)) {
        throw new RuntimeException('Cannot finalize backup.');
    }

    // Retain the latest 72 hours. Only this script's completed archives are eligible.
    $cutoff = time() - 3 * 86400;
    foreach (new DirectoryIterator($backupPath) as $file) {
        if (! $file->isLink() && $file->isFile()
            && preg_match('/^bookmystyle-\d{8}-\d{6}-[a-f0-9]{6}\.tar\.gz$/D', $file->getFilename())
            && $file->getMTime() < $cutoff) {
            if (! unlink($file->getPathname())) {
                throw new RuntimeException('Backup completed, but an expired backup could not be removed.');
            }
        }
    }
    echo gmdate('c')." Backup completed; three-day retention applied.\n";
} catch (Throwable $exception) {
    fwrite(STDERR, gmdate('c')." Backup failed or cleanup incomplete; inspect private hosting configuration and disk space.\n");
    $failed = true;
} finally {
    if ($work !== null && is_dir($work)) {
        foreach (['client.cnf', 'database.sql', 'backup.tar.gz'] as $name) {
            if (is_file($work.'/'.$name)) {
                unlink($work.'/'.$name);
            }
        }
        rmdir($work);
    }
    if (is_resource($lock)) {
        flock($lock, LOCK_UN);
        fclose($lock);
    }
}
exit(isset($failed) ? 1 : 0);
