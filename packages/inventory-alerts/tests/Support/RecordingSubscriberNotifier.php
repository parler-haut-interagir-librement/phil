<?php

declare(strict_types=1);

namespace Phil\InventoryAlerts\Tests\Support;

use Closure;
use Phil\InventoryAlerts\Contract\SubscriberNotifier;
use Phil\InventoryAlerts\Subscription\Wave;
use RuntimeException;

/**
 * Remembers the waves it is given, or fails when told to. Its hook runs while a wave is sent, as
 * another request at the same time would.
 */
final class RecordingSubscriberNotifier implements SubscriberNotifier
{
    /** @var list<Wave> */
    public array $waves = [];

    /** @var ?Closure(): mixed */
    public ?Closure $meanwhile = null;

    public function __construct(private readonly bool $fail = false)
    {
    }

    public function notify(Wave $wave): void
    {
        if ($this->fail) {
            throw new RuntimeException('The mail server is down.');
        }

        $this->waves[] = $wave;
        $meanwhile = $this->meanwhile;
        $this->meanwhile = null;

        if ($meanwhile instanceof Closure) {
            $meanwhile();
        }
    }
}
