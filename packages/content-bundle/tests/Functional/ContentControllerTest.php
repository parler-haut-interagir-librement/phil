<?php

declare(strict_types=1);

namespace Phil\ContentBundle\Tests\Functional;

use Phil\ContentBundle\Application\Pipeline\ContentNormalizer;
use Phil\ContentBundle\Application\Publication\LiveContentReader;
use Phil\ContentBundle\Application\Rendering\TemplateResolver;
use Phil\ContentBundle\Application\Routing\RouteResolver;
use Phil\ContentBundle\Domain\Repository\ContentRootRepository;
use Phil\ContentBundle\Domain\Repository\RouteRepository;
use Phil\ContentBundle\Domain\ValueObject\ContentReference;
use Phil\ContentBundle\Infrastructure\Http\ContentController;
use Phil\ContentBundle\Infrastructure\Http\ContentUrlGenerator;
use Phil\ContentBundle\Infrastructure\Http\ResourceRoutes;
use Phil\ContentBundle\Infrastructure\Twig\ContentExtension;
use Phil\ContentBundle\Infrastructure\Twig\ContentRuntime;
use Phil\LocaleDimensions\DeclaredLocales;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Generator\UrlGenerator;
use Symfony\Component\Routing\RequestContext;
use Symfony\Component\Routing\Route as SymfonyRoute;
use Symfony\Component\Routing\RouteCollection;
use Twig\Environment;

/**
 * Requests through the kernel: the controller, the route table, the template chosen by its key, and the
 * Twig functions the template calls.
 */
#[CoversClass(ContentController::class)]
#[CoversClass(ContentUrlGenerator::class)]
#[CoversClass(ContentExtension::class)]
#[CoversClass(ContentRuntime::class)]
final class ContentControllerTest extends FunctionalTestCase
{
    public function testAPublishedNewsIsRenderedThroughTheTemplateOfItsKey(): void
    {
        $news = $this->publishedNews();

        $response = $this->request('/fr/news/ouverture');
        $html = (string) $response->getContent();

        self::assertSame(200, $response->getStatusCode());
        self::assertStringContainsString('<title>Le site ouvre &amp; accueille</title>', $html);
        self::assertStringContainsString('<meta name="description" content="Une &quot;grande&quot; ouverture">', $html);
        self::assertStringContainsString('<meta name="keywords" content="larp, ouverture">', $html);
        self::assertStringContainsString('<meta name="robots" content="nofollow">', $html);
        self::assertStringContainsString('<link rel="canonical" href="https://example.org/fr/ouverture">', $html);
        self::assertStringContainsString('<script type="application/ld+json">{"@context":"https://schema.org","@type":"NewsArticle","name":"Le site ouvre & accueille","headline":"Le site ouvre & accueille","description":"Une \\"grande\\" ouverture","datePublished":', $html);
        self::assertStringContainsString('<strong>ouvre</strong>', $html);
        self::assertStringNotContainsString('<script>', $html, 'The body is purified.');
        self::assertStringContainsString('<p class="locale">fr|fr|stayed</p>', $html);
        self::assertStringContainsString('<a class="self" href="/fr/news/ouverture">', $html);
        self::assertStringContainsString('<a class="link" href="https://example.org/plus">', $html);
        self::assertSame('news', $news->resourceKey);
    }

    public function testARegionalLocaleIsServedAlongItsChain(): void
    {
        $this->publishedNews();

        $html = (string) $this->request('/fr_CA/news/ouverture')->getContent();

        self::assertStringContainsString('<p class="locale">fr_CA|fr|stayed</p>', $html);
        self::assertStringContainsString('<a class="self" href="">', $html, 'The root has no route of its own in fr_CA.');
    }

    public function testAnOldSlugRedirectsPermanently(): void
    {
        $news = $this->publishedNews();
        $this->contents()->edit($news, 'fr', ['slug' => 'grande-ouverture']);
        $this->contents()->publish($news, 'fr');

        $response = $this->request('/fr/news/ouverture');

        self::assertSame(301, $response->getStatusCode());
        self::assertSame('/fr/news/grande-ouverture', $response->headers->get('Location'));
        self::assertSame(200, $this->request('/fr/news/grande-ouverture')->getStatusCode());
    }

