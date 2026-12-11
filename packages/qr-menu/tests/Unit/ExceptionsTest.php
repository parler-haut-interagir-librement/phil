<?php

declare(strict_types=1);

namespace Phil\QrMenu\Tests\Unit;

use Phil\QrMenu\Exception\InvalidMenu;
use Phil\QrMenu\Exception\QrMenuException;
use Phil\QrMenu\Exception\UnknownItem;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(InvalidMenu::class)]
#[CoversClass(UnknownItem::class)]
final class ExceptionsTest extends TestCase
{
    public function testAnInvalidMenuNamesThePlaceAndTheReason(): void
    {
        $exception = InvalidMenu::at('sections[0].id', 'not a string');

        self::assertInstanceOf(QrMenuException::class, $exception);
        self::assertSame('sections[0].id', $exception->path);
        self::assertSame('not a string', $exception->reason);
        self::assertSame('The menu is invalid at sections[0].id: not a string.', $exception->getMessage());
    }

    public function testAnInvalidMenuWithoutAPlace(): void
    {
        $exception = InvalidMenu::because('it is empty');

        self::assertSame('', $exception->path);
        self::assertSame('The menu is invalid: it is empty.', $exception->getMessage());
    }

    public function testAnUnknownItemNamesIt(): void
    {
        $exception = new UnknownItem('latte');

        self::assertInstanceOf(QrMenuException::class, $exception);
        self::assertSame('latte', $exception->id);
        self::assertSame('The menu has no item "latte".', $exception->getMessage());
    }
}
