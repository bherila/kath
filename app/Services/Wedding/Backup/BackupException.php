<?php

namespace App\Services\Wedding\Backup;

use Aws\Exception\AwsException;
use RuntimeException;
use Throwable;

/**
 * A backup or restore problem whose message is safe to log and send in an
 * alert: no guest data, credentials or hosts.
 */
class BackupException extends RuntimeException
{
    /**
     * Describe any failure without its raw message: a database error quotes
     * the row (guest names and emails) and a storage error quotes the URL.
     */
    public static function describe(Throwable $e): string
    {
        return match (true) {
            $e instanceof self => $e->getMessage(),
            $e instanceof AwsException => sprintf(
                '%s failed: %s (HTTP %s)',
                $e->getCommand()->getName(),
                $e->getAwsErrorCode() ?: 'no answer from storage',
                $e->getStatusCode() ?? 'none',
            ),
            default => sprintf('%s (code %s) at %s:%d', class_basename($e), $e->getCode(), basename($e->getFile()), $e->getLine()),
        };
    }
}
