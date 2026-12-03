<?php

// Vercel serverless entry point for Laravel.
// The deployment filesystem is read-only except /tmp, so:
//  - the sqlite database lives in /tmp (migrated + seeded on cold start;
//    /tmp is per-instance and ephemeral, so demo data resets)
//  - the bootstrap cache and compiled views are written to /tmp

// Defaults for a serverless, database-less environment. Git deployments
// ignore the env block in vercel.json, so set them here too; real Vercel
// project env vars still win when present.
$defaults = [
    'APP_ENV' => 'production',
    'APP_DEBUG' => 'false',
    'LOG_CHANNEL' => 'stderr',
    'SESSION_DRIVER' => 'cookie',
    'CACHE_STORE' => 'array',
    'QUEUE_CONNECTION' => 'sync',
    'APP_MAINTENANCE_DRIVER' => 'file',
    'DB_CONNECTION' => 'sqlite',
    'DB_DATABASE' => '/tmp/database.sqlite',
    'VIEW_COMPILED_PATH' => '/tmp/storage/framework/views',
];
foreach ($defaults as $key => $value) {
    if (getenv($key) === false && empty($_SERVER[$key])) {
        putenv("$key=$value");
        $_SERVER[$key] = $value;
        $_ENV[$key] = $value;
    }
}

// The cache maintenance store defaults to the (missing) database cache table,
// so always use the file driver on serverless regardless of env overrides.
putenv('APP_MAINTENANCE_DRIVER=file');
$_SERVER['APP_MAINTENANCE_DRIVER'] = 'file';
$_ENV['APP_MAINTENANCE_DRIVER'] = 'file';

require __DIR__ . '/../vendor/autoload.php';

// Vercel sits behind a proxy; mark the request as HTTPS so Laravel
// generates https URLs without changing the app's trust config.
if (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https') {
    $_SERVER['HTTPS'] = 'on';
    $_SERVER['SERVER_PORT'] = 443;
}

@mkdir('/tmp/vercel-bootstrap/cache', 0755, true);
@mkdir('/tmp/storage/framework/views', 0755, true);
@mkdir('/tmp/storage/framework/cache', 0755, true);

$app = require __DIR__ . '/../bootstrap/app.php';
$app->useBootstrapPath('/tmp/vercel-bootstrap');

$dbPath = $_SERVER['DB_DATABASE'] ?? getenv('DB_DATABASE') ?: '/tmp/database.sqlite';

if (!file_exists($dbPath)) {
    $lock = fopen('/tmp/db-migrate.lock', 'c');
    flock($lock, LOCK_EX);
    if (!file_exists($dbPath)) {
        touch($dbPath);
        $console = $app->make(Illuminate\Contracts\Console\Kernel::class);
        $console->bootstrap();
        $console->call('migrate', ['--seed' => true, '--force' => true]);
    }
    flock($lock, LOCK_UN);
    fclose($lock);
}

$app->handleRequest(Illuminate\Http\Request::capture());
