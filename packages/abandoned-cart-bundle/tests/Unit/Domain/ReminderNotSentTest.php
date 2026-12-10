<?php

declare(strict_types=1);

namespace Phil\AbandonedCartBundle\Tests\Unit\Domain;

use Phil\AbandonedCartBundle\Domain\Exception\ReminderNotSent;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

#[CoversClass(ReminderNotSent::class)]
final class ReminderNotSentTest extends TestCase
{
    public function testItKeepsItsReasonAndItsCause(): void
    {
        $cause = new RuntimeException('Connection refused.');
        $exception = ReminderNotSent::because('The mail server is out of reach.', $cause);

        self::assertSame('The mail server is out of reach.', $exception->getMessage());
        self::assertSame($cause, $exception->getPrevious());
        self::assertSame(0, $exception->getCode());
    }
}
