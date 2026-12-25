<?php

declare(strict_types=1);

namespace Phil\MatchmakingBundle\Application;

use DateInterval;
use Phil\Listings\Contract\BlockList;
use Phil\Listings\MemberId;
use Phil\MatchmakingBundle\Domain\ContactCode;
use Phil\MatchmakingBundle\Domain\ContactExchange;
use Phil\MatchmakingBundle\Domain\Contract\ContactExchanges;
use Phil\MatchmakingBundle\Domain\Contract\Participation;
use Phil\MatchmakingBundle\Domain\Event\ContactsExchanged;
use Phil\MatchmakingBundle\Domain\Exception\ExchangeRefused;
use Phil\MatchmakingBundle\Domain\Exception\IdentifierTaken;
use Phil\MatchmakingBundle\Domain\Exception\InvalidContactCode;
use Phil\MatchmakingBundle\Domain\Exception\InvalidQuery;
use Phil\MatchmakingBundle\Domain\Exception\ParticipationRefused;
use Phil\MatchmakingBundle\Domain\Exception\UnknownExchange;
use Phil\MatchmakingBundle\Domain\ExchangeId;
use Psr\Clock\ClockInterface;
use Psr\EventDispatcher\EventDispatcherInterface;

/**
 * Swapping contacts by QR code, as at a meetup: a member shows a code that offers their contact — showing it is their
 * consent —, another scans it and confirms, which is theirs. Only then may each see the other's contact.
 *
 * The code is the signed address of the application's page that reads it ({@see ContactCodeSigner}); the application
 * renders it as a QR image and asks the scanner to confirm before calling {@see self::exchange()}; which contact
 * details it then shows is its own. Either member may forget the exchange
 * at any time. It keeps no state between calls and is safe in a long-running worker.
 */
final readonly class ContactCards
{
    public const int MAX_CODE_MINUTES = 1_440;

    public const int MAX_LISTED = 100;

    /**
     * @throws InvalidQuery when the lifetime of a code is out of bounds
     */
    public function __construct(
        private ContactExchanges $exchanges,
        private Participation $participation,
        private BlockList $blocks,
        private EventDispatcherInterface $events,
        private ClockInterface $clock,
        private ContactCodeSigner $codes,
        private int $codeMinutes = 15,
    ) {
        if ($codeMinutes < 1 || $codeMinutes > self::MAX_CODE_MINUTES) {
            throw InvalidQuery::because(\sprintf('A contact code lives 1 to %d minutes; %d is out of bounds.', self::MAX_CODE_MINUTES, $codeMinutes));
        }
    }

    /**
     * The code that offers the member's contact until it expires, to show as a QR image.
     *
     * @throws ParticipationRefused
     */
    public function offer(MemberId $member): string
    {
        $this->expectParticipant($member);

        return $this->codes->sign(ContactCode::offeredBy($member, $this->clock->now()->add(new DateInterval(\sprintf('PT%dM', $this->codeMinutes)))));
    }

    /**
     * The scanner confirms the exchange the scanned code offers. Scanning the same member again gives back the
     * exchange they already share.
     *
     * @throws InvalidContactCode
     * @throws ParticipationRefused
     * @throws ExchangeRefused      when the code is the scanner's own, or one of them blocked the other
     * @throws IdentifierTaken      when an exchange between other members already has the identifier
     */
    public function exchange(string $code, ExchangeId $id, MemberId $scanner): ContactExchange
    {
        $offerer = $this->codes->verify($code)->member;

        if ($offerer->equals($scanner)) {
            throw ExchangeRefused::because('A member does not exchange contacts with themselves.');
        }

        $this->expectParticipant($scanner);
        $this->expectParticipant($offerer);

        // The same refusal for a block either way, so that the scanner cannot tell who blocked whom.
        if ($this->blocks->isBlocked($offerer, $scanner)) {
            throw ExchangeRefused::because('These members cannot exchange contacts.');
        }

        $existing = $this->exchanges->between($offerer, $scanner);

        if ($existing instanceof ContactExchange) {
            return $existing;
        }

        $exchange = ContactExchange::between($id, $offerer, $scanner, $this->clock->now());

        if (!$this->exchanges->add($exchange)) {
            // Two scans of the same pair at the same instant share the exchange kept first.
            return $this->exchanges->between($offerer, $scanner) ?? throw IdentifierTaken::for($id->value);
        }

        $this->events->dispatch(new ContactsExchanged($id->value, $offerer->value, $scanner->value));

        return $exchange;
    }

    /**
     * Whether the viewer may see the other member's contact: they exchanged, and neither blocked the other since.
     */
    public function mayShowContact(MemberId $viewer, MemberId $other): bool
    {
        return !$viewer->equals($other)
            && $this->exchanges->between($viewer, $other) instanceof ContactExchange
            && !$this->blocks->isBlocked($viewer, $other);
    }

    /**
     * The member keeps a note on their partner in the exchange, that only they read; a blank note removes it.
     *
     * @throws UnknownExchange
     * @throws ExchangeRefused when the member is not part of the exchange, or the note is too long
     */
    public function annotate(ExchangeId $id, MemberId $member, string $note): ContactExchange
    {
        $exchange = $this->get($id)->annotated($member, $note);
        $this->exchanges->save($exchange);

        return $exchange;
    }

    /**
     * Either member forgets the exchange, for both: neither sees the other's contact any longer.
     *
     * @throws UnknownExchange
     * @throws ExchangeRefused when the member is not part of the exchange
     */
    public function forget(ExchangeId $id, MemberId $member): void
    {
        $exchange = $this->get($id);

        if (!$exchange->involves($member)) {
            throw ExchangeRefused::because(\sprintf('The member "%s" is not part of this exchange.', $member->value));
        }

        $this->exchanges->delete($id);
    }

    /**
     * The member's exchanges, newest first.
     *
     * @return list<ContactExchange>
     *
     * @throws InvalidQuery when the limit is out of bounds
     */
    public function exchangesOf(MemberId $member, int $limit = 20): array
    {
        if ($limit < 1 || $limit > self::MAX_LISTED) {
            throw InvalidQuery::because(\sprintf('A list shows 1 to %d exchanges; %d is out of bounds.', self::MAX_LISTED, $limit));
        }

        $exchanges = [];

        foreach ($this->exchanges->of($member, $limit) as $exchange) {
            if ($exchange->involves($member)) {
                $exchanges[] = $exchange;
            }

            if (\count($exchanges) === $limit) {
                break;
            }
        }

        return $exchanges;
    }

    private function get(ExchangeId $id): ContactExchange
    {
        return $this->exchanges->get($id) ?? throw UnknownExchange::for($id);
    }

    private function expectParticipant(MemberId $member): void
    {
        if (!$this->participation->allows($member)) {
            throw ParticipationRefused::for($member);
        }
    }
}
