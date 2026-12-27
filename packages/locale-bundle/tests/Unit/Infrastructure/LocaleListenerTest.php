<?php

declare(strict_types=1);

namespace Phil\LocaleBundle\Tests\Unit\Infrastructure;

use Locale;
use Override;
use Phil\LocaleBundle\Application\LocaleResolver;
use Phil\LocaleBundle\Application\ResolvedLocale;
use Phil\LocaleBundle\Application\SiteLocales;
use Phil\LocaleBundle\Infrastructure\Http\LocaleListener;
use Phil\LocaleBundle\Infrastructure\Source\RouteSource;
use Phil\LocaleBundle\Tests\Unit\Fixture\StubSource;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\FinishRequestEvent;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\EventListener\LocaleAwareListener;
use Symfony\Component\HttpKernel\EventListener\LocaleListener as SymfonyLocaleListener;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Routing\RequestContext;
use Symfony\Component\Translation\LocaleSwitcher;

#[CoversClass(LocaleListener::class)]
final class LocaleListenerTest extends TestCase
{
    private const array LOCALES = ['en' => ['formats' => ['en_US', 'en_CA']], 'fr' => ['formats' => ['fr_CA', 'fr_FR']]];

    private string $phpLocale;

    private RequestStack $requests;

    private RequestContext $context;

    private LocaleSwitcher $switcher;

    private StubSource $browser;

    private StubSource $account;

    #[Override]
    protected function setUp(): void
    {
        $this->phpLocale = Locale::getDefault();
        $this->requests = new RequestStack();
        $this->context = new RequestContext();
        $this->switcher = new LocaleSwitcher('de', []);
        $this->browser = new StubSource('browser', ['en']);
        $this->account = new StubSource('account', [], true);
        Locale::setDefault('de');
    }

    #[Override]
    protected function tearDown(): void
    {
        Locale::setDefault($this->phpLocale);
    }

    public function testItListensBetweenTheTwoLocaleListenersOfSymfony(): void
    {
        self::assertSame([
            KernelEvents::REQUEST => [
                ['method' => 'resolve', 'priority' => 15, 'after' => SymfonyLocaleListener::class, 'before' => LocaleAwareListener::class],
                ['method' => 'resolveAuthenticated', 'priority' => 7],
            ],
            KernelEvents::RESPONSE => [['vary', 0]],
            KernelEvents::FINISH_REQUEST => [['restore', -32]],
        ], LocaleListener::getSubscribedEvents());
    }

    public function testTheRequestAndTheRouterFollowTheAnswer(): void
    {
        $request = new Request();
        $this->listener()->resolve($this->event($request));

        self::assertSame(['en', 'en'], [$request->getLocale(), $this->context->getParameter('_locale')]);
        self::assertSame('browser', LocaleListener::resolved($request)?->source);
        self::assertSame(0, $this->account->asked);
        self::assertSame('de', $this->switcher->getLocale());

        new LocaleListener($this->resolver(), new SiteLocales(self::LOCALES), $this->requests, null, null, true)->resolve($this->event($request));
        self::assertSame('en', $request->getLocale());
    }

    public function testTheAccountChangesTheAnswerOnceKnown(): void
    {
        $request = new Request();
        $listener = $this->listener();
        $listener->resolve($this->event($request));

        $this->account->requested = ['fr'];
        $listener->resolveAuthenticated($this->event($request));

        self::assertSame(['fr', 'fr', 'fr', 'fr_CA'], [$request->getLocale(), $this->context->getParameter('_locale'), $this->switcher->getLocale(), Locale::getDefault()]);
        self::assertSame('account', LocaleListener::resolved($request)?->source);

        $listener->resolveAuthenticated($this->event($request));
        self::assertSame(1, $this->account->asked);

        $request = new Request();
        $listener = new LocaleListener($this->resolver(), new SiteLocales(self::LOCALES), $this->requests, null, null, true);
        $listener->resolve($this->event($request));
        $listener->resolveAuthenticated($this->event($request));
        self::assertSame('fr', $request->getLocale());
    }

    public function testTheTranslatorIsLeftAloneWhenTheAccountChangesNothing(): void
    {
        $request = new Request();
        $listener = $this->listener();
        $listener->resolve($this->event($request));
        $listener->resolveAuthenticated($this->event($request));

        self::assertSame(1, $this->account->asked);
        self::assertSame(['de', 'en_US'], [$this->switcher->getLocale(), Locale::getDefault()]);
        self::assertContains('X-account', LocaleListener::resolved($request)->vary ?? []);
    }

    public function testTheLocaleOfPhpIsLeftToSymfonyWhenAsked(): void
    {
        $request = new Request();
        $listener = $this->listener(false);
        $listener->resolve($this->event($request));
        $listener->resolveAuthenticated($this->event($request));

        self::assertSame('en', Locale::getDefault());
    }

    public function testARequestAnotherListenerAnsweredIsSkipped(): void
    {
        $request = new Request();
        $this->listener()->resolveAuthenticated($this->event($request));

        self::assertSame('de', Locale::getDefault());
        self::assertNull(LocaleListener::resolved($request));

        $request->attributes->set(LocaleListener::ATTRIBUTE, 'fr');
        self::assertNull(LocaleListener::resolved($request));
    }