    /**
     * `/fr_CA/news/ouverture` was the `fr` address of the first news; its `fr` address now is the `fr_CA` address of
     * another one: the redirect goes to the address of the first news in `fr`.
     */
    public function testAnOldSlugOfAFallbackLocaleNeverRedirectsToAnotherContent(): void
    {
        $news = $this->publishedNews();
        $this->publishUnder($news, 'fr', 'grande-ouverture');
        $this->publishAnother('fr_CA', 'grande-ouverture');

        $response = $this->request('/fr_CA/news/ouverture');

        self::assertSame(301, $response->getStatusCode());
        self::assertSame('/fr/news/grande-ouverture', $response->headers->get('Location'));
        self::assertStringContainsString('<h1>Le site ouvre &amp; accueille</h1>', (string) $this->request('/fr/news/grande-ouverture')->getContent());
    }

    public function testAnOldSlugOfAContentTakenOfflineIsNotFound(): void
    {
        $news = $this->publishedNews();
        $this->publishUnder($news, 'fr', 'grande-ouverture');
        $this->contents()->unpublish($news, 'fr');

        self::assertSame(404, $this->request('/fr/news/ouverture')->getStatusCode());
        self::assertSame(404, $this->request('/fr_CA/news/ouverture')->getStatusCode());
    }

    public function testAnOldSlugOfAFallbackLocaleRedirectsOnceToTheSlugOfTheLocaleServed(): void
    {
        $news = $this->publishedNews();
        $this->publishUnder($news, 'fr', 'grande-ouverture');
        $this->publishUnder($news, 'fr_CA', 'ouverture-qc');

        $response = $this->request('/fr_CA/news/ouverture');

        self::assertSame(301, $response->getStatusCode());
        self::assertSame('/fr_CA/news/ouverture-qc', $response->headers->get('Location'));
    }

    /**
     * The content is served in `fr` once `fr_CA` is offline, and another content holds its `fr` slug in `fr_CA`.
     */
    public function testTheSlugOfALocaleTakenOfflineNeverRedirectsToAnotherContent(): void
    {
        $news = $this->publishedNews();
        $this->publishUnder($news, 'fr_CA', 'ouverture-qc');
        $this->contents()->unpublish($news, 'fr_CA');
        $this->publishAnother('fr_CA', 'ouverture');

        $response = $this->request('/fr_CA/news/ouverture-qc');

        self::assertSame(301, $response->getStatusCode());
        self::assertSame('/fr/news/ouverture', $response->headers->get('Location'));
    }

    /**
     * The old `fr_CA` slug of the news is its `fr` slug: served in `fr`, it is the address already asked for.
     */
    public function testAnOldSlugThatIsTheSlugOfTheLocaleServedIsServed(): void
    {
        $news = $this->publishedNews();
        $this->publishUnder($news, 'fr_CA', 'ouverture');
        $this->publishUnder($news, 'fr_CA', 'ouverture-qc');
        $this->contents()->unpublish($news, 'fr_CA');

        $response = $this->request('/fr_CA/news/ouverture');

        self::assertSame(200, $response->getStatusCode());
        self::assertStringContainsString('<p class="locale">fr_CA|fr|stayed</p>', (string) $response->getContent());
    }

    /**
     * Without the locale in its addresses, a site has no address to give the content another one hides.
     *
     * @param array<string, string> $parameters
     */
    #[DataProvider('addressesOfOneLocale')]
    public function testAnAddressThatCannotNameTheLocaleIsNotFoundRatherThanAnotherContent(SymfonyRoute $route, array $parameters): void
    {
        $news = $this->publishedNews();
        $this->publishUnder($news, 'fr', 'grande-ouverture');
        $this->publishAnother('fr_CA', 'grande-ouverture');

        $this->expectException(NotFoundHttpException::class);
        $this->expectExceptionMessageIsOrContains('The content "'.$news->toString().'" has no address to redirect to.');

        $this->serve(['news_show' => $route], 'news_show', $parameters);
    }

    /**
     * @return iterable<string, array{SymfonyRoute, array<string, string>}>
     */
    public static function addressesOfOneLocale(): iterable
    {
        yield 'no locale' => [new SymfonyRoute('/news/{slug}'), []];
        yield 'the locale as a default only' => [new SymfonyRoute('/news/{slug}', ['_locale' => 'fr_CA']), ['_locale' => 'fr_CA']];
        yield 'a locale the route refuses' => [new SymfonyRoute('/{_locale}/news/{slug}', requirements: ['_locale' => 'fr_CA|en']), ['_locale' => 'fr_CA']];
    }

