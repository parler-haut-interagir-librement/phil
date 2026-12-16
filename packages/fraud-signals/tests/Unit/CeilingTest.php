<?php

declare(strict_types=1);

namespace Phil\FraudSignals\Tests\Unit;

use Phil\FraudSignals\DomainList;
use Phil\FraudSignals\Exception\InvalidList;
use Phil\FraudSignals\IpRangeList;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;

/**
 * The default bounds of the lists, at their full size. Slow by nature, these tests cover nothing for Infection: the
 * bounds themselves are proven on small lists by IpRangeListTest and DomainListTest.
 */
#[CoversNothing]
final class CeilingTest extends TestCase
{
    public function testAnIpListHoldsTwoHundredThousandRanges(): void
    {
        $ranges = [];

        for ($i = 0; $i < IpRangeList::MAX_RANGES; ++$i) {
            $ranges[] = '10.'.($i >> 16).'.'.(($i >> 8) & 255).'.'.($i & 255);
        }

        self::assertSame(200_000, IpRangeList::fromText(implode("\n", $ranges))->count());

        $this->expectException(InvalidList::class);
        $this->expectExceptionMessageIs('The list holds more than 200000 ranges.');

        IpRangeList::fromText(implode("\n", $ranges)."\n2001:db8::1");
    }

    public function testADomainListHoldsTwoHundredThousandDomains(): void
    {
        $domains = [];

        for ($i = 0; $i < DomainList::MAX_DOMAINS; ++$i) {
            $domains[] = 'd'.$i.'.t';
        }

        self::assertSame(200_000, DomainList::fromText(implode("\n", $domains)."\nd0.t")->count());

        $this->expectException(InvalidList::class);
        $this->expectExceptionMessageIs('The list holds more than 200000 domains.');

        DomainList::fromText(implode("\n", $domains)."\nlast.t");
    }
}
