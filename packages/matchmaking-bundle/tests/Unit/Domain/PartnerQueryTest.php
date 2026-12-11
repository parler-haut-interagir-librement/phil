<?php

declare(strict_types=1);

namespace Phil\MatchmakingBundle\Tests\Unit\Domain;

use Phil\Listings\Criteria;
use Phil\MatchmakingBundle\Domain\Exception\InvalidQuery;
use Phil\MatchmakingBundle\Domain\PartnerQuery;
use Phil\MatchmakingBundle\Domain\PlacePreference;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(PartnerQuery::class)]
#[CoversClass(InvalidQuery::class)]
#[UsesClass(PlacePreference::class)]
final class PartnerQueryTest extends TestCase
{
    public function testAQueryShowsTwentyPartnersByDefault(): void
    {
        self::assertSame(20, new PartnerQuery(Criteria::of(), PlacePreference::online())->limit);
    }

    #[TestWith([1])]
    #[TestWith([100])]
    public function testTheLimitIsKeptWithinBounds(int $limit): void
    {
        self::assertSame($limit, new PartnerQuery(Criteria::of(), PlacePreference::online(), $limit)->limit);
    }

    #[TestWith([0])]
    #[TestWith([101])]
    public function testALimitOutOfBoundsIsRefused(int $limit): void
    {
        $this->expectExceptionObject(InvalidQuery::because(\sprintf('A search shows 1 to 100 partners; %d is out of bounds.', $limit)));

        new PartnerQuery(Criteria::of(), PlacePreference::online(), $limit);
    }
}
