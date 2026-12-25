<?php

declare(strict_types=1);

namespace Phil\ClassifiedsBundle\Application;

use Phil\ClassifiedsBundle\Application\Contract\SuspendedMembers;
use Phil\ClassifiedsBundle\Domain\AdQuery;
use Phil\ClassifiedsBundle\Domain\Category\Categories;
use Phil\ClassifiedsBundle\Domain\Category\Category;
use Phil\ClassifiedsBundle\Domain\Contract\AdRepository;
use Phil\ClassifiedsBundle\Domain\Contract\AdResponseRepository;
use Phil\ClassifiedsBundle\Domain\Exception\InvalidQuery;
use Phil\ClassifiedsBundle\Domain\Exception\UnknownAd;
use Phil\ClassifiedsBundle\Domain\Model\Ad;
use Phil\ClassifiedsBundle\Domain\PriceKind;
use Phil\Listings\Contract\BlockList;
use Phil\Listings\Criterion;
use Phil\Listings\ListingId;
use Phil\Listings\ListingKind;
use Phil\Listings\ListingStatus;
use Phil\Listings\Location;
use Phil\Listings\MemberId;
use Phil\Money\Currency;
use Phil\Money\Exception\MoneyException;
use Phil\Money\Money;
use Psr\Clock\ClockInterface;

/**
 * Reads the ads: the page of one, the searches, those of a member, those that wait for a moderator.
 */
