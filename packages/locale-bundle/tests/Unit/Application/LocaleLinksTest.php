<?php

declare(strict_types=1);

namespace Phil\LocaleBundle\Tests\Unit\Application;

use Override;
use Phil\LocaleBundle\Application\Contract\LocalizedRouteParameters;
use Phil\LocaleBundle\Application\LocaleLink;
use Phil\LocaleBundle\Application\LocaleLinks;
use Phil\LocaleBundle\Application\SiteLocales;
use Phil\LocaleDimensions\Locale;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Generator\UrlGenerator;
use Symfony\Component\Routing\RequestContext;
use Symfony\Component\Routing\Route;
use Symfony\Component\Routing\RouteCollection;

#[CoversClass(LocaleLink::class)]
#[CoversClass(LocaleLinks::class)]
final class LocaleLinksTest extends TestCase
{
    private const array HOSTS = ['fr' => ['host' => 'fr.example'], 'en_CA' => ['host' => 'en.example']];

    /**
     * @param array<string, mixed>  $parameters
     * @param array<string, string> $expected
     */
    #[DataProvider('pages')]
    public function testThePageInEachLanguage(string $url, ?string $route, array $parameters, array $expected, bool $hasHosts = false, ?bool $strict = true): void
    {
        $request = $this->request($url, $route, $parameters);
        $links = $this->links($request, $hasHosts ? self::HOSTS : ['fr' => [], 'en_CA' => []], $strict)->of($request);

        self::assertSame($expected, array_combine(array_column($links, 'tag'), array_map(static fn (LocaleLink $link): string => ($link->isCurrent ? '* ' : '').($link->url ?? 'none'), $links)));
    }

    /**
     * @return iterable<string, array{0: string, 1: ?string, 2: array<string, mixed>, 3: array<string, string>, 4?: bool, 5?: ?bool}>
     */
    public static function pages(): iterable
    {
        yield 'a language in the path' => ['http://a.example/fr/news/7?b=2&_locale=fr&ui_locales=fr', 'news', ['_locale' => 'fr', 'page' => '1234567'], ['fr' => '* /fr/news/1234567?b=2', 'en-CA' => '/en_CA/news/1234567?b=2']];
        yield 'a translated path' => ['http://a.example/a-propos', 'about', ['_locale' => 'fr', '_canonical_route' => 'about'], ['fr' => '* /a-propos', 'en-CA' => '/about']];
        yield 'no language' => ['http://a.example/plain?b=2', 'plain', [], ['fr' => '* none', 'en-CA' => 'none']];
        yield 'no route' => ['http://a.example/nowhere', null, [], ['fr' => '* none', 'en-CA' => 'none']];
        yield 'a fixed language' => ['http://a.example/fixed', 'fixed', ['_locale' => 'fr'], ['fr' => '* /fixed']];
        yield 'a language the route refuses' => ['http://a.example/fr/only', 'only', ['_locale' => 'fr'], ['fr' => '* /fr/only']];
        yield 'the same, without strict requirements' => ['http://a.example/fr/only', 'only', ['_locale' => 'fr'], ['fr' => '* /fr/only'], false, false];
        yield 'a parameter the query repeats' => ['http://a.example/fr/news/7?page=8&_query=x', 'news', ['_locale' => 'fr', 'page' => '7'], ['fr' => '* /fr/news/7?page=8&_query=x', 'en-CA' => '/en_CA/news/7?page=8&_query=x']];
        yield 'an address without a language' => ['http://a.example/', 'start', [], ['fr' => '/fr', 'en-CA' => '/en_CA']];

        yield 'hosts' => ['http://fr.example/plain?b=2', 'plain', [], ['fr' => '* /plain?b=2', 'en-CA' => 'http://en.example/plain?b=2'], true];
        yield 'hosts, on another port' => ['http://fr.example:8080/plain', 'plain', [], ['fr' => '* /plain', 'en-CA' => 'http://en.example:8080/plain'], true];
        yield 'hosts, on the port of the other scheme' => ['http://fr.example:443/plain', 'plain', [], ['fr' => '* /plain', 'en-CA' => 'http://en.example:443/plain'], true];
        yield 'hosts, encrypted' => ['https://fr.example/fr/news/7', 'news', ['_locale' => 'fr', 'page' => '7'], ['fr' => '* /fr/news/7', 'en-CA' => 'https://en.example/en_CA/news/7'], true];
        yield 'hosts, encrypted, on the port of the other scheme' => ['https://fr.example:80/plain', 'plain', [], ['fr' => '* /plain', 'en-CA' => 'https://en.example:80/plain'], true];
        yield 'hosts, and a fixed language' => ['http://fr.example/fixed', 'fixed', ['_locale' => 'fr'], ['fr' => '* /fixed'], true];

        yield 'a route with its own host' => ['https://a.example/fr/shop', 'shop', ['_locale' => 'fr'], ['fr' => '* https://shop.example/fr/shop', 'en-CA' => 'https://shop.example/en_CA/shop']];
        yield 'a route with its own scheme' => ['http://a.example/fr/pay', 'pay', ['_locale' => 'fr'], ['fr' => '* https://a.example/fr/pay', 'en-CA' => 'https://a.example/en_CA/pay']];
        yield 'the same, with hosts' => ['http://fr.example/fr/pay', 'pay', ['_locale' => 'fr'], ['fr' => '* https://fr.example/fr/pay', 'en-CA' => 'https://en.example/en_CA/pay'], true];
        yield 'hosts, and a route on one that looks like it' => ['http://fr.example/fr/twin', 'twin', ['_locale' => 'fr'], ['fr' => '* https://fr-example/fr/twin', 'en-CA' => 'https://fr-example/en_CA/twin'], true];
        yield 'hosts, and a route with its own' => ['http://fr.example/fr/shop', 'shop', ['_locale' => 'fr'], ['fr' => '* http://shop.example/fr/shop', 'en-CA' => 'http://shop.example/en_CA/shop'], true];
    }

