<?php

declare(strict_types=1);

namespace Phil\MatchmakingBundle\Infrastructure\Memory;

use Override;
use Phil\Listings\MemberId;
use Phil\MatchmakingBundle\Domain\ContactExchange;
use Phil\MatchmakingBundle\Domain\Contract\ContactExchanges;
use Phil\MatchmakingBundle\Domain\ExchangeId;

/**
 * The exchanges of contacts in memory, for tests and demonstrations; nothing outlives the process.
 */
final class InMemoryContactExchanges implements ContactExchanges
{
    /** @var array<string, ContactExchange> */
    private array $exchanges = [];

    #[Override]
    public function add(ContactExchange $exchange): bool
    {
        if (isset($this->exchanges[$exchange->id->value]) || $this->between($exchange->offerer, $exchange->scanner) instanceof ContactExchange) {
            return false;
        }

        $this->exchanges[$exchange->id->value] = $exchange;

        return true;
    }

    #[Override]
    public function save(ContactExchange $exchange): void
    {
        $this->exchanges[$exchange->id->value] = $exchange;
    }

    #[Override]
    public function get(ExchangeId $id): ?ContactExchange
    {
        return $this->exchanges[$id->value] ?? null;
    }

    #[Override]
    public function between(MemberId $one, MemberId $other): ?ContactExchange
    {
        return array_find($this->exchanges, static fn (ContactExchange $exchange): bool => $exchange->involves($one) && $exchange->involves($other));
    }

    #[Override]
    public function of(MemberId $member, int $limit): iterable
    {
        $exchanges = array_filter($this->exchanges, static fn (ContactExchange $exchange): bool => $exchange->involves($member));
        usort($exchanges, static fn (ContactExchange $one, ContactExchange $other): int => $other->at <=> $one->at);

        return \array_slice($exchanges, 0, $limit);
    }

    #[Override]
    public function delete(ExchangeId $id): void
    {
        unset($this->exchanges[$id->value]);
    }

    public function reset(): void
    {
        $this->exchanges = [];
    }
}
