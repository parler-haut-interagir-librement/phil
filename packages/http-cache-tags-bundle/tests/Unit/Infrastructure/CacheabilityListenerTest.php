<?php

declare(strict_types=1);

namespace Phil\HttpCacheTagsBundle\Tests\Unit\Infrastructure;

use Closure;
use DateTimeImmutable;
use DateTimeInterface;
use LogicException;
use Phil\HttpCacheTagsBundle\Application\CacheContext;
use Phil\HttpCacheTagsBundle\Application\ContextFingerprint;
use Phil\HttpCacheTagsBundle\Application\ResponseTags;
use Phil\HttpCacheTagsBundle\Infrastructure\Http\ContextCookieListener;
use Phil\HttpCacheTagsBundle\Infrastructure\Http\ResponseTagsListener;
use Phil\HttpCacheTagsBundle\Infrastructure\Twig\CacheTagExtension;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;
use Symfony\Component\HttpKernel\Controller\ControllerResolverInterface;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\HttpCache\HttpCache;
use Symfony\Component\HttpKernel\HttpCache\Store;
use Symfony\Component\HttpKernel\HttpKernel;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use Symfony\Component\HttpKernel\KernelEvents;

#[CoversClass(ResponseTagsListener::class)]
#[CoversClass(ContextCookieListener::class)]
#[CoversClass(CacheTagExtension::class)]
final class CacheabilityListenerTest extends TestCase
{
    private const string DATE = 'Thu, 17 Dec 2026 12:00:00 GMT';

    public function testTheShortestLifetimeOfTheFragmentsLowersTheResponses(): void
    {
        self::assertSame('public, s-maxage=60', $this->leave('public, s-maxage=600', maxAge: 60)->headers->get('Cache-Control'));
        self::assertSame('max-age=30, public, s-maxage=60', $this->leave('public, s-maxage=600, max-age=30', maxAge: 60)->headers->get('Cache-Control'));
        self::assertSame('max-age=60, public, s-maxage=60', $this->leave('public, s-maxage=600, max-age=300', maxAge: 60)->headers->get('Cache-Control'));
        self::assertSame('max-age=60, public', $this->leave('public, max-age=300', maxAge: 60)->headers->get('Cache-Control'));
        self::assertSame('max-age=0, public, s-maxage=0', $this->leave('public, s-maxage=600, max-age=600', maxAge: 0)->headers->get('Cache-Control'));
        self::assertSame('public, s-maxage=0', $this->leave('public, s-maxage=600', maxAge: -5)->headers->get('Cache-Control'));

        // Only the lifetime changes: a private response stays private; a value that is no number is stale, 0.
        self::assertSame('private, s-maxage=60', $this->leave('private, s-maxage=600', maxAge: 60)->headers->get('Cache-Control'));
        self::assertSame('private, s-maxage=60', $this->leave('private, s-maxage=60', maxAge: 60)->headers->get('Cache-Control'));
        self::assertSame('public, s-maxage=0', $this->leave('public, s-maxage=abc', maxAge: 60)->headers->get('Cache-Control'));
        self::assertSame('public, s-maxage', $this->leave('public, s-maxage', maxAge: 60)->headers->get('Cache-Control'));

        // A response already as short, or not cached at all, keeps its header.
        self::assertSame('public, s-maxage=60', $this->leave('public, s-maxage=60', maxAge: 60)->headers->get('Cache-Control'));
        self::assertSame('public, s-maxage=30', $this->leave('public, s-maxage=30', maxAge: 60)->headers->get('Cache-Control'));
        self::assertSame('no-cache, private', $this->leave(null, maxAge: 60)->headers->get('Cache-Control'));
        self::assertSame('no-store, private', $this->leave('no-store', maxAge: 0)->headers->get('Cache-Control'));
        self::assertSame('public, s-maxage=600', $this->leave('public, s-maxage=600')->headers->get('Cache-Control'));
    }

    public function testAResponseFreshByItsExpiresOnlyGetsAMaxAge(): void
    {
        $response = $this->leave(null, maxAge: 60, expires: 'Thu, 17 Dec 2026 13:00:00 GMT');

        self::assertSame(60, $response->getMaxAge());
        self::assertSame('max-age=60, private', $response->headers->get('Cache-Control'));

        // Fresh by its Expires for exactly as long: nothing to lower, no max-age added.
        $even = $this->leave(null, maxAge: 3600, expires: 'Thu, 17 Dec 2026 13:00:00 GMT');
        self::assertSame([3600, 'private, must-revalidate'], [$even->getMaxAge(), $even->headers->get('Cache-Control')]);
    }

