<?php

declare(strict_types=1);

namespace Phil\QrMenu\Tests\Unit;

use Phil\QrMenu\Allergen;
use Phil\QrMenu\Diet;
use Phil\QrMenu\Wording;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(Wording::class)]
final class WordingTest extends TestCase
{
    /**
     * @return iterable<string, array{string, string}>
     */
    public static function locales(): iterable
    {
        yield 'French' => ['fr', 'Épuisé'];
        yield 'Canadian French' => ['fr-CA', 'Épuisé'];
        yield 'French with an underscore' => ['fr_BE', 'Épuisé'];
        yield 'English' => ['en-CA', 'Sold out'];
        yield 'North Frisian' => ['frr', 'Sold out'];
        yield 'French not at the start' => ['x-fr', 'Sold out'];
        yield 'another language' => ['de', 'Sold out'];
    }

    #[DataProvider('locales')]
    public function testTheLocalePicksTheWords(string $locale, string $soldOut): void
    {
        self::assertSame($soldOut, Wording::for($locale)->soldOut);
    }

    public function testEveryAllergenAndDietHasAnEnglishAndAFrenchName(): void
    {
        foreach ([Wording::english(), Wording::french()] as $wording) {
            self::assertSame(array_column(Allergen::cases(), 'value'), array_keys($wording->allergens));
            self::assertSame(array_column(Diet::cases(), 'value'), array_keys($wording->diets));
        }
    }

    public function testTheEnglishWords(): void
    {
        $wording = Wording::english();

        self::assertSame('Sold out', $wording->soldOut);
        self::assertSame('Contains:', $wording->contains);
        self::assertSame('Suitable for:', $wording->suitableFor);
        self::assertSame('Scan to read the menu, or open', $wording->scanToRead);
        self::assertSame('tree nuts', $wording->allergen(Allergen::TreeNuts));
        self::assertSame('gluten-free', $wording->diet(Diet::GlutenFree));
    }

    public function testTheFrenchWords(): void
    {
        $wording = Wording::french();

        self::assertSame('Épuisé', $wording->soldOut);
        self::assertSame('Contient :', $wording->contains);
        self::assertSame('Convient au régime :', $wording->suitableFor);
        self::assertSame('Balayez pour lire le menu, ou ouvrez', $wording->scanToRead);
        self::assertSame('œufs', $wording->allergen(Allergen::Eggs));
        self::assertSame('casher', $wording->diet(Diet::Kosher));
    }

    public function testAMissingNameIsTheValue(): void
    {
        $wording = new Wording('Agotado', 'Contiene:', 'Apto para:', 'Escanee', ['milk' => 'leche'], ['vegan' => 'vegano']);

        self::assertSame('leche', $wording->allergen(Allergen::Milk));
        self::assertSame('tree-nuts', $wording->allergen(Allergen::TreeNuts));
        self::assertSame('vegano', $wording->diet(Diet::Vegan));
        self::assertSame('gluten-free', $wording->diet(Diet::GlutenFree));
    }
}
