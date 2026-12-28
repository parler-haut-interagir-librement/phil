<?php

declare(strict_types=1);

namespace Phil\LocaleBundle\Tests\Unit\Infrastructure;

use Phil\LocaleBundle\Application\LocaleLinks;
use Phil\LocaleBundle\Application\ResolvedLocale;
use Phil\LocaleBundle\Application\SiteLocales;
use Phil\LocaleBundle\Infrastructure\Http\LocaleListener;
use Phil\LocaleBundle\Infrastructure\Twig\LocaleExtension;
use Phil\LocaleDimensions\Locale;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Routing\Generator\UrlGenerator;
use Symfony\Component\Routing\RequestContext;
use Symfony\Component\Routing\Route;
use Symfony\Component\Routing\RouteCollection;
use Symfony\Component\Translation\IdentityTranslator;
use Symfony\Component\Translation\Loader\ArrayLoader as ArrayLoaderOfTexts;
use Symfony\Component\Translation\Translator;
use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\Environment;
use Twig\Extension\AttributeExtension;
use Twig\Loader\ArrayLoader;
use Twig\RuntimeLoader\FactoryRuntimeLoader;

#[CoversClass(LocaleExtension::class)]
final class LocaleExtensionTest extends TestCase
{
    /**
     * @param list<Request> $requests
     */
    #[DataProvider('templates')]
    public function testTheFunctions(string $template, string $expected, array $requests, bool $hasOne = false, ?TranslatorInterface $translator = null): void
    {
        self::assertSame($expected, $this->render($template, $requests, $hasOne, $translator ?? self::translator(['fr', 'en'])));
    }

    /**
     * @return iterable<string, array{0: string, 1: string, 2: list<Request>, 3?: bool, 4?: TranslatorInterface}>
     */
    public static function templates(): iterable
    {
        $page = self::request('home', 'en', new ResolvedLocale(Locale::fromString('en'), Locale::fromString('en_US'), 'route'));
        $plain = self::request('plain', 'en', new ResolvedLocale(Locale::fromString('en'), Locale::fromString('en_US'), 'browser'));
        $unserved = self::request('plain', 'fr_CA', new ResolvedLocale(Locale::fromString('fr_CA'), Locale::fromString('fr_CA'), 'default', isUnserved: true));

        yield 'the language' => ['{{ phil_language_tag() }}', 'en', [$page]];
        yield 'the language of the fragment' => ['{{ phil_language_tag() }}', 'fr-CA', [$page, $unserved]];
        yield 'the default language' => ['{{ phil_language_tag() }}', 'fr-CA', []];
        yield 'a language that is none' => ['{{ phil_language_tag() }}', 'fr-CA', [self::request('plain', 'zz-', null)]];
        yield 'the formats' => ['{{ phil_formatting_locale() }}', 'en_US', [$page]];
        yield 'the formats of a request nobody resolved' => ['{{ phil_formatting_locale() }}', 'fr_FR', [self::request('plain', 'en', null)]];
        yield 'the default formats' => ['{{ phil_formatting_locale() }}', 'fr_FR', []];
        yield 'the links of the page, from a fragment' => ['{{ phil_locale_links()|map(l => l.url)|join(" ") }}', '/fr_CA /en', [$page, $plain]];
        yield 'no link' => ['{{ phil_locale_links()|length }}', '0', []];

        yield 'a switcher of links' => ['{{ phil_locale_switcher() }}', 'switcher {"links":2,"remember":false,"action":null,"current":"/page","fields":{"locale":"locale","target":"_target"}}', [$page]];
        yield 'a switcher that posts' => ['{{ phil_locale_switcher() }}', 'switcher {"links":2,"remember":false,"action":"/choose","current":"/page","fields":{"locale":"locale","target":"_target"}}', [$plain]];
        yield 'a switcher in a language the site does not serve' => ['{{ phil_locale_switcher() }}', 'switcher {"links":2,"remember":false,"action":"/choose","current":"/page","fields":{"locale":"locale","target":"_target"}}', [self::request('plain', 'de', null)]];
        yield 'a switcher that remembers' => ['{{ phil_locale_switcher(true) }}', 'switcher {"links":2,"remember":true,"action":"/choose","current":"/page","fields":{"locale":"locale","target":"_target"}}', [$page]];
        yield 'one language' => ['{{ phil_locale_switcher() }}', '', [$plain], true];
        yield 'no page' => ['{{ phil_locale_switcher() }}{{ phil_locale_offer() }}{{ phil_locale_alternates() }}', '', []];

        yield 'an offer' => ['{{ phil_locale_offer() }}', 'offer {"links":2,"sentences":{"fr_CA":"Le lire en :","en":"Read it in:"},"action":"/choose","current":"/page","fields":{"locale":"locale","target":"_target"}}', [$unserved]];
        yield 'an offer whose fallback speaks another language' => ['{{ phil_locale_offer() }}', 'offer {"links":2,"sentences":{"en":"Read it in:"},"action":"/choose","current":"/page","fields":{"locale":"locale","target":"_target"}}', [$unserved], false, self::translator(['en'])];
        yield 'an offer nobody translated' => ['{{ phil_locale_offer() }}', 'offer {"links":2,"sentences":[],"action":"/choose","current":"/page","fields":{"locale":"locale","target":"_target"}}', [$unserved], false, self::translator([])];
        yield 'an offer whose catalogue names no language' => ['{{ phil_locale_offer() }}', 'offer {"links":2,"sentences":[],"action":"/choose","current":"/page","fields":{"locale":"locale","target":"_target"}}', [$unserved], false, self::translator(['x'], 'x')];
        yield 'an offer without catalogues' => ['{{ phil_locale_offer() }}', 'offer {"links":2,"sentences":[],"action":"/choose","current":"/page","fields":{"locale":"locale","target":"_target"}}', [$unserved], false, new IdentityTranslator()];
        yield 'an offer nobody needs' => ['{{ phil_locale_offer() }}', '', [$plain]];
        yield 'an offer of one language' => ['{{ phil_locale_offer() }}', '', [$unserved], true];
        yield 'an offer nobody resolved' => ['{{ phil_locale_offer() }}', '', [self::request('plain', 'en', null)]];

        yield 'the versions' => ['{{ phil_locale_alternates(["b"]) }}', 'alternates {"alternates":{"fr-CA":"http://localhost/fr_CA?b=2","en":"http://localhost/en?b=2"}}', [self::request('home', 'en', null, '/page?b=2&c=3')]];
        yield 'the versions, without a query' => ['{{ phil_locale_alternates() }}', 'alternates {"alternates":{"fr-CA":"http://localhost/fr_CA","en":"http://localhost/en"}}', [self::request('home', 'en', null, '/page?b=2')]];
        yield 'one version' => ['{{ phil_locale_alternates() }}', '', [$plain]];
    }