    public function testTheNextChangeOfTheContentEndsTheLifetime(): void
    {
        $inTenMinutes = new DateTimeImmutable('2026-12-17 12:10:00+00:00');
        $inAnHour = new DateTimeImmutable('2026-12-17 13:00:00+00:00');
        $past = new DateTimeImmutable('2026-12-17 11:00:00+00:00');
        $now = new DateTimeImmutable('2026-12-17 12:00:00+00:00');

        self::assertSame('public, s-maxage=600', $this->leave('public, s-maxage=3600', changes: [$inAnHour, $inTenMinutes])->headers->get('Cache-Control'));
        self::assertSame('public, s-maxage=600', $this->leave('public, s-maxage=3600', changes: [$past, $inTenMinutes, $now])->headers->get('Cache-Control'));
        self::assertSame('public, s-maxage=300', $this->leave('public, s-maxage=3600', maxAge: 300, changes: [$inTenMinutes])->headers->get('Cache-Control'));
        self::assertSame('public, s-maxage=600', $this->leave('public, s-maxage=3600', maxAge: 900, changes: [$inTenMinutes])->headers->get('Cache-Control'));
        self::assertSame('public, s-maxage=3600', $this->leave('public, s-maxage=3600', changes: [$past])->headers->get('Cache-Control'));

        // Symfony always dates a response; headers that give no date stand for a date that was lost.
        $undated = new Response();
        $undated->headers = new class(['Cache-Control' => 'public, s-maxage=3600']) extends ResponseHeaderBag {
            public function getDate(string $key, ?DateTimeInterface $default = null): ?DateTimeImmutable
            {
                return 'date' === strtolower($key) ? null : parent::getDate($key, $default);
            }
        };
        $tags = new ResponseTags();
        $tags->changesAt($inAnHour);
        new ResponseTagsListener($tags)->onResponse($this->event($undated));
        self::assertSame('public, s-maxage=0', $undated->headers->get('Cache-Control'));
    }

    public function testAFragmentGivesItsLifetimeAndVaryToThePage(): void
    {
        $tags = new ResponseTags();
        $listener = new ResponseTagsListener($tags);

        $listener->onResponse($this->event(new Response(null, Response::HTTP_OK, ['Cache-Control' => 'public, s-maxage=120', 'Vary' => 'Accept-Language']), HttpKernelInterface::SUB_REQUEST));
        $listener->onResponse($this->event(new Response(null, Response::HTTP_OK, ['Cache-Control' => 'public, max-age=300']), HttpKernelInterface::SUB_REQUEST));
        $listener->onResponse($this->event(new Response(null, Response::HTTP_OK, ['Vary' => ', ']), HttpKernelInterface::SUB_REQUEST));
        self::assertSame([120, ['Accept-Language'], false], [$tags->shortestMaxAge(), $tags->vary(), $tags->isPrivate()]);

        $listener->onResponse($this->event(new Response(null, Response::HTTP_OK, ['Cache-Control' => 'max-age=30', 'Vary' => 'Cookie, accept-language']), HttpKernelInterface::SUB_REQUEST));
        self::assertSame([30, ['Accept-Language', 'Cookie'], true], [$tags->shortestMaxAge(), $tags->vary(), $tags->isPrivate()]);

        $page = new Response(null, Response::HTTP_OK, ['Cache-Control' => 'public, s-maxage=600, max-age=600', 'Date' => self::DATE, 'Vary' => 'cookie']);
        $listener->onResponse($this->event($page));
        self::assertSame(['max-age=30, private', ['cookie', 'Accept-Language']], [$page->headers->get('Cache-Control'), $page->getVary()]);
        self::assertSame([null, [], false], [$tags->shortestMaxAge(), $tags->vary(), $tags->isPrivate()]);

        $shared = new Response(null, Response::HTTP_OK, ['Cache-Control' => 'public, s-maxage=600']);
        $listener->onResponse($this->event($shared));
        self::assertSame('public, s-maxage=600', $shared->headers->get('Cache-Control'));
    }

