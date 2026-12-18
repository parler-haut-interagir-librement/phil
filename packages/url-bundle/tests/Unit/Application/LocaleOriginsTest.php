<?php

declare(strict_types=1);

namespace Phil\UrlBundle\Tests\Unit\Application;

use InvalidArgumentException;
use Phil\Url\Exception\InvalidUrl;
use Phil\UrlBundle\Application\LocaleOrigins;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(LocaleOrigins::class)]
final class LocaleOriginsTest extends TestCase
{
    /**
     * A sheet on two domains with paths of their own; a page served on the French domain names its English version on
     * the English domain.
     *
     * @return iterable<string, array{string, string, ?string}>
     */
    public static function canonicals(): iterable
    {
        yield 'the French page' => ['/fiches/42', 'fr', 'https://exemple.ca/fiches/42'];
        yield 'the English page' => ['/sheets/42', 'en', 'https://example.ca/sheets/42'];
        yield 'the English page, given on the French domain' => ['https://exemple.ca/sheets/42', 'en', 'https://example.ca/sheets/42'];
        yield 'a regional locale' => ['/fiches/42', 'fr_CA', 'https://exemple.ca/fiches/42'];
        yield 'a regional locale with a hyphen' => ['/fiches/42', 'fr-CA', 'https://exemple.ca/fiches/42'];
        yield 'a locale of its own' => ['/sheets/42', 'en_GB', 'https://example.co.uk/sheets/42'];
        yield 'a query kept, tracking and fragment dropped' => ['/fiches?page=2&utm_source=x#haut', 'fr', 'https://exemple.ca/fiches?page=2'];
        yield 'a relative path' => ['fiches/42', 'fr', 'https://exemple.ca/fiches/42'];
        yield 'a language without a domain' => ['/seiten/42', 'de', null];
    }

    #[DataProvider('canonicals')]
    public function testTheCanonicalIsOnTheDomainOfItsLanguage(string $page, string $locale, ?string $canonical): void
    {
        self::assertSame($canonical, $this->origins()->canonical($page, $locale)?->toString());
    }

    public function testAnOriginIsReadForALocale(): void
    {
        self::assertSame('https://example.ca', $this->origins()->origin('en_US')?->origin());
        self::assertNull($this->origins()->origin('es'));
    }

    public function testLocalhostIsAnOriginOnlyWhenAllowed(): void
    {
        $origins = new LocaleOrigins(['fr' => 'http://fr.localhost:8000'], allowLocalhost: true);

        self::assertSame('http://fr.localhost:8000/a', $origins->canonical('/a', 'fr')?->toString());

        $this->expectException(InvalidUrl::class);

        new LocaleOrigins(['fr' => 'http://fr.localhost:8000']);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function notOrigins(): iterable
    {
        yield 'a path' => ['https://exemple.ca/fr'];
        yield 'a query' => ['https://exemple.ca/?lang=fr'];
        yield 'a fragment' => ['https://exemple.ca/#fr'];
    }

    #[DataProvider('notOrigins')]
    public function testAnOriginIsSchemeAndHostAlone(string $origin): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageIsOrContains('The origin of the locale "fr" is a scheme and a host alone, with the port if any.');

        new LocaleOrigins(['fr' => $origin]);
    }

    private function origins(): LocaleOrigins
    {
        return new LocaleOrigins(['fr' => 'https://exemple.ca', 'en' => 'https://example.ca/', 'en_GB' => 'https://example.co.uk']);
    }
}
