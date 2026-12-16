<?php

declare(strict_types=1);

namespace Phil\CommerceCatalogBundle\Tests\Unit\Domain;

use Phil\CommerceCatalogBundle\Domain\Model\Product;
use Phil\CommerceCatalogBundle\Domain\Product\ProductKind;
use Phil\CommerceCatalogBundle\Domain\ValueObject\EconomicOperator;
use Phil\CommerceCatalogBundle\Domain\ValueObject\SafetyInformation;
use Phil\DddBundle\Domain\Exception\InvalidValue;
use Phil\Money\Currency;
use Phil\Money\Money;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;

#[CoversClass(SafetyInformation::class)]
#[CoversClass(EconomicOperator::class)]
#[CoversClass(Product::class)]
final class SafetyInformationTest extends TestCase
{
    public function testAProductShowsItsManufacturerItsResponsiblePersonAndItsWarnings(): void
    {
        $product = Product::create('DICE', ProductKind::Physical, 'Dice', Money::of(1_000, Currency::of('CAD')), 'goods');
        self::assertNull($product->safetyInformation());

        $information = $this->information();
        $product->informOnSafety($information);

        $read = $product->safetyInformation();
        self::assertEquals($information, $read);
        self::assertInstanceOf(SafetyInformation::class, $read);
        self::assertSame('Dés inc.', $read->manufacturer->name);
        self::assertSame('https://example.eu/contact', $read->responsiblePerson?->electronicAddress);

        $product->informOnSafety(null);
        self::assertNull($product->safetyInformation());
        self::assertNull(new ReflectionProperty(Product::class, 'safety')->getValue($product));
    }

    public function testTheWarningsOfALocaleFallBackOnItsLanguage(): void
    {
        $information = $this->information();

        self::assertSame('Petites pièces.', $information->warningsIn('fr'));
        self::assertSame('Petites pièces.', $information->warningsIn('fr-BE'));
        self::assertSame('Small parts.', $information->warningsIn('en'));
        self::assertSame('Kleine Teile, nicht für Kinder.', $information->warningsIn('de-AT'));
        self::assertSame('Kleinteile.', $information->warningsIn('de'));
        self::assertNull($information->warningsIn('it'));
        self::assertNull($information->warningsIn('it-IT'));
    }

    public function testItReadsBackAsItWasWritten(): void
    {
        $information = $this->information();
        $alone = new SafetyInformation(new EconomicOperator('Dés inc.', 'Montréal', 'info@example.ca'));

        self::assertEquals($information, SafetyInformation::fromArray(json_decode((string) json_encode($information->toArray()), true)));
        self::assertEquals($alone, SafetyInformation::fromArray($alone->toArray()));
        self::assertSame(['manufacturer' => ['name' => 'Dés inc.', 'postal_address' => 'Montréal', 'electronic_address' => 'info@example.ca'], 'responsible_person' => null, 'warnings' => []], $alone->toArray());
    }

    /**
     * @return iterable<string, array{mixed}>
     */
    public static function unreadable(): iterable
    {
        $operator = ['name' => 'Dés inc.', 'postal_address' => 'Montréal', 'electronic_address' => 'info@example.ca'];

        yield 'not an array' => ['text'];
        yield 'no manufacturer' => [['responsible_person' => null, 'warnings' => []]];
        yield 'a manufacturer without a name' => [['manufacturer' => ['postal_address' => 'Montréal', 'electronic_address' => 'info@example.ca'], 'warnings' => []]];
        yield 'a manufacturer without an address' => [['manufacturer' => ['name' => 'Dés inc.', 'electronic_address' => 'info@example.ca'], 'warnings' => []]];
        yield 'a manufacturer without a contact' => [['manufacturer' => ['name' => 'Dés inc.', 'postal_address' => 'Montréal'], 'warnings' => []]];
        yield 'a manufacturer no longer valid' => [['manufacturer' => [...$operator, 'electronic_address' => 'nobody'], 'warnings' => []]];
        yield 'a responsible person unreadable' => [['manufacturer' => $operator, 'responsible_person' => 'text', 'warnings' => []]];
        yield 'no warnings' => [['manufacturer' => $operator, 'responsible_person' => null]];
        yield 'warnings not text' => [['manufacturer' => $operator, 'warnings' => ['fr' => 3]]];
        yield 'warnings under a number' => [['manufacturer' => $operator, 'warnings' => [12 => 'Text']]];
        yield 'warnings no longer valid' => [['manufacturer' => $operator, 'warnings' => ['french' => 'Petites pièces.']]];
    }

    #[DataProvider('unreadable')]
    public function testWhatIsNoLongerReadableIsNull(mixed $stored): void
    {
        self::assertNull(SafetyInformation::fromArray($stored));
    }

    public function testAProductWhoseStoredInformationIsUnreadableHasNone(): void
    {
        $product = Product::create('DICE', ProductKind::Physical, 'Dice', Money::of(1_000, Currency::of('CAD')), 'goods');
        new ReflectionProperty(Product::class, 'safety')->setValue($product, ['manufacturer' => 'text']);

        self::assertNull($product->safetyInformation());
    }

    public function testTheLimitsAreInclusive(): void
    {
        $operator = new EconomicOperator(str_repeat('é', 255), str_repeat('é', 250)."\n".str_repeat('é', 249), 'https://example.eu/'.str_repeat('a', 236));
        $warnings = [];

        foreach (range(1, 30) as $number) {
            $warnings['x'.\chr(96 + intdiv($number, 26) + 1).\chr(97 + $number % 26)] = str_repeat('é', 4_000);
        }

        $information = new SafetyInformation($operator, null, $warnings);

        self::assertCount(30, $information->warnings);
        self::assertSame(255, \strlen($operator->electronicAddress));
    }

