<?php

declare(strict_types=1);

namespace Phil\CommercePosBundle\Application;

use Phil\CommerceBundle\Domain\Repository\ChannelRepository;
use Phil\CommercePosBundle\Domain\Model\CashSession;
use Phil\CommercePosBundle\Domain\Repository\RegisterRepository;

/**
 * The tax zone a session sells in: its own, else its register's, else that of the register's channel.
 */
final readonly class SaleTaxZones
{
    public function __construct(
        private RegisterRepository $registers,
        private ChannelRepository $channels,
    ) {
    }

    /**
     * The zone given to the session or to its register, the channel left out.
     */
    public function ofTill(CashSession $session): ?string
    {
        return $session->taxZone ?? $this->registers->findRegister($session->register)?->taxZone();
    }

    /**
     * The zone the session sells in; `null` when nothing names one. A closed channel still gives its own:
     * `Channels::open()` would refuse a sale already paid.
     */
    public function of(CashSession $session): ?string
    {
        $channel = $this->registers->findRegister($session->register)?->channel();

        return $this->ofTill($session) ?? (null === $channel ? null : $this->channels->find($channel)?->taxZone());
    }
}
