<?php

// Sent over standard input so the first deployment can check the old
// installation before copying the new release. Never print database values.
use Illuminate\Contracts\Console\Kernel;

try {
    [, $phase, $approved, $manifest] = $argv;
    require getcwd().'/vendor/autoload.php';
    $app = require getcwd().'/bootstrap/app.php';
    $app->make(Kernel::class)->bootstrap();

    if (! $app->environment('production') || $app['config']->get('app.maintenance.driver') !== 'file'
        || $app->isDownForMaintenance() !== ($phase !== 'before')) {
        throw new RuntimeException('Unexpected application environment or maintenance state.');
    }

    $migrator = $app['migrator'];
    if (! $migrator->repositoryExists()) {
        throw new RuntimeException('A configured application with a migration ledger is required.');
    }
    $files = explode(',', $manifest);
    if ($phase !== 'before' && array_keys($migrator->getMigrationFiles($app->databasePath('migrations'))) !== $files) {
        throw new RuntimeException('Transferred migrations differ from the release.');
    }
    $pending = array_diff($files, $migrator->getRepository()->getRan());
    if ($phase === 'before' && str_starts_with($approved, 'reviewed:')) {
        $reviewed = explode(',', substr($approved, strlen('reviewed:')));
        if (array_diff($pending, $reviewed)) {
            echo 'Automatic release stopped. Pending migrations need review: '.implode(',', array_diff($pending, $reviewed))."\n";
            exit(1);
        }
        echo $pending ? implode(',', $pending) : 'none';
        exit(0);
    }
    if (($pending ? implode(',', $pending) : 'none') !== $approved) {
        echo "The pending migration list differs from the approved list.\n";
        echo 'Pending release migrations: '.($pending ? implode(',', $pending) : 'none')."\n";
        exit(1);
    }
    if ($phase === 'after' && ! $app->configurationIsCached()) {
        throw new RuntimeException('Configuration was not cached.');
    }
} catch (Throwable $error) {
    echo "Release preflight failed. Check PHP 8.5, environment, file maintenance, migration ledger and cache.\n";
    exit(1);
}
