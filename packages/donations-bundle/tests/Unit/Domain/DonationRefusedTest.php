<?php

declare(strict_types=1);

namespace Phil\DonationsBundle\Tests\Unit\Domain;

use Phil\DonationsBundle\Domain\Exception\DonationRefused;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(DonationRefused::class)]
final class DonationRefusedTest extends TestCase
{
    public function testTheReason(): void
    {
        self::assertSame('No.', DonationRefused::because('No.')->getMessage());
    }

    public function testAnExcerptKeepsTheFirstEightyCharacters(): void
    {
        self::assertSame('Z'.str_repeat('é', 79), DonationRefused::excerpt('Z'.str_repeat('é', 99)));
        self::assertSame('general', DonationRefused::excerpt('general'));
    }
}
