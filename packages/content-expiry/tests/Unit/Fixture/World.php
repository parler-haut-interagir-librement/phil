<?php

declare(strict_types=1);

namespace Phil\ContentExpiry\Tests\Unit\Fixture;

use DateTimeImmutable;
use Phil\ContentBundle\Application\Publication\Publication;
use Phil\ContentBundle\Domain\ValueObject\ContentReference;
use Phil\ContentExpiry\Action\ExpiryActions;
use Phil\ContentExpiry\Contract\ContentFacts;
use Phil\ContentExpiry\Expiration;
use Phil\ContentExpiry\ExpiryPlanner;
use Phil\ContentExpiry\Freshness;
use Phil\ContentExpiry\MissedDates;
use Phil\ContentExpiry\Record\ExpiryRecord;
use Phil\ContentExpiry\Reminders;
use Phil\ContentExpiry\Reviews;
use Phil\ContentExpiry\Rule\ExpiryRule;
use Phil\ContentExpiry\Rule\ExpiryRules;
use Phil\ContentExpiry\Store\InMemoryExpiryStore;
use Phil\ContentExpiry\Visibility;
use Symfony\Component\Clock\MockClock;

/**
 * The services over records in memory and a clock that stands still, on 1 March 2027 at noon.
 */
final readonly class World
{
    public MockClock $clock;

    public InMemoryExpiryStore $store;

    public Site $site;

    public Plans $plans;

    public Rights $rights;

    public Announced $announced;

    public Logged $logged;

    public Doing $unpublish;

    public Doing $move;

    public ExpiryRules $rules;

    public ExpiryActions $actions;

    public ExpiryPlanner $planner;

    public Reviews $reviews;

    public Reminders $reminders;

    public Expiration $expiration;

    public MissedDates $missedDates;

    public Freshness $freshness;

    public Visibility $visibility;

    public function __construct(ExpiryRule ...$rules)
    {
        $this->clock = new MockClock('2027-03-01 12:00:00.250 UTC');
        $this->store = new InMemoryExpiryStore();
        $this->site = new Site();
        $this->plans = new Plans();
        $this->rights = new Rights();
        $this->announced = new Announced();
        $this->logged = new Logged();
        $this->unpublish = new Doing();
        $this->move = new Doing('move', false);
        $this->rules = new ExpiryRules(...$rules);
        $this->actions = new ExpiryActions([$this->unpublish, $this->move]);
        $this->planner = new ExpiryPlanner($this->store, $this->site, $this->plans, $this->rights, $this->rules, $this->actions, $this->clock, $this->announced, $this->logged);
        $this->reviews = new Reviews($this->store, $this->site, $this->rights, $this->rules, $this->clock, $this->announced, $this->logged);
        $this->reminders = new Reminders($this->store, $this->site, $this->clock, $this->announced, $this->logged);
        $this->expiration = new Expiration($this->store, $this->site, $this->plans, $this->actions, $this->clock, $this->announced, $this->logged);
        $this->missedDates = new MissedDates($this->store, $this->site, $this->plans, $this->clock, $this->announced, $this->logged);
        $this->freshness = new Freshness($this->store, $this->site, $this->rules, $this->clock);
        $this->visibility = new Visibility($this->store, $this->actions, $this->clock);
    }

    public static function page(string $locale = 'en', string $id = '1', string $kind = 'page'): Publication
    {
        return Publication::of(ContentReference::of($kind, $id), $locale);
    }

    public static function at(string $moment): DateTimeImmutable
    {
        return new DateTimeImmutable($moment.' UTC');
    }

    /**
     * A page online, published on 1 January 2027 at midnight unless told otherwise.
     */
    public function online(string $locale = 'en', int $version = 1, string $publishedAt = '2027-01-01 00:00:00', string $id = '1', string $kind = 'page'): Publication
    {
        $this->site->put($page = self::page($locale, $id, $kind), new ContentFacts($version, self::at($publishedAt)));

        return $page;
    }

    public function draft(string $locale = 'en', string $id = '1', string $kind = 'page'): Publication
    {
        $this->site->put($page = self::page($locale, $id, $kind), new ContentFacts(null, null, true));

        return $page;
    }

    public function record(?Publication $page = null): ?ExpiryRecord
    {
        return $this->store->find($page ?? self::page());
    }

    /**
     * The three dates of a verification: tracked, reminder, end.
     *
     * @phpstan-impure
     *
     * @return list<string|null>
     */
    public function delays(?Publication $page = null): array
    {
        $record = $this->record($page);

        return array_map(static fn (?DateTimeImmutable $at): ?string => $at?->format('Y-m-d H:i:s'), [$record?->trackedAt, $record?->remindAt, $record?->nextReviewAt]);
    }
}