    /**
     * @return iterable<string, array{string, list<array<string, string>>, string}>
     */
    public static function fragments(): iterable
    {
        $both = 'public, max-age=600, s-maxage=900';
        yield 'a private fragment' => [$both, [['Cache-Control' => 'max-age=10, private']], 'max-age=10, private'];
        yield 'a private fragment already stale' => [$both, [['Cache-Control' => 'max-age=0, private']], 'max-age=0, private'];
        yield 'a private fragment fresh by its Expires' => [$both, [['Expires' => 'Thu, 17 Dec 2026 12:00:10 GMT']], 'max-age=10, private'];
        yield 'an Expires already past' => [$both, [['Cache-Control' => 'public', 'Expires' => 'Thu, 17 Dec 2026 11:00:00 GMT']], 'max-age=0, public, s-maxage=0'];
        yield 'a max-age before an Expires' => [$both, [['Cache-Control' => 'public, max-age=20', 'Expires' => 'Thu, 17 Dec 2026 12:00:10 GMT']], 'max-age=20, public, s-maxage=20'];
        yield 'an Expires before an s-maxage, for the browser' => [$both, [['Cache-Control' => 'public, s-maxage=30', 'Expires' => 'Thu, 17 Dec 2026 12:00:10 GMT']], 'max-age=10, public, s-maxage=30'];
        yield 'two lifetimes' => [$both, [['Cache-Control' => 'public, max-age=10, s-maxage=120']], 'max-age=10, public, s-maxage=120'];
        yield 'an s-maxage alone' => [$both, [['Cache-Control' => 'public, s-maxage=120']], 'max-age=120, public, s-maxage=120'];
        yield 'a page whose max-age a shared cache reads too' => ['public, max-age=600', [['Cache-Control' => 'public, max-age=100, s-maxage=10']], 'max-age=10, public'];
        yield 'a private page, for the browser alone' => ['private, max-age=600', [['Cache-Control' => 'public, max-age=100, s-maxage=10']], 'max-age=100, private'];

        foreach (['0' => 60, '45' => 15, '60' => 0, '90' => 0, '-5' => 60, 'soon' => 60] as $age => $left) {
            yield 'an Age of '.$age => ['public, max-age=600', [['Cache-Control' => 'public, max-age=60', 'Age' => (string) $age]], 'max-age='.$left.', public'];
        }

        yield 'an Age taken off both lifetimes' => [$both, [['Cache-Control' => 'public, max-age=60, s-maxage=100', 'Age' => '45']], 'max-age=15, public, s-maxage=55'];
        yield 'a lifetime that is no number' => [$both, [['Cache-Control' => 'public, max-age=soon, s-maxage=30']], 'max-age=0, public, s-maxage=30'];
        yield 'a lifetime without a value' => [$both, [['Cache-Control' => 'public, max-age']], 'max-age=0, public, s-maxage=0'];
        yield 'no-store' => ['public, s-maxage=600', [['Cache-Control' => 'no-store']], 'no-store, private'];
        yield 'no-store with a lifetime' => [$both, [['Cache-Control' => 'no-store, max-age=60, public']], 'no-store, private'];
        yield 'private without a lifetime' => ['public, s-maxage=600', [['Cache-Control' => 'private']], 'private'];
        yield 'private without a lifetime, the page keeps the one of the browser' => [$both, [['Cache-Control' => 'private']], 'max-age=600, private'];
        yield 'no-cache' => ['public, s-maxage=600', [['Cache-Control' => 'public, no-cache']], 'public, s-maxage=0'];
        yield 'no-cache with a lifetime' => [$both, [['Cache-Control' => 'no-cache, max-age=60, private']], 'max-age=0, private'];
        yield 'public without a lifetime' => [$both, [['Cache-Control' => 'public']], $both];
        yield 'nothing said' => ['public, s-maxage=600', [[]], 'public, s-maxage=600'];
        yield 'nothing said, with an ETag' => ['public, s-maxage=600', [['ETag' => '"a"']], 'public, s-maxage=600'];
        yield 'a page without a lifetime gains none' => ['public', [['Cache-Control' => 'public, max-age=60']], 'public'];
        yield 'the shortest of several' => [$both, [['Cache-Control' => 'public, max-age=10, s-maxage=120'], ['Cache-Control' => 'public, max-age=60, s-maxage=30']], 'max-age=10, public, s-maxage=30'];
        yield 'a shared fragment and a private one' => [$both, [['Cache-Control' => 'public, s-maxage=5'], ['Cache-Control' => 'max-age=30, private']], 'max-age=5, private'];
        yield 'no-store among others' => [$both, [['Cache-Control' => 'no-store'], ['Cache-Control' => 'public, max-age=60']], 'no-store, private'];
    }

