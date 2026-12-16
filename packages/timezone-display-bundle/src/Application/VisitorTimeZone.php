<?php

declare(strict_types=1);

namespace Phil\TimezoneDisplayBundle\Application;

use DateTimeZone;
use Override;
use Phil\TimezoneDisplay\DisplayTimeZone;
use Phil\TimezoneDisplay\Exception\InvalidTimeZone;
use Phil\TimezoneDisplay\TimeZoneOffer;
use Phil\TimezoneDisplayBundle\Application\Contract\AccountTimeZoneStoreInterface;
use Phil\TimezoneDisplayBundle\Application\Contract\CurrentAccountInterface;
use Symfony\Contracts\Service\ResetInterface;

/**
 * The zone of the visitor being answered: their account's, else the event's, else the site's; and the offer of their
 * browser's zone, answered for their account.
 *
 * The account's zone is read once per request, however many times a page shows a time, and again after an answer to
 * the offer; `reset()` forgets it between the requests of a worker. An identifier no store can keep — empty or longer than
 * {@see AccountTimeZoneStoreInterface::MAX_ACCOUNT_LENGTH} bytes — is a visitor without an account.
 */
final class VisitorTimeZone implements ResetInterface
{
    /** @var array<string, array{zone: ?DateTimeZone, declined: bool}> */
    private array $accounts = [];

    public function __construct(
        private readonly DisplayTimeZone $zones,
        private readonly AccountTimeZoneStoreInterface $store,
        private readonly CurrentAccountInterface $current,
        private readonly TimeZoneOffer $offer = new TimeZoneOffer(),
    ) {
    }

    /**
     * @param DateTimeZone|null $event the zone of the event's venue or organizer, when the time is an event's
     */
    public function resolve(?DateTimeZone $event = null): DateTimeZone
    {
        $account = $this->account();

        return $this->zones->resolve(null === $account ? null : $this->kept($account)['zone'], $event);
    }

    /**
     * Whether to show the offer: only to a signed-in account that has no zone and has not declined.
     */
    public function shouldOffer(): bool
    {
        $account = $this->account();

        if (null === $account) {
            return false;
        }

        $kept = $this->kept($account);

        return $this->offer->shouldOffer($kept['zone'], $kept['declined']);
    }

    /**
     * Saves the zone the browser filled in the form the visitor sent to accept, unless the account already has one:
     * a form answered in a second tab does not replace a zone chosen since.
     *
     * @return bool whether a zone was saved; false for a visitor without an account or an account that has a zone
     *
     * @throws InvalidTimeZone when the form sent no IANA zone name
     */
    public function accept(?string $reported): bool
    {
        $zone = $this->offer->accept($reported);
        $account = $this->account();

        if (null === $account || $this->kept($account)['zone'] instanceof DateTimeZone) {
            return false;
        }

        $this->store->save($account, $zone);
        unset($this->accounts[$account]);

        return true;
    }

    /**
     * Records that the visitor declined, so that they are not asked again.
     *
     * @return bool whether a refusal was recorded; false for a visitor without an account
     */
    public function decline(): bool
    {
        $account = $this->account();

        if (null === $account) {
            return false;
        }

        $this->store->decline($account);
        unset($this->accounts[$account]);

        return true;
    }

    #[Override]
    public function reset(): void
    {
        $this->accounts = [];
    }

    private function account(): ?string
    {
        $account = $this->current->identifier();

        return null === $account || '' === $account || \strlen($account) > AccountTimeZoneStoreInterface::MAX_ACCOUNT_LENGTH ? null : $account;
    }

    /**
     * @return array{zone: ?DateTimeZone, declined: bool}
     */
    private function kept(string $account): array
    {
        return $this->accounts[$account] ??= ['zone' => $this->store->zoneOf($account), 'declined' => $this->store->hasDeclined($account)];
    }
}