    /**
     * PHP gives the port of a request without a `Host` header as text.
     */
    public function testAPortGivenAsText(): void
    {
        $request = $this->request('http://fr.example/plain', 'plain', []);
        $request->headers->remove('Host');
        $request->server->set('SERVER_PORT', '80');

        self::assertSame(['/plain', 'http://en.example/plain'], array_column($this->links($request, self::HOSTS)->of($request), 'url'));
    }

    public function testARouteThatIsNoNameIsNone(): void
    {
        $request = $this->request('http://a.example/plain', null, []);
        $request->attributes->set('_route', 7);

        self::assertSame([null, null], array_column($this->links($request)->of($request), 'url'));
    }

    public function testALinkSaysItsLanguage(): void
    {
        $request = $this->request('http://a.example/plain', 'plain', []);
        $link = $this->links($request)->of($request)[1];

        self::assertSame(['en_CA', 'English (Canada)', 'en-CA'], [$link->locale->value, $link->name, $link->tag]);
    }

    public function testTheParametersAreTranslated(): void
    {
        $suffix = static fn (string $added, ?string $missing = null): LocalizedRouteParameters => new readonly class($added, $missing) implements LocalizedRouteParameters {
            public function __construct(
                private string $added,
                private ?string $missing,
            ) {
            }

            #[Override]
            public function translate(string $route, array $parameters, Locale $locale): ?array
            {
                if ($locale->value === $this->missing) {
                    return null;
                }

                $page = $parameters['page'] ?? null;

                return ['page' => (\is_string($page) ? $page : '').$this->added.$locale->language.$route] + $parameters;
            }
        };
        $request = $this->request('http://a.example/fr/news/7', 'news', ['_locale' => 'fr', 'page' => '7']);

        self::assertSame(
            ['/fr/news/7-frnews.frnews', '/en_CA/news/7-ennews.ennews'],
            array_column($this->links($request, translators: [$suffix('-'), $suffix('.')])->of($request), 'url'),
        );
        self::assertSame(['fr'], array_column($this->links($request, translators: [$suffix('-', 'en_CA'), $suffix('.')])->of($request), 'tag'));
        self::assertSame(['en-CA'], array_column($this->links($request, translators: [$suffix('-', 'fr')])->of($request), 'tag'));

        $error = $this->request('http://a.example/nowhere', null, []);
        self::assertCount(2, $this->links($error, translators: [$suffix('-', 'en_CA')])->of($error));
    }

    public function testWhereToComeBack(): void
    {
        $request = Request::create('http://a.example/app/index.php/a%20b?c=d%20e&f[]=1&_locale=fr&ui_locales=en', server: ['SCRIPT_FILENAME' => '/srv/app/index.php', 'SCRIPT_NAME' => '/app/index.php']);

        self::assertSame('/app/index.php/a%20b?c=d%20e&f%5B0%5D=1', $this->links($request)->current($request));

        $request = Request::create('http://a.example/plain?_locale=fr');
        self::assertSame('/plain', $this->links($request)->current($request));
    }

    /**
     * @param array<string, mixed>  $parameters
     * @param array<string, string> $expected
     */
    #[DataProvider('versions')]
    public function testTheVersionsForTheSearchEngines(string $url, ?string $route, array $parameters, array $expected, string $locale = 'fr', bool $hasHosts = false): void
    {
        $request = $this->request($url, $route, $parameters, $locale);

        self::assertSame($expected, $this->links($request, $hasHosts ? self::HOSTS : ['fr' => [], 'en_CA' => []])->alternates($request, ['page', 'none']));
    }

