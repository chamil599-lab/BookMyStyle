<?php

declare(strict_types=1);

use App\Models\Category;
use App\Models\Department;
use App\Models\UserSubscription;
use App\Services\AccountService;
use App\Services\BookingService;
use App\Services\CatalogueManagement;
use Illuminate\Container\Container;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Facade;

if (PHP_SAPI !== 'cli') {
    exit(1);
}
if (PHP_VERSION_ID < 80500 || PHP_VERSION_ID >= 80600) {
    throw new RuntimeException('Verify this release using PHP 8.5.');
}
$root = dirname(__DIR__, 2);
$stage = realpath($argv[1] ?? '');
if (! $stage || ! str_starts_with($stage, realpath($root.'/.local').DIRECTORY_SEPARATOR)
    || is_file($stage.'/.env') || is_file($stage.'/bootstrap/cache/config.php')) {
    throw new RuntimeException('Use an isolated uncached stage without an environment file.');
}
foreach ([
    'APP_ENV' => 'testing', 'APP_DEBUG' => 'false', 'APP_URL' => 'https://bookmystyle.limach.lk',
    'APP_KEY' => 'base64:'.base64_encode(random_bytes(32)), 'DB_CONNECTION' => 'sqlite', 'DB_DATABASE' => ':memory:',
    'CACHE_STORE' => 'array', 'SESSION_DRIVER' => 'array', 'MAIL_MAILER' => 'array', 'QUEUE_CONNECTION' => 'sync',
    'SUBSCRIPTIONS_ENABLED' => 'false', 'SUBSCRIPTION_REMINDERS_ENABLED' => 'false', 'PUSH_ENABLED' => 'false',
    'BOOKING_REMINDERS_ENABLED' => 'false', 'FEATURED_CLEANUP_ENABLED' => 'false', 'BCRYPT_ROUNDS' => '4',
    'APP_CONFIG_CACHE' => 'bootstrap/cache/config.php',
    'APP_ROUTES_CACHE' => 'bootstrap/cache/routes-v7.php',
    'VIEW_COMPILED_PATH' => $stage.'/storage/framework/views',
] as $key => $value) {
    putenv($key.'='.$value);
    $_ENV[$key] = $_SERVER[$key] = $value;
}
putenv('DB_URL');
unset($_ENV['DB_URL'], $_SERVER['DB_URL']);
require $stage.'/vendor/autoload.php';
$app = require $stage.'/bootstrap/app.php';
$kernel = $app->make(Kernel::class);
$kernel->bootstrap();
$verificationFailure = static function (Throwable $error) use ($stage): never {
    foreach (['config.php', 'routes-v7.php'] as $file) {
        if (is_file($stage.'/bootstrap/cache/'.$file)) {
            unlink($stage.'/bootstrap/cache/'.$file);
        }
    }
    fwrite(STDERR, 'Isolated verification failed: '.$error->getMessage()."\n");
    exit(1);
};
set_exception_handler($verificationFailure);
if (config('database.default') !== 'sqlite' || config('database.connections.sqlite.database') !== ':memory:'
    || config('subscriptions.enabled') !== false || realpath($app->basePath()) !== $stage) {
    throw new RuntimeException('Isolated database/configuration guard failed.');
}
if ($kernel->call('migrate', ['--force' => true]) !== 0) {
    throw new RuntimeException('Isolated migrations failed.');
}
$owner = app(AccountService::class)->register(['name' => 'Release owner', 'email' => 'release-owner@example.test',
    'role' => 'owner', 'password' => 'isolated-release-password', 'password_confirmation' => 'isolated-release-password'], false);
