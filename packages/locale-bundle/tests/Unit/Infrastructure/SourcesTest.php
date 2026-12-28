<?php

declare(strict_types=1);

namespace Phil\LocaleBundle\Tests\Unit\Infrastructure;

use Phil\LocaleBundle\Application\AccountPreference;
use Phil\LocaleBundle\Application\Contract\LocaleSource;
use Phil\LocaleBundle\Application\SiteLocales;
use Phil\LocaleBundle\Infrastructure\Http\ChoiceCookie;
use Phil\LocaleBundle\Infrastructure\Source\AcceptLanguageSource;
use Phil\LocaleBundle\Infrastructure\Source\AccountSource;
use Phil\LocaleBundle\Infrastructure\Source\ChoiceSource;
use Phil\LocaleBundle\Infrastructure\Source\HostSource;
use Phil\LocaleBundle\Infrastructure\Source\RouteSource;
use Phil\LocaleBundle\Infrastructure\Source\UiLocalesSource;
use Phil\LocaleBundle\Tests\Unit\Fixture\MemoryAccounts;
use Phil\LocaleDimensions\Locale;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\HttpFoundation\Request;

#[CoversClass(AcceptLanguageSource::class)]
#[CoversClass(AccountSource::class)]
#[CoversClass(ChoiceCookie::class)]
#[CoversClass(ChoiceSource::class)]
#[CoversClass(HostSource::class)]
#[CoversClass(RouteSource::class)]
#[CoversClass(UiLocalesSource::class)]
final class SourcesTest extends TestCase
{
    /**
     * @param list<string> $vary
     */
    #[DataProvider('sources')]
    public function testWhatASourceDependsOn(LocaleSource $source, string $name, array $vary, bool $needsAuthentication): void
    {
        self::assertSame([$name, $vary, $needsAuthentication], [$source->name(), $source->vary(), $source->needsAuthentication()]);
        self::assertSame([], $source->requested(new Request()));
    }

    /**
     * @return iterable<string, array{LocaleSource, string, list<string>, bool}>
     */
    public static function sources(): iterable
    {
        yield 'route' => [new RouteSource(), 'route', [], false];
        yield 'host' => [new HostSource(new SiteLocales(['fr' => []])), 'host', [], false];
        yield 'ui_locales' => [new UiLocalesSource(), 'ui_locales', [], false];
        yield 'choice' => [new ChoiceSource(new ChoiceCookie('lang', 1)), 'choice', ['Cookie'], false];
        yield 'account' => [new AccountSource(new AccountPreference()), 'account', ['Cookie', 'Authorization'], true];
        yield 'accept_language' => [new AcceptLanguageSource(), 'accept_language', ['Accept-Language'], false];
    }

    /**
     * @param list<string> $expected
     */
    #[DataProvider('headers')]
    public function testTheLanguagesOfTheBrowser(string $header, array $expected): void
    {
        $request = new Request();
        $request->headers->set('Accept-Language', $header);

        self::assertSame($expected, new AcceptLanguageSource()->requested($request));
    }

    /**
     * @return iterable<string, array{string, list<string>}>
     */
    public static function headers(): iterable
    {
        yield 'one, as Chrome sends it' => ['fr-CA', ['fr-CA']];
        yield 'by preference' => ['en;q=0.5, fr-CA, *;q=0.1', ['fr-CA', 'en', '*']];
        yield 'a language refused' => ['fr, en;q=0', ['fr']];
        yield 'an area' => ['es-419', ['es-419']];
        yield 'nothing' => ['', []];
    }

    public function testTheAddress(): void
    {
        $request = new Request(['ui_locales' => ' fr-CA  en ']);
        $request->attributes->set('_locale', 'fr');
        self::assertSame(['fr'], new RouteSource()->requested($request));
        self::assertSame(['fr-CA', 'en'], new UiLocalesSource()->requested($request));

        self::assertSame([], new RouteSource()->requested(new Request(attributes: ['_locale' => ['fr']])));
        self::assertSame([], new UiLocalesSource()->requested(new Request(['ui_locales' => ['fr']])));
        self::assertSame([str_repeat('a', 256)], new UiLocalesSource()->requested(new Request(['ui_locales' => str_repeat('a', 256)])));
        self::assertSame([], new UiLocalesSource()->requested(new Request(['ui_locales' => str_repeat('a', 257)])));

        $hosts = new HostSource(new SiteLocales(['fr' => ['host' => 'fr.example'], 'en' => ['host' => 'en.example']]));
        self::assertSame(['en'], $hosts->requested(Request::create('http://en.example:8080/')));
    }

    public function testTheChoiceAndTheAccount(): void
    {
        $choice = new ChoiceSource(new ChoiceCookie('lang', 1));
        self::assertSame(['en'], $choice->requested(new Request(cookies: ['lang' => 'en'])));
        self::assertSame([], $choice->requested(new Request(cookies: ['lang' => ['en']])));

        $accounts = new MemoryAccounts('ada', ['ada' => 'fr']);
        self::assertSame(['fr'], new AccountSource(new AccountPreference($accounts, $accounts))->requested(new Request()));
    }

    public function testTheCookieOfAChoice(): void
    {
        $cookie = new ChoiceCookie('lang', 400, 'example.com')->write(Locale::fromString('fr_CA'), Request::create('https://a.example.com/'));
        self::assertSame(['lang', 'fr_CA', '/', 'example.com', true, true, Cookie::SAMESITE_LAX, false], [$cookie->getName(), $cookie->getValue(), $cookie->getPath(), $cookie->getDomain(), $cookie->isSecure(), $cookie->isHttpOnly(), $cookie->getSameSite(), $cookie->isRaw()]);
        self::assertEqualsWithDelta(400 * 86_400, $cookie->getMaxAge(), 3_700);

        $cookie = new ChoiceCookie('lang', 1)->write(Locale::fromString('fr'), Request::create('http://a.example.com/'));
        self::assertFalse($cookie->isSecure());
        self::assertNull($cookie->getDomain());
    }
}