    /**
     * @return iterable<string, array{0: string, 1: ?string, 2: array<string, mixed>, 3: array<string, string>, 4?: string, 5?: bool}>
     */
    public static function versions(): iterable
    {
        $home = ['fr' => 'https://a.example:8443/fr?page=2', 'en-CA' => 'https://a.example:8443/en_CA?page=2', 'x-default' => 'https://a.example:8443/?page=2'];
        yield 'a version' => ['https://a.example:8443/fr?page=2&utm_source=a', 'home', ['_locale' => 'fr'], $home];
        yield 'another one' => ['https://a.example:8443/en_CA?utm_source=a&page=2', 'home', ['_locale' => 'en_CA'], $home, 'en_CA'];
        yield 'the address without a language' => ['https://a.example:8443/?page=2', 'start', [], $home];
        yield 'the same, in a language the site does not serve' => ['https://a.example:8443/?page=2', 'start', [], $home, 'de'];
        yield 'without an address that has no language' => ['http://a.example/about', 'about', ['_locale' => 'en_CA'], ['fr' => 'http://a.example/a-propos', 'en-CA' => 'http://a.example/about'], 'en_CA'];
        yield 'an address without a language that cannot be written' => ['http://a.example/fr/lost', 'lost', ['_locale' => 'fr'], ['fr' => 'http://a.example/fr/lost', 'en-CA' => 'http://a.example/en_CA/lost']];
        yield 'one version' => ['http://a.example/fr/only', 'only', ['_locale' => 'fr'], []];
        yield 'one address' => ['http://a.example/plain', 'plain', [], []];
        yield 'no route' => ['http://a.example/nowhere', null, [], []];
        yield 'a page read in a language it does not exist in' => ['http://a.example/about', 'about', ['_locale' => 'de'], [], 'de'];

        $hosts = ['fr' => 'http://fr.example/fr', 'en-CA' => 'http://en.example/en_CA', 'x-default' => 'http://fr.example/'];
        yield 'hosts' => ['http://fr.example/fr', 'home', ['_locale' => 'fr'], $hosts, 'fr', true];
        yield 'hosts, from the other one' => ['http://en.example/en_CA', 'home', ['_locale' => 'en_CA'], $hosts, 'en_CA', true];
    }

    /**
     * The address without a language has the parameters of the default locale, whichever version is read.
     */
    public function testTheAddressWithoutALanguageIsOne(): void
    {
        $slugs = new class implements LocalizedRouteParameters {
            #[Override]
            public function translate(string $route, array $parameters, Locale $locale): array
            {
                return ['slug' => 'home' === $route ? 'fr' === $locale->value ? 'bonjour' : 'hello' : $route];
            }
        };

        foreach (['fr' => 'bonjour', 'en_CA' => 'hello'] as $locale => $slug) {
            $request = $this->request('http://a.example/'.$locale, 'home', ['_locale' => $locale, 'slug' => $slug], $locale);
            $alternates = $this->links($request, translators: [$slugs])->alternates($request);

            self::assertSame('http://a.example/?slug=bonjour', $alternates[LocaleLinks::X_DEFAULT] ?? null);
        }

        $absent = new class implements LocalizedRouteParameters {
            #[Override]
            public function translate(string $route, array $parameters, Locale $locale): ?array
            {
                return 'fr' === $locale->value ? null : $parameters;
            }
        };
        $request = $this->request('http://a.example/en_CA', 'home', ['_locale' => 'en_CA'], 'en_CA');
        self::assertSame(['en-CA', 'es'], array_keys($this->links($request, ['fr' => [], 'en_CA' => [], 'es' => []], translators: [$absent])->alternates($request)));
    }

    /**
     * @param array<string, mixed> $parameters
     */
    private function request(string $url, ?string $route, array $parameters, string $locale = 'fr'): Request
    {
        $request = Request::create($url);
        $request->setLocale($locale);

        if (null !== $route) {
            $request->attributes->add(['_route' => $route, '_route_params' => $parameters]);
        }

        return $request;
    }

    /**
     * @param array<string, array{host?: string}> $locales
     * @param list<LocalizedRouteParameters>      $translators
     */
    private function links(Request $request, array $locales = ['fr' => [], 'en_CA' => []], ?bool $strict = true, array $translators = []): LocaleLinks
    {
        $language = ['_locale' => 'fr|en_CA|es'];
        $routes = new RouteCollection();
        $routes->add('start', new Route('/'));
        $routes->add('home', new Route('/{_locale}', requirements: $language));
        $routes->add('news', new Route('/{_locale}/news/{page}', requirements: $language));
        $routes->add('about.fr', new Route('/a-propos', ['_locale' => 'fr', '_canonical_route' => 'about'], ['_locale' => 'fr']));
        $routes->add('about.en_CA', new Route('/about', ['_locale' => 'en_CA', '_canonical_route' => 'about'], ['_locale' => 'en_CA']));
        $routes->add('plain', new Route('/plain'));
        $routes->add('fixed', new Route('/fixed', ['_locale' => 'fr']));
        $routes->add('only', new Route('/{_locale}/only', requirements: ['_locale' => 'fr']));
        $routes->add('lost', new Route('/{_locale}/lost'));
        $routes->add('nowhere', new Route('/lost/{id}'));
        $routes->add('shop', new Route('/{_locale}/shop', host: 'shop.example'));
        $routes->add('twin', new Route('/{_locale}/twin', host: 'fr-example', schemes: 'https'));
        $routes->add('pay', new Route('/{_locale}/pay', schemes: 'https'));

        $urls = new UrlGenerator($routes, new RequestContext()->fromRequest($request));
        $urls->setStrictRequirements($strict);

        return new LocaleLinks(new SiteLocales($locales), $urls, $translators, ['home' => 'start', 'lost' => 'nowhere']);
    }
}