    public function testAFragmentHasTheAnswerOfThePageOrItsOwnLanguage(): void
    {
        $listener = $this->listener();
        $page = new Request();
        $this->requests->push($page);
        $listener->resolve($this->event($page));
        $answer = LocaleListener::resolved($page);

        foreach ([[], ['_locale' => 'en'], ['_locale' => 'de'], ['_locale' => 7]] as $attributes) {
            self::assertSame($answer, LocaleListener::resolved($this->fragment($listener, $attributes)));
        }

        $own = LocaleListener::resolved($this->fragment($listener, ['_locale' => 'fr']));
        self::assertSame(['fr', 'fr_CA', 'route', []], [$own?->locale->value, $own?->formatting->value, $own?->source, $own?->vary]);
    }

    /**
     * The firewall has run: a fragment asks nothing again, even when the page waited for the account.
     */
    public function testAFragmentNeverAsksForTheAccount(): void
    {
        $listener = $this->listener();
        $page = new Request();
        $this->requests->push($page);
        $listener->resolve($this->event($page));
        $fragment = $this->fragment($listener, []);
        $this->requests->push($fragment);
        $listener->resolveAuthenticated($this->event($fragment, false));

        self::assertSame(0, $this->account->asked);
        self::assertSame('en_US', Locale::getDefault());
    }

    /**
     * The router refused the address before the listener ran: the error page answers for both requests.
     */
    public function testAnErrorPageGivesItsLanguageToThePage(): void
    {
        $listener = $this->listener();
        $page = new Request();
        $this->requests->push($page);
        $error = $this->fragment($listener, []);

        self::assertInstanceOf(ResolvedLocale::class, LocaleListener::resolved($page));
        self::assertSame(LocaleListener::resolved($page), LocaleListener::resolved($error));
        self::assertSame(['en', 'en', 0], [$page->getLocale(), $error->getLocale(), $this->account->asked]);
    }

    public function testASubRequestWithoutAPageAsksEverySource(): void
    {
        $this->account->requested = ['fr'];
        self::assertSame('fr', $this->fragment($this->listener(), [])->getLocale());
    }

    public function testTheResponseVariesOnWhatWasRead(): void
    {
        $listener = $this->listener();
        $request = new Request();
        $response = new Response(headers: ['Vary' => 'Accept']);
        $listener->vary($this->response($request, $response));
        self::assertSame(['Accept'], $response->getVary());

        $listener->resolve($this->event($request));
        $listener->vary($this->response($request, $response, false));
        self::assertSame(['Accept'], $response->getVary());

        $listener->vary($this->response($request, $response));
        self::assertSame(['Accept', 'X-browser', 'X-Any'], $response->getVary());

        $request->attributes->set(LocaleListener::ATTRIBUTE, new ResolvedLocale(\Phil\LocaleDimensions\Locale::fromString('fr'), \Phil\LocaleDimensions\Locale::fromString('fr'), 'route'));
        $plain = new Response();
        $listener->vary($this->response($request, $plain));
        self::assertFalse($plain->headers->has('Vary'));
    }

    public function testThePageHasItsFormatsBackAfterAFragment(): void
    {
        $listener = $this->listener();
        $kernel = self::createStub(HttpKernelInterface::class);
        $page = new Request();
        $this->requests->push($page);
        $finish = new FinishRequestEvent($kernel, $page, HttpKernelInterface::MAIN_REQUEST);
        $listener->restore($finish);
        self::assertSame('de', Locale::getDefault());

        $fragment = new Request();
        $this->requests->push($fragment);
        $listener->restore($finish);
        self::assertSame('de', Locale::getDefault());

        $listener->resolve($this->event($page));
        Locale::setDefault('de');
        $listener->restore($finish);
        self::assertSame('en_US', Locale::getDefault());
    }

    /**
     * @param array<string, mixed> $attributes
     */
    private function fragment(LocaleListener $listener, array $attributes): Request
    {
        $fragment = new Request(attributes: $attributes);
        $this->requests->push($fragment);
        $listener->resolve($this->event($fragment, false));
        $this->requests->pop();

        return $fragment;
    }

    private function listener(bool $setsPhpLocale = true): LocaleListener
    {
        return new LocaleListener($this->resolver(), new SiteLocales(self::LOCALES), $this->requests, $this->context, $this->switcher, $setsPhpLocale);
    }

    private function resolver(): LocaleResolver
    {
        return new LocaleResolver(new SiteLocales(self::LOCALES), [new RouteSource(), $this->account, $this->browser]);
    }

    private function event(Request $request, bool $isMain = true): RequestEvent
    {
        return new RequestEvent(self::createStub(HttpKernelInterface::class), $request, $isMain ? HttpKernelInterface::MAIN_REQUEST : HttpKernelInterface::SUB_REQUEST);
    }

    private function response(Request $request, Response $response, bool $isMain = true): ResponseEvent
    {
        return new ResponseEvent(self::createStub(HttpKernelInterface::class), $request, $isMain ? HttpKernelInterface::MAIN_REQUEST : HttpKernelInterface::SUB_REQUEST, $response);
    }
}
