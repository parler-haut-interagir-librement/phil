<?php

declare(strict_types=1);

namespace Phil\AbandonedCartBundle\Tests\Unit\Infrastructure\Privacy;

use Phil\AbandonedCartBundle\Domain\EmailAddress;
use Phil\AbandonedCartBundle\Infrastructure\Privacy\SubjectIsAddress;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(SubjectIsAddress::class)]
final class SubjectIsAddressTest extends TestCase
{
    public function testAnAddressNamesItselfAndAnythingElseNobody(): void
    {
        $addresses = new SubjectIsAddress();

        self::assertEquals([EmailAddress::fromString('Ann@Example.org')], $addresses->addressesOf('Ann@Example.org'));
        self::assertSame([], $addresses->addressesOf('0192f3c4-7b1e-7000-8000-000000000001'));
    }
}
