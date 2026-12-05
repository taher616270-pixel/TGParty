<?php

declare(strict_types=1);

/*
 * Runtime-only Redis reachability probe for the Octane container.
 * The caller wraps this script in a hard 5-second process timeout. Never print
 * REDIS_URL, passwords, or other connection credentials to the deployment log.
 */

require __DIR__ . '/../vendor/autoload.php';

$app = require_once __DIR__ . '/../bootstrap/app.php';
$kernel = $app->make(Illuminate\\Contracts\\Console\\Kernel::class);
$kernel->bootstrap();

$host = (string) config('database.redis.default.host', '');

if ($host === '') {
    fwrite(STDERR, "[redis-preflight] Redis is not configured.\\n");
    exit(1);
}

try {
    $pong = Illuminate\\Support\\Facades\\Redis::connection('default')->ping();

    if ($pong === false || $pong === null) {
        throw new RuntimeException('Redis did not return PONG.');
    }

    fwrite(STDOUT, "[redis-preflight] Redis connection succeeded.\\n");
    exit(0);
} catch (Throwable $exception) {
    fwrite(
        STDERR,
        '[redis-preflight] Redis is unreachable ('
            . get_class($exception)
            . '). Runtime will use file cache/sessions.\\n'
    );
    exit(1);
}
