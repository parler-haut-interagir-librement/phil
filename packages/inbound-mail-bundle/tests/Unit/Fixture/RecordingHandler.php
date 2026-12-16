<?php

declare(strict_types=1);

namespace Phil\InboundMailBundle\Tests\Unit\Fixture;

use Override;
use Phil\InboundMailBundle\Application\Contract\InboundMailHandlerInterface;
use Phil\InboundMailBundle\Application\Delivery;
use RuntimeException;

/**
 * Records the deliveries it is handed; throws once when told to.
 */
final class RecordingHandler implements InboundMailHandlerInterface
{
    /**
     * @var list<Delivery>
     */
    public array $deliveries = [];

    public function __construct(
        public bool $fail = false,
    ) {
    }

    #[Override]
    public function handle(Delivery $delivery): void
    {
        if ($this->fail) {
            $this->fail = false;

            throw new RuntimeException('The handler failed.');
        }

        $this->deliveries[] = $delivery;
    }
}
