<?php

namespace App\Services\Wedding\Backup;

use Illuminate\Contracts\Debug\ShouldntReport;
use RuntimeException;

/**
 * Turns the /up health check red while the backup is overdue. Not logged: an
 * uptime monitor asks every few minutes, and wedding:backup-check alerts.
 */
class StaleBackupException extends RuntimeException implements ShouldntReport {}
