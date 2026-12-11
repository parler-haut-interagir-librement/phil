<?php

declare(strict_types=1);

namespace Phil\QrMenu\Tests\Unit;

use Phil\QrMenu\Allergen;
use Phil\QrMenu\Availability;
use Phil\QrMenu\Diet;
use Phil\QrMenu\Exception\InvalidMenu;
use Phil\QrMenu\Exception\UnknownItem;
use Phil\QrMenu\MenuItem;
use Phil\QrMenu\Variant;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(MenuItem::class)]
final class MenuItemTest extends TestCase
{
    use Prices;

    public function testAnItemWithItsDefaults(): void
    {
        $item = new MenuItem('latte', ' Latte ', self::cad(450));

        self::assertSame('latte', $item->id);
        self::assertSame('Latte', $item->name);
        self::assertSame(450, $item->price->minorUnits);
        self::assertSame('', $item->description);
        self::assertSame([], $item->allergens);
        self::assertSame([], $item->diets);
        self::assertSame(Availability::Available, $item->availability);
        self::assertSame([], $item->variants);
        self::assertTrue($item->isListed());
        self::assertFalse($item->isSoldOut());
    }

    public function testAllergensAndDietsAreKeptOnceInTheirOrder(): void
    {
        $item = new MenuItem(
            'pad-thai',
            'Pad thai',
            self::cad(1600),
            " Rice\nnoodles ",
            [Allergen::Peanuts, Allergen::Gluten, Allergen::Peanuts, Allergen::Molluscs],
            [Diet::Halal, Diet::Vegetarian, Diet::Halal],
        );

        self::assertSame('Rice noodles', $item->description);
        self::assertSame([Allergen::Gluten, Allergen::Peanuts, Allergen::Molluscs], $item->allergens);
        self::assertSame([Diet::Vegetarian, Diet::Halal], $item->diets);
    }

    public function testItsTextsHaveAMaximum(): void
    {
        $item = new MenuItem('a', str_repeat('é', 200), self::cad(1), str_repeat('é', 1000));

        self::assertSame(200, mb_strlen($item->name));
        self::assertSame(1000, mb_strlen($item->description));

        try {
            new MenuItem('a', str_repeat('é', 201), self::cad(1));
            self::fail('A name too long was kept.');
        } catch (InvalidMenu $invalidMenu) {
            self::assertSame('the name of the item "a" is longer than 200 characters', $invalidMenu->reason);
        }

        $this->expectExceptionObject(InvalidMenu::because('the description of the item "a" is longer than 1000 characters'));

        new MenuItem('a', 'A', self::cad(1), str_repeat('é', 1001));
    }

    public function testItsIdAndPriceAreChecked(): void
    {
        try {
            new MenuItem('A', 'A', self::cad(1));
            self::fail('A bad id was kept.');
        } catch (InvalidMenu $invalidMenu) {
            self::assertSame('the id of an item, "A", is not 1 to 64 lower-case letters, digits, "-" or "_"', $invalidMenu->reason);
        }

        $this->expectExceptionObject(InvalidMenu::because('the price of the item "a" is negative'));

        new MenuItem('a', 'A', self::cad(-1));
    }

    public function testAnItemHasAtMostFiftyVariants(): void
    {
        $variants = array_map(static fn (int $n): Variant => new Variant('v'.$n, 'V'.$n, self::cad(1)), range(1, 51));

        self::assertCount(50, new MenuItem('a', 'A', self::cad(1), variants: \array_slice($variants, 0, 50))->variants);

        $this->expectExceptionObject(InvalidMenu::because('the item "a" has more than 50 variants'));

        new MenuItem('a', 'A', self::cad(1), variants: $variants);
    }

    public function testTwoVariantsMayNotShareAnId(): void
    {
        $this->expectExceptionObject(InvalidMenu::because('the item "tee" has two variants "s"'));

        new MenuItem('tee', 'Tee', self::cad(2500), variants: [
            new Variant('s', 'Small', self::cad(2500)),
            new Variant('m', 'Medium', self::cad(2500)),
            new Variant('s', 'Small again', self::cad(2500)),
        ]);
    }

