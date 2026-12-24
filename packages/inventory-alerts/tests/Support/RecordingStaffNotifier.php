<?php

declare(strict_types=1);

namespace Phil\InventoryAlerts\Tests\Support;

use Closure;
use Phil\InventoryAlerts\Contract\StaffNotifier;
use Phil\InventoryAlerts\LowStock\LowStockDigest;
use RuntimeException;

/**
 * Remembers the digests it is given, or fails at the one it is told to. Its hook runs
 * while a digest is sent, as another request at the same time would.
 */
final class RecordingStaffNotifier implements StaffNotifier
{
    /** @var list<LowStockDigest> */
    public array $digests = [];

    /** @var ?Closure(): mixed */
    public ?Closure $meanwhile = null;

    public function __construct(private readonly ?string $failOnLocation = null)
    {
    }

    public function notify(LowStockDigest $digest): void
    {
        if ($digest->location === $this->failOnLocation) {
            throw new RuntimeException('The mail server is down.');
        }

        $this->digests[] = $digest;
        $meanwhile = $this->meanwhile;
        $this->meanwhile = null;

        if ($meanwhile instanceof Closure) {
            $meanwhile();
        }
    }
}
