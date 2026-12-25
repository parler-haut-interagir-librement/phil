<?php

declare(strict_types=1);

namespace Phil\ClassifiedsBundle\Application;

use DateTimeImmutable;
use Phil\ClassifiedsBundle\Application\Contract\HandoverEvents;
use Phil\ClassifiedsBundle\Domain\AdDetails;
use Phil\ClassifiedsBundle\Domain\Category\Categories;
use Phil\ClassifiedsBundle\Domain\EventHandover;
use Phil\ClassifiedsBundle\Domain\Exception\AdProblem;
use Phil\ClassifiedsBundle\Domain\Exception\InvalidAd;
use Phil\ClassifiedsBundle\Domain\HandoverEvent;
use Phil\ClassifiedsBundle\Domain\Place\MeetingPlaces;
use Phil\Money\Money;

/**
 * What the site takes in an ad: its categories, the currencies of its prices, its events, its meeting places.
 *
 * @internal
 */
final readonly class AdRules
{
    /**
     * @param list<string> $currencies ISO 4217 codes
     */
    public function __construct(
        private Categories $categories,
        private array $currencies,
        private MeetingPlaces $places,
        private ?HandoverEvents $events = null,
    ) {
    }

    /**
     * @throws InvalidAd
     */
    public function details(AdContent $content, DateTimeImmutable $now): AdDetails
    {
        $amount = $content->price->amount;

        if ($amount instanceof Money && !\in_array($amount->currency->code, $this->currencies, true)) {
            throw InvalidAd::because(AdProblem::CurrencyRefused, \sprintf('The site takes prices in %s.', implode(', ', $this->currencies)));
        }

        $details = AdDetails::of(
            $content->category,
            $content->description,
            $content->price,
            $content->fields,
            $this->handover($content, $now),
            $this->places->choose($content->places),
        );
        $this->categories->check($details);

        return $details;
    }

    /**
     * The older of the ages the author and the category ask for.
     */
    public function minimumAge(AdContent $content): ?int
    {
        // No age at all, null, is under any age.
        return max($this->categories->find($content->category)?->minimumAge, $content->minimumAge);
    }

    private function handover(AdContent $content, DateTimeImmutable $now): ?EventHandover
    {
        if (null === $content->eventId) {
            return [] === $content->eventHours ? null : throw InvalidAd::because(AdProblem::UnknownEvent, 'Hours are given for an event.');
        }

        $event = HandoverEvent::isId($content->eventId) ? $this->events?->find($content->eventId) : null;

        if (!$event instanceof HandoverEvent || $event->endsAt <= $now) {
            throw InvalidAd::because(AdProblem::UnknownEvent, 'There is no such event, or it is over.');
        }

        $handover = EventHandover::at($event, $content->eventHours);

        return $handover->isOver($now) ? throw InvalidAd::because(AdProblem::InvalidHours, 'The hours given are all past.') : $handover;
    }
}
