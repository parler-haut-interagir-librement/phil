<?php

declare(strict_types=1);

namespace Phil\CurrencyDisplay;

use DateTimeImmutable;
use Psr\Clock\ClockInterface;
use Symfony\Contracts\Cache\CacheInterface;
use Symfony\Contracts\Cache\ItemInterface;

/**
 * A source asked once per day asked, its answer kept in a cache pool: a page of a hundred prices costs no request.
 *
 * The rates of a past day no longer change and are kept a week; those of today are kept an hour, so that the rates a
 * bank publishes in the afternoon replace the morning's answer, which carries the previous business day's. A failure
 * of the source is not kept: the next page asks again.
 */
final readonly class DailyCachedRateSource implements ReferenceRateSource
{
    private const int TODAY = 3600;

    private const int PAST_DAY = 604_800;

    /**
     * @param string $name what tells this source apart in the pool: letters, digits, `_` and `.`, as a cache key allows
     */
    public function __construct(
        private ReferenceRateSource $source,
        private CacheInterface $cache,
        private ClockInterface $clock,
        private string $name,
    ) {
    }

    public function quotes(DateTimeImmutable $day): ReferenceQuotes
    {
        $key = $day->format('Y-m-d');

        return $this->cache->get('phil_currency_display.'.$this->name.'.'.$key, function (ItemInterface $item) use ($day, $key): ReferenceQuotes {
            $item->expiresAfter($key < $this->clock->now()->format('Y-m-d') ? self::PAST_DAY : self::TODAY);

            return $this->source->quotes($day);
        });
    }
}