    /**
     * @param list<array<string, string>> $fragments
     */
    #[DataProvider('fragments')]
    public function testThePageKeepsNoLongerThanItsFragmentsAllow(string $page, array $fragments, string $expected): void
    {
        foreach ([$fragments, array_reverse($fragments)] as $order) {
            $listener = new ResponseTagsListener(new ResponseTags());

            foreach ($order as $headers) {
                $listener->onResponse($this->event(new Response(null, Response::HTTP_OK, ['Date' => self::DATE, ...$headers]), HttpKernelInterface::SUB_REQUEST));
            }

            self::assertSame($this->directives($expected), $this->directives($this->page($listener, $page)));
            // The next page, without a fragment, keeps its own.
            self::assertSame($this->directives($page), $this->directives($this->page($listener, $page)));
        }
    }

    public function testAPageNeverStoredLosesItsExpires(): void
    {
        $tags = new ResponseTags();
        $tags->neverStore();

        $response = new Response(null, Response::HTTP_OK, ['Date' => self::DATE, 'Expires' => 'Thu, 17 Dec 2026 13:00:00 GMT']);
        new ResponseTagsListener($tags)->onResponse($this->event($response));

        self::assertSame(['no-store, private', false], [$response->headers->get('Cache-Control'), $response->headers->has('Expires')]);
    }

    public function testAPagePublicByItsExpiresTakesTheShortestOfTheTwoLifetimes(): void
    {
        $tags = new ResponseTags();
        $tags->lifetimes(100, 10);

        $response = new Response(null, Response::HTTP_OK, ['Cache-Control' => 'public', 'Date' => self::DATE, 'Expires' => 'Thu, 17 Dec 2026 13:00:00 GMT']);
        new ResponseTagsListener($tags)->onResponse($this->event($response));

        self::assertSame('max-age=10, public', $response->headers->get('Cache-Control'));
    }

    public function testTheNextChangeEndsBothLifetimes(): void
    {
        $tags = new ResponseTags();
        $tags->lifetimes(10, 900);
        $tags->changesAt(new DateTimeImmutable('2026-12-17 12:05:00+00:00'));

        self::assertSame('max-age=10, public, s-maxage=300', $this->page(new ResponseTagsListener($tags), 'public, max-age=600, s-maxage=900'));
    }

    public function testASharedCacheNeverServesAFragmentNotToBeStoredToTheNextVisitor(): void
    {
        $dispatcher = new EventDispatcher();
        $dispatcher->addListener(KernelEvents::RESPONSE, new ResponseTagsListener(new ResponseTags())->onResponse(...));

        $visits = 0;
        $resolver = new class($this->controllers($visits)) implements ControllerResolverInterface {
            /**
             * @param array<string, Closure(HttpKernelInterface): Response> $controllers
             */
            public function __construct(
                private readonly array $controllers,
                public ?HttpKernelInterface $kernel = null,
            ) {
            }

            public function getController(Request $request): callable
            {
                return fn (): Response => $this->controllers[$request->getPathInfo()]($this->kernel ?? throw new LogicException('No kernel.'));
            }
        };
        $resolver->kernel = new HttpKernel($dispatcher, $resolver);

        $store = sys_get_temp_dir().'/phil-http-cache-tags-'.bin2hex(random_bytes(8));

        try {
            $cache = new HttpCache($resolver->kernel, new Store($store));

            self::assertSame(['visit 1', 'visit 2'], [$cache->handle(Request::create('/own'))->getContent(), $cache->handle(Request::create('/own'))->getContent()]);
            self::assertSame(['visit 3', 'visit 3'], [$cache->handle(Request::create('/shared'))->getContent(), $cache->handle(Request::create('/shared'))->getContent()]);
        } finally {
            new Filesystem()->remove($store);
        }
    }

    public function testTheHeadersTheFragmentsVaryByAreAddedOnce(): void
    {
        $tags = new ResponseTags();
        $tags->varyBy('Accept-Language', 'Sec-GPC');

        $response = new Response(null, Response::HTTP_OK, ['Vary' => 'SEC-GPC']);
        new ResponseTagsListener($tags)->onResponse($this->event($response));
        self::assertSame(['SEC-GPC', 'Accept-Language'], $response->getVary());
        self::assertSame(['SEC-GPC', 'Accept-Language'], $response->headers->all('vary'));

        $tags->varyBy('Cookie');
        $known = new Response(null, Response::HTTP_OK, ['Vary' => ['Accept-Encoding, ', 'cookie']]);
        new ResponseTagsListener($tags)->onResponse($this->event($known));
        self::assertSame(['Accept-Encoding, ', 'cookie'], $known->headers->all('vary'));

        $none = new Response();
        new ResponseTagsListener(new ResponseTags())->onResponse($this->event($none));
        self::assertFalse($none->headers->has('Vary'));
    }