    private static function request(string $route, string $locale, ?ResolvedLocale $resolved, string $url = '/page'): Request
    {
        $request = Request::create($url);
        $request->attributes->add(['_route' => $route, '_route_params' => 'home' === $route ? ['_locale' => $locale] : []]);
        $request->setLocale($locale);

        if ($resolved instanceof ResolvedLocale) {
            $request->attributes->set(LocaleListener::ATTRIBUTE, $resolved);
        }

        return $request;
    }

    /**
     * The sentence in these languages, and the one read after any other.
     *
     * @param list<string> $languages
     */
    private static function translator(array $languages, string $fallback = 'en'): Translator
    {
        $translator = new Translator('en');
        $translator->setFallbackLocales([$fallback]);
        $translator->addLoader('array', new ArrayLoaderOfTexts());

        foreach (array_intersect_key(['fr' => 'Le lire en :', 'en' => 'Read it in:', 'x' => 'Read it in:'], array_flip($languages)) as $language => $text) {
            $translator->addResource('array', ['offer.text' => $text], $language, 'phil_locale');
        }

        return $translator;
    }

    /**
     * @param list<Request> $requests
     */
    private function render(string $template, array $requests, bool $hasOne, TranslatorInterface $translator): string
    {
        $stack = new RequestStack();
        array_map($stack->push(...), $requests);
        $locales = new SiteLocales(['fr_CA' => ['formats' => ['fr_FR', 'fr_CA']]] + ($hasOne ? [] : ['en' => []]));
        $routes = new RouteCollection();
        $routes->add('home', new Route('/{_locale}'));
        $routes->add('plain', new Route('/plain'));
        $routes->add('phil_locale_choose', new Route('/choose'));

        $urls = new UrlGenerator($routes, new RequestContext());
        $dump = static fn (string $name): string => $name.' {{ _context|merge(links is defined ? {links: links|length} : {})|json_encode(constant("JSON_UNESCAPED_SLASHES"))|raw }}';
        $twig = new Environment(new ArrayLoader([
            'page' => $template,
            LocaleExtension::TEMPLATE => $dump('switcher'),
            LocaleExtension::OFFER => $dump('offer'),
            LocaleExtension::ALTERNATES => $dump('alternates'),
        ]), ['strict_variables' => true]);
        $twig->addExtension(new AttributeExtension(LocaleExtension::class));
        $twig->addRuntimeLoader(new FactoryRuntimeLoader([LocaleExtension::class => static fn (): LocaleExtension => new LocaleExtension($locales, new LocaleLinks($locales, $urls), $stack, $urls, $translator)]));

        return $twig->render('page');
    }
}