final readonly class AdBoard
{
    /** The most visible ads one search reads, so that its cost stays bounded however many are posted. */
    public const int MAX_SCANNED = 1_000;

    public const int MAX_RESULTS = 100;

    public const string WORDS = 'q';

    /**
     * @param list<string> $currencies ISO 4217 codes; the first is that of a search that names none
     */
    public function __construct(
        private AdRepository $ads,
        private AdResponseRepository $responses,
        private Categories $categories,
        private ListingKind $kind,
        private BlockList $blocks,
        private ClockInterface $clock,
        private array $currencies,
        private ?SuspendedMembers $suspended = null,
    ) {
    }

    /**
     * The ad as the visitor may see it: always their own; else one that is visible or was just closed, whose author is
     * neither suspended nor blocked. A member whose response was accepted still sees it once it is closed or expired.
     *
     * @throws UnknownAd
     */
    public function show(ListingId $id, ?MemberId $viewer = null): Ad
    {
        $ad = $this->any($id);

        if ($viewer instanceof MemberId && $ad->author === $viewer->value) {
            return $ad;
        }

        $shown = $ad->isShownAt($this->clock->now())
            || ($viewer instanceof MemberId
                && \in_array($ad->status(), [ListingStatus::Published, ListingStatus::Expired, ListingStatus::Closed], true)
                && $this->responses->hasAccepted($id, $viewer));

        return $shown && $this->isOpenTo(MemberId::of($ad->author), $viewer) ? $ad : throw UnknownAd::withId($id);
    }

    /**
     * The ad of its author, whatever its status.
     *
     * @throws UnknownAd
     */
    public function own(ListingId $id, MemberId $author): Ad
    {
        $ad = $this->any($id);

        return $ad->author === $author->value ? $ad : throw UnknownAd::withId($id);
    }

    /**
     * The ad for the team, whatever its status.
     *
     * @throws UnknownAd
     */
    public function any(ListingId $id): Ad
    {
        $ad = $this->ads->get($id);

        return $ad instanceof Ad && $ad->kind === $this->kind->value ? $ad : throw UnknownAd::withId($id);
    }

    /**
     * Where it is, as the visitor may see it: whole for the author and for a member the author accepted, the area alone
     * for anyone else.
     */
    public function location(Ad $ad, ?MemberId $viewer = null): Location
    {
        $listing = $ad->listing();

        return $viewer instanceof MemberId
            ? $listing->locationFor($viewer, $this->responses->hasAccepted($listing->id, $viewer))
            : $listing->location->approximate();
    }

    /**
     * Reads the query string of a search form, as PHP decodes it: `category`; `price`, one kind or a list; `min` and
     * `max`, decimal amounts in `currency`; `area`; `mail`, `0` to leave out what is only sent by mail; `event`; `q`,
     * words; and `field[<key>]`, a field of the category. An empty value asks for nothing, an unknown key is ignored, an
     * unknown value refused.
     *
     * @param array<array-key, mixed> $query
     *
     * @throws InvalidQuery
     */
    public function read(array $query): AdQuery
    {
        $category = $this->category($query);
        $currency = $this->currency($query);
        $mail = $this->text($query, 'mail');

        return AdQuery::of(
            $category?->key,
            $this->prices($query['price'] ?? []),
            $this->amount($query, 'min', $currency),
            $this->amount($query, 'max', $currency),
            $this->fields($category, $query['field'] ?? []),
            $this->text($query, 'area'),
            match ($mail) {
                null, '1' => true,
                '0' => false,
                default => throw InvalidQuery::because('"mail" is 0 or 1.'),
            },
            $this->text($query, 'event'),
            $this->text($query, self::WORDS),
        );
    }

    /**
     * The visible ads that meet the query, newest first; for a member, never one whose author and the member blocked
     * each other.
     *
     * @throws InvalidQuery when the page is out of bounds
     */
    public function search(AdQuery $query, ?MemberId $viewer = null, int $limit = 20, int $offset = 0): AdPage
    {
        $this->expectPage($limit, $offset);
        $now = $this->clock->now();
        $read = $this->ads->visible($this->kind, $query, $now, self::MAX_SCANNED + 1);
        $open = [];
        $found = [];

        foreach (\array_slice($read, 0, self::MAX_SCANNED) as $ad) {
            if ($ad->kind !== $this->kind->value || !$ad->isVisibleAt($now) || !$query->admits($ad->listing(), $ad->details()->description)) {
                continue;
            }

            if (!($open[$ad->author] ??= $this->isOpenTo(MemberId::of($ad->author), $viewer))) {
                continue;
            }

            $found[] = $ad;

            if (\count($found) > $offset + $limit) {
                return new AdPage(\array_slice($found, $offset, $limit), true, false);
            }
        }

        return new AdPage(\array_slice($found, $offset, $limit), false, \count($read) > self::MAX_SCANNED);
    }

    /**
     * The ads of the member, whatever their status, newest first.
     *
     * @return list<Ad>
     *
     * @throws InvalidQuery
     */
    public function ofAuthor(MemberId $author, int $limit = 50, int $offset = 0): array
    {
        $this->expectPage($limit, $offset);

        return $this->ads->ofAuthor($this->kind, $author, $limit, $offset);
    }

    /**
     * The ads that wait for a moderator, pending or hidden by reports, the longest wait first.
     *
     * @return list<Ad>
     *
     * @throws InvalidQuery
     */
    public function awaitingReview(int $limit = 50, int $offset = 0): array
    {
        $this->expectPage($limit, $offset);

        return $this->ads->awaitingReview($this->kind, $limit, $offset);
    }

    private function isOpenTo(MemberId $author, ?MemberId $viewer): bool
    {
        return true !== $this->suspended?->isSuspended($author)
            && (!$viewer instanceof MemberId || $viewer->equals($author) || !$this->blocks->isBlocked($author, $viewer));
    }

    private function expectPage(int $limit, int $offset): void
    {
        if ($limit < 1 || $limit > self::MAX_RESULTS || $offset < 0) {
            throw InvalidQuery::because(\sprintf('A page holds 1 to %d ads, and starts at the first or after.', self::MAX_RESULTS));
        }
    }

    /**
     * @param array<array-key, mixed> $query
     */
    private function category(array $query): ?Category
    {
        $key = $this->text($query, AdQuery::CATEGORY);

        return null === $key ? null : ($this->categories->find($key) ?? throw InvalidQuery::because('The site has no such category.'));
    }

    /**
     * @param array<array-key, mixed> $query
     */
    private function currency(array $query): Currency
    {
        $code = $this->text($query, 'currency') ?? $this->currencies[0] ?? '';

        return \in_array($code, $this->currencies, true) ? Currency::of($code) : throw InvalidQuery::because('The site takes no price in this currency.');
    }

    /**
     * @param array<array-key, mixed> $query
     */
    private function amount(array $query, string $key, Currency $currency): ?Money
    {
        $amount = $this->text($query, $key);

        try {
            return null === $amount ? null : Money::ofDecimal($amount, $currency);
        } catch (MoneyException) {
            throw InvalidQuery::because(\sprintf('"%s" is a decimal amount, such as "12.50".', $key));
        }
    }

    /**
     * @return list<PriceKind>
     */
    private function prices(mixed $values): array
    {
        $prices = [];
        $values = \is_array($values) ? $values : [$values];

        if (\count($values) > \count(PriceKind::cases())) {
            throw InvalidQuery::because('A search names each kind of price once.');
        }

        foreach ($values as $value) {
            if ('' !== $value) {
                $prices[] = (\is_string($value) ? PriceKind::tryFrom($value) : null) ?? throw InvalidQuery::because('A search asks for a kind of price the site does not know.');
            }
        }

        return $prices;
    }

    /**
     * @return list<Criterion>
     */
    private function fields(?Category $category, mixed $values): array
    {
        if (!\is_array($values)) {
            throw InvalidQuery::because('"field" is a list of fields.');
        }

        $criteria = [];

        foreach ($category->fields ?? [] as $key => $field) {
            $value = $values[$key] ?? null;

            if (\is_array($value)) {
                $value = array_values(array_filter($value, static fn (mixed $choice): bool => '' !== $choice));
            }

            if (!\in_array($value, [null, '', []], true)) {
                $criteria[] = $field->wanted($value) ?? throw InvalidQuery::because(\sprintf('The field "%s" does not take this value.', $key));
            }
        }

        return $criteria;
    }

    /**
     * @param array<array-key, mixed> $query
     */
    private function text(array $query, string $key): ?string
    {
        $value = $query[$key] ?? '';

        if (!\is_string($value)) {
            throw InvalidQuery::because(\sprintf('"%s" is one text.', $key));
        }

        return '' === trim($value) ? null : $value;
    }
}