    public function testATemplateSaysWhatItsFragmentNeeds(): void
    {
        $tags = new ResponseTags();
        $twig = new CacheTagExtension($tags);

        self::assertSame(['', '', '', '', ''], [$twig->maxAge(90), $twig->maxAge(30), $twig->changesAt(new DateTimeImmutable('2026-12-18 00:00:00+00:00')), $twig->changesAt(null), $twig->vary('Accept-Language', 'Sec-GPC')]);
        self::assertSame(30, $tags->shortestMaxAge());
        self::assertEquals([new DateTimeImmutable('2026-12-18 00:00:00+00:00')], $tags->changes());
        self::assertSame(['Accept-Language', 'Sec-GPC'], $tags->vary());
    }

    public function testTheContextCookieFollowsTheFingerprint(): void
    {
        $usd = new ContextFingerprint([$this->currency('USD')], 'secret', 32);
        $fingerprint = $usd->current();
        self::assertIsString($fingerprint);

        $set = $this->cookie($usd, Request::create('https://shop.test/'));
        $cookie = $set->headers->getCookies()[0] ?? null;
        self::assertInstanceOf(Cookie::class, $cookie);
        self::assertSame(['phil_cache_context', $fingerprint, 0, '/', null, true, true, false, Cookie::SAMESITE_LAX], [$cookie->getName(), $cookie->getValue(), $cookie->getExpiresTime(), $cookie->getPath(), $cookie->getDomain(), $cookie->isSecure(), $cookie->isHttpOnly(), $cookie->isRaw(), $cookie->getSameSite()]);
        self::assertSame('private', $set->headers->get('Cache-Control'));
        self::assertFalse(($this->cookie($usd, Request::create('http://shop.test/'))->headers->getCookies()[0] ?? null)?->isSecure() ?? true);

        $kept = $this->cookie($usd, Request::create('/', cookies: ['phil_cache_context' => $fingerprint]));
        self::assertSame([[], 'public, s-maxage=600'], [$kept->headers->getCookies(), $kept->headers->get('Cache-Control')]);

        $cad = new ContextFingerprint([$this->currency('CAD')], 'secret', 32);
        $cleared = $this->cookie($cad, Request::create('https://shop.test/', cookies: ['phil_cache_context' => $fingerprint]));
        $gone = $cleared->headers->getCookies()[0] ?? null;
        self::assertInstanceOf(Cookie::class, $gone);
        self::assertSame(['phil_cache_context', null, '/', true, true, Cookie::SAMESITE_LAX, true], [$gone->getName(), $gone->getValue(), $gone->getPath(), $gone->isSecure(), $gone->isHttpOnly(), $gone->getSameSite(), $gone->isCleared()]);
        self::assertSame('private', $cleared->headers->get('Cache-Control'));

        $default = $this->cookie($cad, Request::create('/'));
        self::assertSame([[], 'public, s-maxage=600'], [$default->headers->getCookies(), $default->headers->get('Cache-Control')]);

        // A cookie of another name is not the fingerprint.
        $named = new Response(null, Response::HTTP_OK, ['Cache-Control' => 'public, s-maxage=600']);
        new ContextCookieListener($usd, 'ctx')->onResponse($this->event($named, request: Request::create('/', cookies: ['phil_cache_context' => $fingerprint])));
        self::assertSame('ctx', ($named->headers->getCookies()[0] ?? null)?->getName());
    }

    public function testAFingerprintMatchedOnlyInPartOrSentAsAnArrayIsSetAgain(): void
    {
        $usd = new ContextFingerprint([$this->currency('USD')], 'secret', 32);
        $fingerprint = $usd->current();
        self::assertIsString($fingerprint);

        foreach ([substr($fingerprint, 0, -1), $fingerprint.'0', [$fingerprint]] as $sent) {
            $response = $this->cookie($usd, Request::create('/', cookies: ['phil_cache_context' => $sent]));

            self::assertSame([$fingerprint, 'private'], [($response->headers->getCookies()[0] ?? null)?->getValue(), $response->headers->get('Cache-Control')]);
        }

        // Back to the defaults, a cookie that is no string is cleared all the same.
        $cad = new ContextFingerprint([$this->currency('CAD')], 'secret', 32);
        $cleared = $this->cookie($cad, Request::create('/', cookies: ['phil_cache_context' => [$fingerprint]]));
        self::assertTrue(($cleared->headers->getCookies()[0] ?? null)?->isCleared());
    }