    /**
     * A generator told not to check the requirements answers an address the route refuses with an empty one.
     */
    public function testAnEmptyAddressIsNotRedirectedTo(): void
    {
        $news = $this->publishedNews();
        $this->publishUnder($news, 'fr', 'grande-ouverture');
        $this->publishAnother('fr_CA', 'grande-ouverture');

        $this->expectException(NotFoundHttpException::class);

        $this->serve(['news_show' => new SymfonyRoute('/{_locale}/news/{slug}', requirements: ['_locale' => 'fr_CA|en'])], 'news_show', ['_locale' => 'fr_CA'], strict: false);
    }

    /**
     * A localized route is one Symfony route per locale, `news_show.fr_CA` among them: the redirect to another locale
     * goes through their common name.
     */
    public function testARedirectToAnotherLocaleLeavesTheLocalizedRouteThatMatched(): void
    {
        $news = $this->publishedNews();
        $this->publishUnder($news, 'fr', 'grande-ouverture');
        $this->publishAnother('fr_CA', 'grande-ouverture');

        $response = $this->serve([
            'news_show.fr' => new SymfonyRoute('/actualites/{slug}', ['_locale' => 'fr', '_canonical_route' => 'news_show'], ['_locale' => 'fr']),
            'news_show.fr_CA' => new SymfonyRoute('/nouvelles/{slug}', ['_locale' => 'fr_CA', '_canonical_route' => 'news_show'], ['_locale' => 'fr_CA']),
        ], 'news_show.fr_CA', ['_locale' => 'fr_CA', '_canonical_route' => 'news_show']);

        self::assertSame('/actualites/grande-ouverture', $response->headers->get('Location'));
    }

    /**
     * The localized routes of a fixed address redirect to the generating route, which does not know their common name.
     */
    public function testAFixedLocalizedAddressRedirectsWithoutNamingItsRoute(): void
    {
        $news = $this->publishedNews();
        $this->publishUnder($news, 'fr', 'grande-ouverture');

        $response = $this->serve([
            'news_show' => new SymfonyRoute('/{_locale}/news/{slug}'),
            'opening.fr' => new SymfonyRoute('/ouverture', ['_locale' => 'fr', '_canonical_route' => 'opening', 'slug' => 'ouverture'], ['_locale' => 'fr']),
        ], 'opening.fr', ['_locale' => 'fr', '_canonical_route' => 'opening'], 'fr');

        self::assertSame('/fr/news/grande-ouverture', $response->headers->get('Location'));
    }

    public function testARedirectIsRevalidatedSoASlugPutBackDoesNotLoop(): void
    {
        $news = $this->publishedNews();
        $this->publishUnder($news, 'fr', 'grande-ouverture');

        self::assertTrue($this->request('/fr/news/ouverture')->headers->hasCacheControlDirective('no-cache'), 'an old slug');

        $this->publishUnder($news, 'fr_CA', 'ouverture-qc');

        self::assertTrue($this->request('/fr_CA/news/grande-ouverture')->headers->hasCacheControlDirective('no-cache'), 'the slug of another locale');

        $this->publishUnder($news, 'fr', 'ouverture');

        self::assertSame(200, $this->request('/fr/news/ouverture')->getStatusCode());
        self::assertSame('/fr/news/ouverture', $this->request('/fr/news/grande-ouverture')->headers->get('Location'));
    }

    /**
     * The root publishes `fr_CA` under a slug of its own: its `fr` slug requested in `fr_CA` would serve the
     * `fr_CA` content at a second address, so it redirects.
     */
    public function testASlugOfAnotherLocaleOfTheChainRedirectsToTheSlugOfTheLocaleServed(): void
    {
        $news = $this->publishedNews();
        $this->contents()->edit($news, 'fr_CA', ['slug' => 'ouverture-qc', 'excerptTitle' => 'Le site ouvre au Québec']);
        $this->contents()->publish($news, 'fr_CA');

        $response = $this->request('/fr_CA/news/ouverture');

        self::assertSame(301, $response->getStatusCode());
        self::assertSame('/fr_CA/news/ouverture-qc', $response->headers->get('Location'));

        $html = (string) $this->request('/fr_CA/news/ouverture-qc')->getContent();
        self::assertStringContainsString('<p class="locale">fr_CA|fr_CA|stayed</p>', $html);
        self::assertStringContainsString('<h1>Le site ouvre au Québec</h1>', $html);
    }

