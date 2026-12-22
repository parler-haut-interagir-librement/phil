<?php

declare(strict_types=1);

namespace Phil\OwnershipTransfer\Tests\Benchmark;

use Phil\Bench\Attribute\Groups;
use Phil\OwnershipTransfer\InMemoryOwnerRegistry;
use Phil\OwnershipTransfer\InMemoryOwnershipTransferStore;
use Phil\OwnershipTransfer\NamedAdministrators;
use Phil\OwnershipTransfer\OwnershipTransfers;
use Phil\OwnershipTransfer\ResourceRef;
use Symfony\Component\Clock\MockClock;

/**
 * What the pages ask most, over the in-memory store, so that the library's own work shows: the offers waiting for a
 * member, shown on each page it visits, among a thousand offers; and an offer made then accepted, the whole round trip.
 */
#[Groups('ownership-transfer')]
final class OwnershipTransfersBench
{
    private readonly OwnershipTransfers $transfers;

    private readonly InMemoryOwnerRegistry $owners;

    private int $round = 0;

    public function __construct()
    {
        $this->owners = new InMemoryOwnerRegistry();
        $this->transfers = new OwnershipTransfers(new InMemoryOwnershipTransferStore(), $this->owners, new MockClock('2026-12-05 10:00:00'), null, new NamedAdministrators(['admin']));

        // A thousand groups offered to twenty members, fifty each.
        for ($i = 1; $i <= 1000; ++$i) {
            $group = new ResourceRef('group', (string) $i);
            $this->owners->own($group, 'owner');
            $this->transfers->offer($group, 'owner', 'member-'.($i % 20), 'editor');
        }
    }

    public function benchOffersWaitingForAMember(): void
    {
        $this->transfers->offersTo('member-7');
    }

    public function benchOfferThenAccept(): void
    {
        $page = new ResourceRef('page', (string) ++$this->round);
        $this->owners->own($page, 'ana');
        $offer = $this->transfers->offer($page, 'ana', 'bob', 'viewer');
        $this->transfers->accept($offer->id, 'bob');
    }
}
