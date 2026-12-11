<?php

declare(strict_types=1);

namespace Phil\QrMenu\Tests\Unit;

use Phil\QrMenu\Availability;
use Phil\QrMenu\Exception\InvalidMenu;
use Phil\QrMenu\Variant;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(Variant::class)]
final class VariantTest extends TestCase
{
    use Prices;

    public function testAVariantIsAvailableByDefault(): void
    {
        $variant = new Variant('xl', ' Extra  large ', self::cad(2800));

        self::assertSame('xl', $variant->id);
        self::assertSame('Extra large', $variant->label);
        self::assertSame(2800, $variant->price->minorUnits);
        self::assertSame(Availability::Available, $variant->availability);
    }

    public function testItsAvailabilityChanges(): void
    {
        $variant = new Variant('xl', 'XL', self::cad(2800))->withAvailability(Availability::SoldOut);

        self::assertSame(Availability::SoldOut, $variant->availability);
        self::assertSame('xl', $variant->id);
        self::assertSame('XL', $variant->label);
        self::assertSame(2800, $variant->price->minorUnits);
    }

    public function testItsLabelHasAMaximum(): void
    {
        self::assertSame(100, mb_strlen(new Variant('a', str_repeat('é', 100), self::cad(1))->label));

        $this->expectExceptionObject(InvalidMenu::because('the label of the variant "a" is longer than 100 characters'));

        new Variant('a', str_repeat('é', 101), self::cad(1));
    }

    public function testItsIdIsChecked(): void
    {
        $this->expectExceptionObject(InvalidMenu::because('the id of a variant, "X", is not 1 to 64 lower-case letters, digits, "-" or "_"'));

        new Variant('X', 'XL', self::cad(1));
    }

    public function testItsPriceIsNotNegative(): void
    {
        $this->expectExceptionObject(InvalidMenu::because('the price of the variant "xl" is negative'));

        new Variant('xl', 'XL', self::cad(-1));
    }
}
