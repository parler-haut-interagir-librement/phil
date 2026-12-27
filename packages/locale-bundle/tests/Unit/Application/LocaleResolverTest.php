<?php

declare(strict_types=1);

namespace Phil\LocaleBundle\Tests\Unit\Application;

use Phil\LocaleBundle\Application\Contract\LocaleSource;
use Phil\LocaleBundle\Application\LocaleResolver;
use Phil\LocaleBundle\Application\ResolvedLocale;
use Phil\LocaleBundle\Application\SiteLocales;
use Phil\LocaleBundle\Infrastructure\Source\RouteSource;
use Phil\LocaleBundle\Tests\Unit\Fixture\StubSource;
use Phil\LocaleDimensions\Locale;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;

#[CoversClass(LocaleResolver::class)]
#[CoversClass(ResolvedLocale::class)]
final class LocaleResolverTest extends TestCase
{
    public function testTheFirstSourceThatNamesAServedLanguageWins(): void
    {
        $first = new StubSource('first', ['de', 'fr-CA']);
        $second = new StubSource('second', ['en']);

        $resolved = $this->resolve([$first, $second]);
        self::assertSame(['fr', 'first', ['X-first', 'X-Any'], false, false], [$resolved->locale->value, $resolved->source, $resolved->vary, $resolved->awaitsAuthentication, $resolved->isUnserved]);
        self::assertSame(0, $second->asked);

        $resolved = $this->resolve([$second, $first]);
        self::assertSame(['en', 'second', ['X-second', 'X-Any']], [$resolved->locale->value, $resolved->source, $resolved->vary]);

        $first->requested = ['de'];
        $resolved = $this->resolve([$first, $second]);
        self::assertSame(['en', 'second', ['X-first', 'X-Any', 'X-second'], false], [$resolved->locale->value, $resolved->source, $resolved->vary, $resolved->isUnserved]);
    }

    public function testASourceThatNeedsTheFirewallWaitsForIt(): void
    {
        $account = new StubSource('account', ['en'], true);
        $browser = new StubSource('browser', ['fr']);

        $first = $this->resolve([$account, $browser], false);
        self::assertSame(['fr', true, ['X-browser', 'X-Any']], [$first->locale->value, $first->awaitsAuthentication, $first->vary]);
        self::assertSame(0, $account->asked);

        $second = $this->resolve([$account, $browser]);
        self::assertSame(['en', false], [$second->locale->value, $second->awaitsAuthentication]);

        self::assertFalse($this->resolve([$browser, $account], false)->awaitsAuthentication);
        self::assertSame('en', new LocaleResolver(new SiteLocales(['fr' => [], 'en' => []]), [$account])->resolve(new Request())->locale->value);
    }

    public function testAnAnswerIsServedAndFinalUnlessSaid(): void
    {
        $resolved = new ResolvedLocale(Locale::fromString('fr'), Locale::fromString('fr_CA'), 'route');

        self::assertSame([[], false, false], [$resolved->vary, $resolved->awaitsAuthentication, $resolved->isUnserved]);
    }

    /**
     * @param list<LocaleSource> $sources
     */
    #[DataProvider('unanswered')]
    public function testTheDefaultLanguageSaysWhetherAnotherWasAsked(array $sources, bool $isUnserved): void
    {
        $resolved = $this->resolve($sources);

        self::assertSame(['fr', ResolvedLocale::DEFAULT, $isUnserved], [$resolved->locale->value, $resolved->source, $resolved->isUnserved]);
    }

    /**
     * @return iterable<string, array{list<LocaleSource>, bool}>
     */
    public static function unanswered(): iterable
    {
        yield 'no source' => [[], false];
        yield 'nothing asked' => [[new StubSource('a')], false];
        yield 'any language' => [[new StubSource('a', ['*'])], false];
        yield 'a language' => [[new StubSource('a', ['*', 'de'])], true];
        yield 'a language, then nothing' => [[new StubSource('a', ['de']), new StubSource('b')], true];
        yield 'the sixteenth' => [[new StubSource('a', [...array_fill(0, 15, '*'), 'de'])], true];
        yield 'the seventeenth' => [[new StubSource('a', [...array_fill(0, 16, '*'), 'en'])], false];
    }

    public function testTheRegionOfTheBrowserChoosesTheFormats(): void
    {
        $locales = ['fr' => ['formats' => ['fr_FR', 'fr_CA']], 'en' => []];
        $route = new StubSource('route', ['fr']);
        $browser = new StubSource(LocaleResolver::ACCEPT_LANGUAGE, ['en-CA']);

        $resolved = $this->resolve([$route, $browser], locales: $locales);
        self::assertSame(['fr', 'fr_CA', ['X-route', 'X-Any', 'X-accept_language']], [$resolved->locale->value, $resolved->formatting->value, $resolved->vary]);

        $browser->requested = ['en-US'];
        self::assertSame('fr_FR', $this->resolve([$route, $browser], locales: $locales)->formatting->value);

        $browser->requested = ['fr-FR'];
        $route->requested = ['fr-CA'];
        self::assertSame('fr_CA', $this->resolve([$route, $browser], locales: $locales)->formatting->value);

        // Every tag counts, those of the source that answered before those of the browser.
        $browser->requested = ['en', 'fr-CA'];
        $route->requested = ['fr'];
        self::assertSame('fr_CA', $this->resolve([$route, $browser], locales: $locales)->formatting->value);
        $browser->requested = [];
        $route->requested = ['fr', 'fr-CA'];
        self::assertSame('fr_CA', $this->resolve([$route, $browser], locales: $locales)->formatting->value);

        $address = new Request(attributes: ['_locale' => 'fr']);
        self::assertSame(['X-accept_language', 'X-Any'], new LocaleResolver(new SiteLocales($locales), [new RouteSource(), $browser])->resolve($address)->vary);

        $browser->asked = 0;
        $route->requested = ['en'];
        self::assertSame(['X-route', 'X-Any'], $this->resolve([$route, $browser], locales: $locales)->vary);
        self::assertSame(0, $browser->asked);

        $sources = [new StubSource('a'), new StubSource('b'), new StubSource('c')];
        self::assertSame(['X-a', 'X-Any', 'X-b', 'X-c'], $this->resolve($sources)->vary);
    }

    /**
     * @param list<LocaleSource>                           $sources
     * @param array<string, array{formats?: list<string>}> $locales
     */
    private function resolve(array $sources, bool $authenticated = true, array $locales = ['fr' => [], 'en' => []]): ResolvedLocale
    {
        return new LocaleResolver(new SiteLocales($locales), $sources)->resolve(new Request(), $authenticated);
    }
}