    /**
     * A locale published without a slug has no address of its own: the slug that matched serves its own
     * locale, not the one before it in the chain.
     */
    public function testALocaleWithoutARouteOfItsOwnIsNotServedAtTheAddressOfAnother(): void
    {
        $news = $this->publishedNews();
        $this->contents()->edit($news, 'fr_CA', ['excerptTitle' => 'Le site ouvre au Québec']);
        $this->contents()->publish($news, 'fr_CA');

        $html = (string) $this->request('/fr_CA/news/ouverture')->getContent();

        self::assertStringContainsString('<p class="locale">fr_CA|fr|stayed</p>', $html);
        self::assertStringContainsString('<h1>Le site ouvre &amp; accueille</h1>', $html);
    }

    public function testADeletedRootIsNotServedAndItsSlugIsFree(): void
    {
        $news = $this->publishedNews();

        $this->contents()->delete($news);

        self::assertSame(404, $this->request('/fr/news/ouverture')->getStatusCode());

        $next = $this->contents()->create('news', 'fr', ['templateKey' => 'news', 'slug' => 'ouverture', 'excerptTitle' => 'Réouverture']);
        $this->contents()->publish($next, 'fr');

        self::assertStringContainsString('<h1>Réouverture</h1>', (string) $this->request('/fr/news/ouverture')->getContent());
    }

    public function testWhatIsNotServedIsNotFound(): void
    {
        $news = $this->publishedNews();

        self::assertSame(404, $this->request('/fr/news/inconnue')->getStatusCode(), 'an unknown slug');
        self::assertSame(404, $this->request('/en/news/ouverture')->getStatusCode(), 'a locale whose chain holds no content');
        self::assertSame(404, $this->request('/de/news/ouverture')->getStatusCode(), 'a locale that is not served');
        self::assertSame(404, $this->request('/fr-CA/news/ouverture')->getStatusCode(), 'a malformed locale');
        self::assertSame(404, $this->request('/fr/ouverture')->getStatusCode(), 'a slug of another kind');

        $this->contents()->unpublish($news, 'fr');

        self::assertSame(404, $this->request('/fr/news/ouverture')->getStatusCode(), 'an unpublished locale');
    }

    public function testADraftIsNeverServed(): void
    {
        $news = $this->publishedNews();
        $this->contents()->edit($news, 'fr', ['excerptTitle' => 'Brouillon']);

        $html = (string) $this->request('/fr/news/ouverture')->getContent();

        self::assertStringContainsString('<h1>Le site ouvre &amp; accueille</h1>', $html);
        self::assertStringNotContainsString('Brouillon', $html);
    }

    public function testARowWithoutTemplateKeyIsRenderedThroughTheDefaultTemplate(): void
    {
        $page = $this->contents()->create('static_page', 'fr', ['slug' => 'a-propos', 'bodySource' => 'À propos']);
        $this->contents()->publish($page, 'fr');

        $response = $this->request('/fr/a-propos');

        self::assertSame(200, $response->getStatusCode());
        self::assertSame("<main data-reference=\"static_page:1\"><p>À propos</p></main>\n", $response->getContent());
    }

    public function testARouteOfItsOwnServesItsSlugAndRedirectsThroughTheGeneratingRoute(): void
    {
        $page = $this->contents()->create('static_page', 'fr', ['slug' => 'a-propos', 'bodySource' => 'À propos']);
        $this->contents()->publish($page, 'fr');

        $response = $this->request('/fr/about');

        self::assertSame(200, $response->getStatusCode());
        self::assertStringContainsString('<p>À propos</p>', (string) $response->getContent());
        self::assertSame('/fr/a-propos', $this->service(ContentRuntime::class)->url($page, 'fr'), 'URLs are generated on the first route.');

        $this->contents()->edit($page, 'fr', ['slug' => 'qui-sommes-nous']);
        $this->contents()->publish($page, 'fr');
        $redirect = $this->request('/fr/about');

        self::assertSame(301, $redirect->getStatusCode());
        self::assertSame('/fr/qui-sommes-nous', $redirect->headers->get('Location'));
    }

