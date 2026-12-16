<?php

declare(strict_types=1);

namespace Phil\DigitalDownloadsBundle\Tests\Unit\Fixture;

use Override;
use Phil\DigitalDownloadsBundle\Application\Port\Recipients;
use Phil\DigitalDownloadsBundle\Application\Recipient;

/**
 * The buyers of the tests, by order; the questions asked are kept.
 */
final class FixedRecipients implements Recipients
{
    /** @var list<array{string, ?string}> */
    public array $asked = [];

    /**
     * @param array<string, Recipient> $byOrder
     */
    public function __construct(
        private readonly array $byOrder,
    ) {
    }

    #[Override]
    public function of(string $order, ?string $customer): ?Recipient
    {
        $this->asked[] = [$order, $customer];

        return $this->byOrder[$order] ?? null;
    }
}
