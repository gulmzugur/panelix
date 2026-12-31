<?php

declare(strict_types=1);

namespace App\Module\Panel\Service;

final class ReleaseState
{
    public const ACTIVE = ['verifying', 'downloading', 'backup', 'installing'];

    public static function current(): string
    {
        $status = trim((string) @file_get_contents('/opt/panelix/update/status'));
        if (!in_array($status, self::ACTIVE, true)) {
            return in_array($status, ['completed', 'failed', 'verified'], true) ? $status : '';
        }

        // A terminated worker can leave a stale status file.
        $lock = @fopen('/run/lock/panelix-update.lock', 'r');
        if (!$lock) {
            return is_file('/run/lock/panelix-update.lock') ? $status : 'failed';
        }
        try {
            return flock($lock, LOCK_SH | LOCK_NB) ? 'failed' : $status;
        } finally {
            fclose($lock);
        }
    }
}