if ($owner->is_approved || $owner->hasVerifiedEmail() || UserSubscription::count() !== 0) {
    throw new RuntimeException('Free registration rules failed.');
}
$owner->update(['email_verified_at' => now()]);
$token = $owner->createToken('isolated-verification', ['*'], now()->addMinutes(10))->plainTextToken;
$http = $app->make(Illuminate\Contracts\Http\Kernel::class);
$check = static function (string $path, int $status, bool $authenticated = false) use ($app, $http, $token): array {
    $app->make('auth')->forgetGuards();
    $headers = ['HTTP_ACCEPT' => str_starts_with($path, '/api/') ? 'application/json' : 'text/html'];
    if ($authenticated) {
        $headers['HTTP_AUTHORIZATION'] = 'Bearer '.$token;
    }
    $request = Request::create('https://bookmystyle.limach.lk'.$path, 'GET', [], [], [], $headers);
    $response = $http->handle($request);
    if ($response->getStatusCode() !== $status) {
        throw new RuntimeException('Isolated HTTP check failed: '.$path.' status '.$response->getStatusCode());
    }
    $data = json_decode($response->getContent(), true) ?? [];
    $http->terminate($request, $response);
    echo 'PASS HTTP '.$status.' '.$path."\n";

    return $data;
};
$check('/api/v1/owner/overview', 403, true);
$owner->update(['is_approved' => true]);
$catalogue = app(CatalogueManagement::class);
$salon = $catalogue->createSalon($owner->fresh(), ['name' => 'Release salon', 'owner_name' => 'Owner',
    'number_of_staff' => 1, 'open_time' => '09:00', 'close_time' => '18:00', 'show_price' => true]);
$department = Department::create(['name' => 'Hair', 'slug' => 'hair']);
$category = Category::create(['name' => 'Cut', 'department_id' => $department->id]);
$service = $catalogue->createService($owner->fresh(), ['salon_id' => $salon->id, 'title' => 'Cut', 'slug' => 'cut',
    'description' => 'Cut', 'department_id' => $department->id, 'category_id' => $category->id,
    'price' => 100, 'duration' => 30, 'status' => 'published']);
$booking = app(BookingService::class)->create(['salon_id' => $salon->id, 'service_id' => $service->id,
    'name' => 'Client', 'email' => 'client@example.test', 'phone' => '0700000000',
    'date' => today()->addDay()->format('Y-m-d'), 'time' => '10:00']);
app(BookingService::class)->changeStatus($booking, 'approved', $owner->fresh());
$overview = $check('/api/v1/owner/overview', 200, true);
if (($overview['data']['access_mode'] ?? null) !== 'free' || ! ($overview['data']['capabilities']['manage'] ?? false)) {
    throw new RuntimeException('Mobile free access contract failed.');
}
foreach (['/up' => 200, '/' => 200, '/sitemap.xml' => 200, '/filament/login' => 200, '/api/v1/catalogue/salons?per_page=1' => 200,
    '/api/auth/me' => 401] as $path => $status) {
    $check($path, $status);
}
foreach (['/api/v1/owner/bookings', '/api/v1/owner/reports', '/api/v1/owner/calendar?date='.today()->format('Y-m-d')] as $path) {
    $check($path, 200, true);
}
foreach (['config:cache', 'route:cache', 'view:cache'] as $command) {
    if ($kernel->call($command) !== 0) {
        throw new RuntimeException('Production dependency cache check failed: '.$command);
    }
    echo 'PASS '.$command."\n";
}
// Verify cached routes are used by real requests as well as being generated.
// config:cache boots a fresh application; restore the fixture application's
// container/facades so requests retain their isolated in-memory records.
Container::setInstance($app);
Facade::setFacadeApplication($app);
Facade::clearResolvedInstances();
Model::setConnectionResolver($app->make('db'));
Model::setEventDispatcher($app->make('events'));
set_exception_handler($verificationFailure);
require $stage.'/bootstrap/cache/routes-v7.php';
$check('/api/v1/owner/overview', 200, true);
$check('/filament/login', 200);
echo "PASS production-only dependencies, free registration, approval, catalogue and booking workflow.\n";
// Synthetic configuration and runtime artifacts never enter the upload archive.
foreach (['config.php', 'routes-v7.php'] as $file) {
    unlink($stage.'/bootstrap/cache/'.$file);
}