    public function testVariantsArePricedInTheItemsCurrency(): void
    {
        $this->expectExceptionObject(InvalidMenu::because('the variant "m" of the item "tee" is not priced in CAD'));

        new MenuItem('tee', 'Tee', self::cad(2500), variants: [
            new Variant('s', 'Small', self::cad(2500)),
            new Variant('m', 'Medium', self::eur(2500)),
        ]);
    }

    public function testAHiddenItemIsNotListed(): void
    {
        self::assertFalse(new MenuItem('a', 'A', self::cad(1), availability: Availability::Hidden)->isListed());
        self::assertTrue(new MenuItem('a', 'A', self::cad(1), availability: Availability::SoldOut)->isListed());
    }

    public function testAnItemWhoseVariantsAreAllHiddenIsNotListed(): void
    {
        $item = $this->tee(Availability::Hidden, Availability::Hidden);

        self::assertFalse($item->isListed());
        self::assertSame([], $item->listedVariants());
        self::assertTrue($this->tee(Availability::Hidden, Availability::SoldOut)->isListed());
    }

    public function testTheListedVariantsAreThoseNotHidden(): void
    {
        $item = $this->tee(Availability::Hidden, Availability::SoldOut, Availability::Available);

        self::assertSame(['m', 'l'], array_map(static fn (Variant $variant): string => $variant->id, $item->listedVariants()));
    }

    public function testASoldOutItemIsSoldOutWhateverItsVariants(): void
    {
        self::assertTrue(new MenuItem('a', 'A', self::cad(1), availability: Availability::SoldOut)->isSoldOut());
        self::assertTrue($this->tee(Availability::Available)->withAvailability(Availability::SoldOut)->isSoldOut());
    }

    public function testAnItemIsSoldOutWhenEveryVariantShownIs(): void
    {
        self::assertTrue($this->tee(Availability::SoldOut, Availability::SoldOut)->isSoldOut());
        self::assertTrue($this->tee(Availability::Hidden, Availability::SoldOut)->isSoldOut());
        self::assertFalse($this->tee(Availability::SoldOut, Availability::Available)->isSoldOut());
        self::assertFalse($this->tee(Availability::Available, Availability::SoldOut)->isSoldOut());
    }

    public function testAVariantIsFoundByItsId(): void
    {
        self::assertSame('Medium', $this->tee(Availability::Available, Availability::Available)->variant('m')->label);
    }

    public function testAnUnknownVariantIsNamedWithItsItem(): void
    {
        $this->expectExceptionObject(new UnknownItem('tee/xl'));

        $this->tee(Availability::Available)->variant('xl');
    }

    public function testTheAvailabilityOfOneVariantChanges(): void
    {
        $item = $this->tee(Availability::Available, Availability::Available)->withAvailability(Availability::SoldOut, 'm');

        self::assertSame(Availability::Available, $item->availability);
        self::assertSame(Availability::Available, $item->variant('s')->availability);
        self::assertSame(Availability::SoldOut, $item->variant('m')->availability);
        self::assertSame(['s', 'm'], array_map(static fn (Variant $variant): string => $variant->id, $item->variants));
    }

    public function testChangingAnUnknownVariantIsRefused(): void
    {
        $this->expectExceptionObject(new UnknownItem('tee/xl'));

        $this->tee(Availability::Available)->withAvailability(Availability::SoldOut, 'xl');
    }

    public function testTheItemKeepsEverythingElseWhenItChanges(): void
    {
        $item = new MenuItem('a', 'A', self::cad(5), 'D', [Allergen::Milk], [Diet::Vegan], Availability::SoldOut, [new Variant('v', 'V', self::cad(5))]);
        $changed = $item->with();

        self::assertEquals($item, $changed);
        self::assertNotSame($item, $changed);
        self::assertSame(Availability::Hidden, $item->with(availability: Availability::Hidden)->availability);
        self::assertSame([], $item->with(variants: [])->variants);
        self::assertEquals($item->variants, $item->with(availability: Availability::Available)->variants);
    }

    private function tee(Availability ...$availabilities): MenuItem
    {
        $ids = ['s', 'm', 'l'];
        $variants = [];

        foreach ($availabilities as $index => $availability) {
            $variants[] = new Variant($ids[$index], ['Small', 'Medium', 'Large'][$index], self::cad(2500), $availability);
        }

        return new MenuItem('tee', 'Tee', self::cad(2500), variants: $variants);
    }
}
