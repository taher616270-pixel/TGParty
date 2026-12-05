<?php

declare(strict_types=1);

/**
 * Idempotently enables the already-shipped Profile feature during container
 * startup. Uses the feature installer service directly (not the Artisan
 * command), so migrations, panel slots, permissions, translations and assets
 * follow the same validated installation path. Existing data is not recreated.
 */

require dirname(__DIR__) . '/vendor/autoload.php';

$app = require dirname(__DIR__) . '/bootstrap/app.php';
$kernel = $app->make(\Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();

use App\Features\FeatureInstaller;
use App\Features\ModulesPath;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

$statusesFile = (string) config('modules.activators.file.statuses-file', base_path('modules_statuses.json'));
$installer = app(\\App\\Features\\FeatureInstaller::class, [
    'modulesPath' => \\App\\Features\\ModulesPath::get(),
    'statusesFile' => $statusesFile,
]);

try {
    $result = $installer->withLock(function () use ($installer): array {
        $plan = $installer->plan('profile');

        if ($plan['errors'] !== []) {
            throw new RuntimeException('Profile auto-enable refused by feature validation: ' . implode(' | ', $plan['errors']));
        }

        return $installer->apply($plan);
    });

    if (\\Illuminate\\Support\\Facades\\Schema::hasTable('app_features')) {
        \\Illuminate\\Support\\Facades\\DB::table('app_features')->where('slug', 'profile')->update([
            'status' => 1,
            'updated_at' => now(),
        ]);
    }

    \App\Features\ModuleStatuses::forgetCaches();
    \App\Features\FeatureRegistry::make()->refresh();
    \App\Features\PanelMenuGate::forget();

    \\Illuminate\\Support\\Facades\\Log::notice('feature.profile.auto_enabled', [
        'installed' => $result['installed'] ?? [],
        'migrated' => $result['migrated'] ?? [],
    ]);
    fwrite(STDOUT, "[startup] Profile feature is enabled and its admin-panel registrations are ready.\n");
} catch (Throwable $e) {
    \\Illuminate\\Support\\Facades\\Log::critical('feature.profile.auto_enable_failed', [
        'exception' => get_class($e),
        'reason' => mb_substr($e->getMessage(), 0, 1200),
    ]);
    fwrite(STDERR, '[startup] Profile auto-enable failed: ' . get_class($e) . ' - ' . mb_substr($e->getMessage(), 0, 1200) . "\n");
    exit(1);
}