    public function testAnUndeclaredContextValueMakesThePagePrivate(): void
    {
        $response = $this->cookie(new ContextFingerprint([$this->currency('GBP')], 'secret', 32), Request::create('/'));

        self::assertSame([[], 'private'], [$response->headers->getCookies(), $response->headers->get('Cache-Control')]);
    }

    public function testASubRequestLeavesTheCookieAlone(): void
    {
        $fragment = new Response(null, Response::HTTP_OK, ['Cache-Control' => 'public, s-maxage=600']);
        new ContextCookieListener(new ContextFingerprint([$this->currency('GBP')], 'secret', 32))->onResponse($this->event($fragment, HttpKernelInterface::SUB_REQUEST));

        self::assertSame([[], 'public, s-maxage=600'], [$fragment->headers->getCookies(), $fragment->headers->get('Cache-Control')]);
    }

    /**
     * Two pages kept ten minutes by a shared cache, each showing a fragment that counts the visits; that of `/own` is
     * not to be stored.
     *
     * @return array<string, Closure(HttpKernelInterface): Response>
     */
    private function controllers(int &$visits): array
    {
        $fragment = static function (string $cacheControl) use (&$visits): Closure {
            return static function () use ($cacheControl, &$visits): Response {
                return new Response('visit '.++$visits, Response::HTTP_OK, ['Cache-Control' => $cacheControl]);
            };
        };
        $page = static fn (string $path): Closure => static fn (HttpKernelInterface $kernel): Response => new Response((string) $kernel->handle(Request::create($path), HttpKernelInterface::SUB_REQUEST)->getContent(), Response::HTTP_OK, ['Cache-Control' => 'public, s-maxage=600']);

        return ['/own' => $page('/own/fragment'), '/own/fragment' => $fragment('no-store'), '/shared' => $page('/shared/fragment'), '/shared/fragment' => $fragment('public, s-maxage=600')];
    }

    private function page(ResponseTagsListener $listener, string $cacheControl): string
    {
        $response = new Response(null, Response::HTTP_OK, ['Cache-Control' => $cacheControl, 'Date' => self::DATE]);
        $listener->onResponse($this->event($response));

        return (string) $response->headers->get('Cache-Control');
    }

    /**
     * @return list<string>
     */
    private function directives(string $cacheControl): array
    {
        $directives = explode(', ', $cacheControl);
        sort($directives);

        return $directives;
    }

    /**
     * @param list<DateTimeImmutable> $changes
     */
    private function leave(?string $cacheControl, ?int $maxAge = null, array $changes = [], ?string $expires = null): Response
    {
        $tags = new ResponseTags();

        if (null !== $maxAge) {
            $tags->maxAge($maxAge);
        }

        foreach ($changes as $change) {
            $tags->changesAt($change);
        }

        $headers = ['Date' => self::DATE];

        if (null !== $cacheControl) {
            $headers['Cache-Control'] = $cacheControl;
        }

        if (null !== $expires) {
            $headers['Expires'] = $expires;
        }

        $response = new Response(null, Response::HTTP_OK, $headers);
        new ResponseTagsListener($tags)->onResponse($this->event($response));

        return $response;
    }

    private function cookie(ContextFingerprint $fingerprint, Request $request): Response
    {
        $response = new Response(null, Response::HTTP_OK, ['Cache-Control' => 'public, s-maxage=600']);
        new ContextCookieListener($fingerprint)->onResponse($this->event($response, request: $request));

        return $response;
    }

    private function event(Response $response, int $type = HttpKernelInterface::MAIN_REQUEST, ?Request $request = null): ResponseEvent
    {
        return new ResponseEvent(self::createStub(HttpKernelInterface::class), $request ?? Request::create('/'), $type, $response);
    }

    private function currency(string $current): CacheContext
    {
        return new readonly class($current) implements CacheContext {
            public function __construct(
                private string $current,
            ) {
            }

            public function name(): string
            {
                return 'currency';
            }

            public function values(): array
            {
                return ['CAD', 'USD'];
            }

            public function current(): string
            {
                return $this->current;
            }
        };
    }
}