    public function testTheRuntimeReadsLiveContentAndUrls(): void
    {
        $news = $this->publishedNews();
        $runtime = $this->service(ContentRuntime::class);
        $this->entityManager()->clear();

        self::assertSame('Le site ouvre & accueille', $runtime->content($news, 'fr')['excerptTitle'] ?? null);
        self::assertSame('Le site ouvre & accueille', $runtime->content($news->toString(), 'fr_CA')['excerptTitle'] ?? null);
        self::assertNull($runtime->content($news, 'en'), 'Nothing published in the chain.');
        self::assertNull($runtime->content(ContentReference::of('news', '0192f3c4-5d6e-7f80-9a1b-2c3d4e5f6a7b'), 'fr'));
        self::assertSame('http://localhost/fr/news/ouverture', $runtime->url($news, 'fr', true));
        self::assertNull($runtime->url($news, 'en'), 'No route in that locale.');
        self::assertSame('/fr/news/ouverture', $runtime->linkUrl(['resourceKey' => 'news', 'resourceId' => $news->resourceId, 'locale' => 'fr', 'url' => null]));
        self::assertNull($runtime->linkUrl(null));
        self::assertNull($runtime->linkUrl(['resourceKey' => null, 'resourceId' => null, 'locale' => null, 'url' => null]));
        self::assertNull($runtime->content($news, 'de'), 'A locale that is not served.');
        self::assertNull($runtime->content($news, 'fr-CA'), 'A malformed locale.');
        self::assertNull($runtime->content('not a reference', 'fr'));
        self::assertNull($runtime->content('news:abc', 'fr'), 'An identifier that cannot be a news.');
        self::assertNull($runtime->url($news, 'de'));
        self::assertNull($runtime->url('not a reference', 'fr'));
        self::assertNull($runtime->linkUrl(['resourceKey' => 'news', 'resourceId' => 'not an id!', 'locale' => null, 'url' => null], 'fr'));
        self::assertNull($runtime->linkUrl(['resourceKey' => 'news', 'resourceId' => $news->resourceId, 'locale' => 'en_us', 'url' => null]));
        self::assertSame('', $runtime->seo([]));
        self::assertSame('<meta name="robots" content="noindex, nofollow">', $runtime->seo(['seoNoIndex' => true, 'seoNoFollow' => true]));
        self::assertSame('<meta name="description" content="Extrait">', $runtime->seo(['seoDescription' => null, 'excerptDescription' => 'Extrait']));
    }

    private function publishedNews(): ContentReference
    {
        $news = $this->contents()->create('news', 'fr', [
            'templateKey' => 'news',
            'slug' => 'ouverture',
            'excerptTitle' => 'Le site ouvre & accueille',
            'seoDescription' => 'Une "grande" ouverture',
            'seoKeywords' => ['larp', 'ouverture'],
            'seoNoFollow' => true,
            'seoCanonicalUrl' => 'https://example.org/fr/ouverture',
            'link' => ['url' => 'https://example.org/plus'],
            'bodySource' => "Le site **ouvre**.\n\n<script>alert(1)</script>",
        ]);
        $this->contents()->publish($news, 'fr');

        return $news;
    }

    private function publishUnder(ContentReference $news, string $locale, string $slug): void
    {
        $this->contents()->edit($news, $locale, ['slug' => $slug]);
        $this->contents()->publish($news, $locale);
    }

    private function publishAnother(string $locale, string $slug): void
    {
        $another = $this->contents()->create('news', $locale, ['templateKey' => 'news', 'slug' => $slug, 'excerptTitle' => 'Une autre nouvelle']);
        $this->contents()->publish($another, $locale);
    }

    /**
     * The controller on routes of its own, asked for the slug `ouverture`.
     *
     * @param array<string, SymfonyRoute> $routes
     * @param array<string, string>       $parameters
     */
    private function serve(array $routes, string $matched, array $parameters, string $locale = 'fr_CA', bool $strict = true): Response
    {
        $collection = new RouteCollection();

        foreach ($routes as $name => $route) {
            $collection->add($name, $route);
        }

        $generator = new UrlGenerator($collection, new RequestContext());
        $generator->setStrictRequirements($strict);

        $locales = $this->service(DeclaredLocales::class);
        $repository = $this->service(RouteRepository::class);
        $controller = new ContentController(
            $locales,
            new ResourceRoutes(['news' => ['news_show', 'opening']]),
            new RouteResolver($repository),
            $this->service(ContentRootRepository::class),
            $this->service(LiveContentReader::class),
            $this->service(ContentNormalizer::class),
            $this->service(TemplateResolver::class),
            $this->service(Environment::class),
            $generator,
            $repository,
        );

        $request = new Request(attributes: ['_route' => $matched, '_route_params' => ['slug' => 'ouverture', ...$parameters], ...$parameters]);
        $request->setLocale($locale);
        $this->entityManager()->clear();

        return $controller($request, 'ouverture');
    }
}
