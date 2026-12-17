<?php

declare(strict_types=1);

namespace Phil\ShareLinksBundle\Tests\Functional;

use DateTimeImmutable;
use Override;
use Phil\ShareLinks\Contract\DailySalts;
use Phil\ShareLinks\Contract\ShareLinkStore;
use Phil\ShareLinks\Contract\VisitStore;
use Phil\ShareLinks\SharedResource;
use Phil\ShareLinks\ShareLinks;
use Phil\ShareLinks\TokenHasher;
use Phil\ShareLinksBundle\Infrastructure\Http\SharedPageHeaders;
use Phil\ShareLinksBundle\Infrastructure\Subscription\Subscriptions;
use Phil\ShareLinksBundle\PhilShareLinksBundle;
use Phil\ShareLinksBundle\Tests\Functional\App\SentEmails;
use Phil\ShareLinksBundle\Tests\Functional\App\TestKernel;
use PHPUnit\Framework\Attributes\CoversClass;
use Psr\Cache\CacheItemPoolInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\HttpKernelInterface;

/**
 * The bundle in an application: a link opens the application's page with the headers of a shared page, and its
 * password form stops at the limiter the bundle defines in FrameworkBundle.
 */
#[CoversClass(PhilShareLinksBundle::class)]
#[CoversClass(SharedPageHeaders::class)]
final class ShareLinksTest extends KernelTestCase
{
    #[Override]
    protected static function getKernelClass(): string
    {
        return TestKernel::class;
    }

    public function testALinkOpensTheApplicationsPageAsASharedPage(): void
    {
        $kernel = self::bootKernel();
        $issued = $this->links()->create('l-1', 'Beta testers', new SharedResource('document', 'handbook'), 'owner', new DateTimeImmutable());

        $response = $kernel->handle(Request::create('/s/press.'.$issued->token), HttpKernelInterface::MAIN_REQUEST, false);

        self::assertSame(Response::HTTP_OK, $response->getStatusCode());
        self::assertSame('The handbook handbook', $response->getContent());
        self::assertSame('no-store, private', $response->headers->get('Cache-Control'));
        self::assertSame('no-referrer', $response->headers->get('Referrer-Policy'));
        self::assertSame('noindex, nofollow', $response->headers->get('X-Robots-Tag'));
        self::assertSame(1, $this->links()->visits('l-1')->total);
    }

    public function testThePasswordFormStopsAfterFiveTries(): void
    {
        $kernel = self::bootKernel();
        // The application's own service hashes at the default cost; a cheaper hash keeps the test fast.
        $issued = $this->links(['cost' => 4])->create('l-1', 'Beta testers', new SharedResource('document', 'handbook'), 'owner', new DateTimeImmutable(), password: 'open sesame');
        $tries = self::getContainer()->get('cache.rate_limiter');
        self::assertInstanceOf(CacheItemPoolInterface::class, $tries);
        $tries->clear();
        $statuses = [];

        [$session, $csrfToken] = $this->passwordForm($kernel, $issued->token);

        for ($try = 0; $try < 6; ++$try) {
            $statuses[] = $kernel->handle(Request::create('/s/'.$issued->token, 'POST', ['password' => 'guess', '_token' => $csrfToken], $session), HttpKernelInterface::MAIN_REQUEST, false)->getStatusCode();
        }

        self::assertSame([422, 422, 422, 422, 422, 429], $statuses);
        self::assertSame(Response::HTTP_OK, $kernel->handle(Request::create('/s/'.$issued->token), HttpKernelInterface::MAIN_REQUEST, false)->getStatusCode());
    }

    public function testAPasswordPostedWithoutTheTokenOfItsSessionIsRefused(): void
    {
        $kernel = self::bootKernel();
        $issued = $this->links(['cost' => 4])->create('l-1', 'Beta testers', new SharedResource('document', 'handbook'), 'owner', new DateTimeImmutable(), password: 'open sesame');
        [$session, $csrfToken] = $this->passwordForm($kernel, $issued->token);

        $without = $kernel->handle(Request::create('/s/'.$issued->token, 'POST', ['password' => 'open sesame'], $session), HttpKernelInterface::MAIN_REQUEST, false);
        $elsewhere = $kernel->handle(Request::create('/s/'.$issued->token, 'POST', ['password' => 'open sesame', '_token' => $csrfToken]), HttpKernelInterface::MAIN_REQUEST, false);
        $with = $kernel->handle(Request::create('/s/'.$issued->token, 'POST', ['password' => 'open sesame', '_token' => $csrfToken], $session), HttpKernelInterface::MAIN_REQUEST, false);

        self::assertSame(Response::HTTP_FORBIDDEN, $without->getStatusCode());
        self::assertSame(Response::HTTP_FORBIDDEN, $elsewhere->getStatusCode());
        self::assertSame(Response::HTTP_SEE_OTHER, $with->getStatusCode());
    }

