<?php

declare(strict_types=1);

namespace App\Module\Operation;

/**
 * Operasyon durum makinesi — queued → running → succeeded/failed/cancelled.
 * Değerler operation.status kolonuna (migration) birebir yazılır.
 */
enum Status: string
{
    case QUEUED = 'queued';
    case RUNNING = 'running';
    case SUCCEEDED = 'succeeded';
    case FAILED = 'failed';
    case CANCELLED = 'cancelled';

    /**
     * Durumu sona ermiş mi? (retry/cancel artık anlamsız)
     */
    public function finished(): bool
    {
        return match ($this) {
            Status::SUCCEEDED, Status::FAILED, Status::CANCELLED => true,
            default => false,
        };
    }
}
