<?php

declare(strict_types=1);

namespace Phil\HttpCacheTagsBundle\Tests\Functional\App;

use Phil\HttpCacheTagsBundle\Application\CacheContext;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * The visitor's currency, from a cookie the shop sets: Canadian dollars by default.
 */
final readonly class CurrencyContext implements CacheContext
{
    public function __construct(
        private RequestStack $requests,
    ) {
    }

    public function name(): string
    {
        return 'currency';
    }

    public function values(): array
    {
        return ['CAD', 'USD'];
    }

    public function current(): string
    {
        return $this->requests->getMainRequest()?->cookies->getString('currency', 'CAD') ?? 'CAD';
    }
}