    public function testAReaderSubscribesThenConfirmsFromTheEmail(): void
    {
        $kernel = self::bootKernel();
        $issued = $this->links()->create('l-1', 'Beta testers', new SharedResource('document', 'handbook'), 'owner', new DateTimeImmutable());
        $limiter = self::getContainer()->get('cache.rate_limiter');
        self::assertInstanceOf(CacheItemPoolInterface::class, $limiter);
        $limiter->clear();
        $address = 'press-kit.'.$issued->token;
        [$session, $csrfToken] = $this->form($kernel, '/s/'.$address.'/subscribe');

        $refused = $kernel->handle(Request::create('/s/'.$address.'/subscribe', 'POST', ['email' => 'reader@example.com'], $session), HttpKernelInterface::MAIN_REQUEST, false);
        $sent = self::getContainer()->get(SentEmails::class);
        self::assertInstanceOf(SentEmails::class, $sent);
        self::assertSame(Response::HTTP_FORBIDDEN, $refused->getStatusCode());
        self::assertSame(0, $sent->count());

        $asked = $kernel->handle(Request::create('/s/'.$address.'/subscribe', 'POST', ['email' => 'reader@example.com', '_token' => $csrfToken], $session), HttpKernelInterface::MAIN_REQUEST, false);
        self::assertSame(Response::HTTP_OK, $asked->getStatusCode());
        self::assertSame('no-referrer', $asked->headers->get('Referrer-Policy'));
        self::assertSame(1, $sent->count());
        self::assertSame(1, preg_match('#https?://[^/]+(/s/subscription/[A-Za-z0-9_-]{43})#', $sent->text(0), $link));

        $confirmed = $kernel->handle(Request::create($link[1], 'POST', ['_token' => $csrfToken], $session), HttpKernelInterface::MAIN_REQUEST, false);
        self::assertSame(Response::HTTP_OK, $confirmed->getStatusCode());

        $subscriptions = self::getContainer()->get(Subscriptions::class);
        self::assertInstanceOf(Subscriptions::class, $subscriptions);
        self::assertSame(1, $subscriptions->changed(new SharedResource('document', 'handbook'), 'Chapter 2 rewritten.'));
        self::assertSame(2, $sent->count());
        self::assertStringContainsString('Chapter 2 rewritten.', $sent->text(1));
    }

    /**
     * Opens the password form of a link as a browser would: the cookie of its session and the CSRF token of the form.
     *
     * @return array{array<string, string>, string}
     */
    private function passwordForm(HttpKernelInterface $kernel, string $address): array
    {
        return $this->form($kernel, '/s/'.$address);
    }

    /**
     * @return array{array<string, string>, string}
     */
    private function form(HttpKernelInterface $kernel, string $path): array
    {
        $form = $kernel->handle(Request::create($path), HttpKernelInterface::MAIN_REQUEST, false);
        self::assertSame(1, preg_match('/name="_token" value="([^"]+)"/', (string) $form->getContent(), $token));
        $session = [];
        foreach ($form->headers->getCookies() as $cookie) {
            $session[$cookie->getName()] = (string) $cookie->getValue();
        }

        self::assertNotSame([], $session);

        return [$session, $token[1]];
    }

    /**
     * @param array<string, mixed> $passwordOptions
     */
    private function links(array $passwordOptions = []): ShareLinks
    {
        $container = self::getContainer();
        $links = $container->get(ShareLinks::class);
        self::assertInstanceOf(ShareLinks::class, $links);

        if ([] === $passwordOptions) {
            return $links;
        }

        $store = $container->get(ShareLinkStore::class);
        $visits = $container->get(VisitStore::class);
        $salts = $container->get(DailySalts::class);
        $tokens = $container->get(TokenHasher::class);
        self::assertInstanceOf(ShareLinkStore::class, $store);
        self::assertInstanceOf(VisitStore::class, $visits);
        self::assertInstanceOf(DailySalts::class, $salts);
        self::assertInstanceOf(TokenHasher::class, $tokens);

        return new ShareLinks($store, $visits, $salts, $tokens, passwordOptions: $passwordOptions);
    }
}
