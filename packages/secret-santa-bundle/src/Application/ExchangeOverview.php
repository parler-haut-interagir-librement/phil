<?php

declare(strict_types=1);

namespace Phil\SecretSantaBundle\Application;

use DateTimeImmutable;
use Phil\SecretSantaBundle\Domain\Exchange\Delivery;

/**
 * What the organizer sees of an exchange: who takes part and who still has to give an address, never who gives to
 * whom.
 */
final readonly class ExchangeOverview
{
    /**
     * @param list<string> $participants
     * @param list<string> $withoutAddress the participants of an exchange by post who gave no address yet
     */
    public function __construct(
        public string $id,
        public array $participants,
        public Delivery $delivery,
        public ?DateTimeImmutable $addressesFrom,
        public bool $drawn,
        public array $withoutAddress,
    ) {
    }
}
