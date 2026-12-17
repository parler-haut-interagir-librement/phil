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
use Phil\ShareLinksBundle\PhilShareLinksBundle;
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

        for ($try = 0; $try < 6; ++$try) {
            $statuses[] = $kernel->handle(Request::create('/s/'.$issued->token, 'POST', ['password' => 'guess']), HttpKernelInterface::MAIN_REQUEST, false)->getStatusCode();
        }

        self::assertSame([422, 422, 422, 422, 422, 429], $statuses);
        self::assertSame(Response::HTTP_OK, $kernel->handle(Request::create('/s/'.$issued->token), HttpKernelInterface::MAIN_REQUEST, false)->getStatusCode());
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