    /**
     * @return iterable<string, array{callable(): mixed, string}>
     */
    public static function refused(): iterable
    {
        $operator = new EconomicOperator('Dés inc.', 'Montréal', 'info@example.ca');

        yield 'an empty name' => [static fn (): EconomicOperator => new EconomicOperator('', 'Montréal', 'info@example.ca'), 'The name of an economic operator takes 1 to 255 characters'];
        yield 'a name too long' => [static fn (): EconomicOperator => new EconomicOperator(str_repeat('é', 256), 'Montréal', 'info@example.ca'), 'The name of'];
        yield 'a name with blank edges' => [static fn (): EconomicOperator => new EconomicOperator(' Dés', 'Montréal', 'info@example.ca'), 'The name of'];
        yield 'a name on two lines' => [static fn (): EconomicOperator => new EconomicOperator("Dés\ninc.", 'Montréal', 'info@example.ca'), 'The name of'];
        yield 'a name not UTF-8' => [static fn (): EconomicOperator => new EconomicOperator("D\xE9s", 'Montréal', 'info@example.ca'), 'The name of'];
        yield 'an address with a tab' => [static fn (): EconomicOperator => new EconomicOperator('Dés inc.', "1 rue\tA", 'info@example.ca'), 'The postal address of an economic operator takes 1 to 500 characters'];
        yield 'an address with a delete' => [static fn (): EconomicOperator => new EconomicOperator('Dés inc.', "1 rue\x7F", 'info@example.ca'), 'The postal address of'];
        yield 'an address too long' => [static fn (): EconomicOperator => new EconomicOperator('Dés inc.', str_repeat('é', 501), 'info@example.ca'), 'The postal address of'];
        yield 'a contact too long' => [static fn (): EconomicOperator => new EconomicOperator('Dés inc.', 'Montréal', 'https://example.eu/'.str_repeat('a', 237)), 'The electronic address of an economic operator takes 1 to 255 characters'];
        yield 'a contact that is neither' => [static fn (): EconomicOperator => new EconomicOperator('Dés inc.', 'Montréal', 'example.eu'), '"example.eu" is no electronic address: an email address or an https:// page.'];
        yield 'a plain http page' => [static fn (): EconomicOperator => new EconomicOperator('Dés inc.', 'Montréal', 'http://example.eu'), 'is no electronic address'];
        yield 'an email without a domain' => [static fn (): EconomicOperator => new EconomicOperator('Dés inc.', 'Montréal', 'info@example'), 'is no electronic address'];
        yield 'an email with a space' => [static fn (): EconomicOperator => new EconomicOperator('Dés inc.', 'Montréal', 'in fo@example.ca'), 'is no electronic address'];
        yield 'two at signs' => [static fn (): EconomicOperator => new EconomicOperator('Dés inc.', 'Montréal', 'a@b@example.ca'), 'is no electronic address'];
        yield 'a word after the email' => [static fn (): EconomicOperator => new EconomicOperator('Dés inc.', 'Montréal', 'info@example.ca now'), 'is no electronic address'];
        yield 'text after the email' => [static fn (): EconomicOperator => new EconomicOperator('Dés inc.', 'Montréal', "info@example.ca\n"), 'The electronic address of'];
        yield 'too many locales' => [static fn (): SafetyInformation => new SafetyInformation($operator, null, array_fill_keys(array_map(static fn (int $n): string => 'x'.\chr(97 + intdiv($n, 26)).\chr(97 + $n % 26), range(0, 30)), 'Text')), 'Safety warnings take 30 locales at most.'];
        yield 'no locale' => [static fn (): SafetyInformation => new SafetyInformation($operator, null, ['French' => 'Text']), '"French" is no locale: a language of two or three letters, then its subtags.'];
        yield 'a locale with an underscore' => [static fn (): SafetyInformation => new SafetyInformation($operator, null, ['fr_CA' => 'Text']), 'is no locale'];
        yield 'a locale then a line' => [static fn (): SafetyInformation => new SafetyInformation($operator, null, ["fr\n" => 'Text']), 'is no locale'];
        yield 'blank warnings' => [static fn (): SafetyInformation => new SafetyInformation($operator, null, ['fr' => ' ']), 'The safety warnings in fr take 1 to 4000 characters.'];
        yield 'warnings too long' => [static fn (): SafetyInformation => new SafetyInformation($operator, null, ['fr' => str_repeat('é', 4_001)]), 'The safety warnings in fr'];
        yield 'warnings not UTF-8' => [static fn (): SafetyInformation => new SafetyInformation($operator, null, ['fr' => "\xE9"]), 'The safety warnings in fr'];
    }

    /**
     * @param callable(): mixed $make
     */
    #[DataProvider('refused')]
    public function testWhatTheRegulationCannotUseIsRefused(callable $make, string $message): void
    {
        $this->expectException(InvalidValue::class);
        $this->expectExceptionMessageIsOrContains($message);

        $make();
    }

    private function information(): SafetyInformation
    {
        return new SafetyInformation(
            new EconomicOperator('Dés inc.', "1 rue des Dés\nMontréal QC H2X 1Y1\nCanada", 'info@example.ca'),
            new EconomicOperator('Représentant UE SARL', "2 rue de l'Europe\n75001 Paris\nFrance", 'https://example.eu/contact'),
            ['fr' => 'Petites pièces.', 'en' => 'Small parts.', 'de' => 'Kleinteile.', 'de-AT' => 'Kleine Teile, nicht für Kinder.'],
        );
    }
}
