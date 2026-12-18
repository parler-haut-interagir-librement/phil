<?php

declare(strict_types=1);

namespace Phil\HttpCacheTagsBundle\Tests\Functional;

use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Override;
use Phil\HttpCacheTagsBundle\Application\ContextFingerprint;
use Phil\HttpCacheTagsBundle\Application\Invalidator;
use Phil\HttpCacheTagsBundle\Infrastructure\Console\PurgeScheduledCommand;
use Phil\HttpCacheTagsBundle\PhilHttpCacheTagsBundle;
use Phil\HttpCacheTagsBundle\Tests\Functional\App\Entity\Page;
use Phil\HttpCacheTagsBundle\Tests\Functional\App\RecordingVarnish;
use Phil\HttpCacheTagsBundle\Tests\Functional\App\TestKernel;
use PHPUnit\Framework\Attributes\CoversClass;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\HttpCache\HttpCache;
use Symfony\Component\HttpKernel\HttpCache\Store;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use Symfony\Component\HttpKernel\TerminableInterface;

#[CoversClass(PhilHttpCacheTagsBundle::class)]
final class HttpCacheTagsBundleTest extends KernelTestCase
{
    #[Override]
    protected static function getKernelClass(): string
    {
        return TestKernel::class;
    }

    #[Override]
    protected function setUp(): void
    {
        if (!ContainerBuilder::willBeAvailable('symfony/event-dispatcher', EventDispatcher::class, ['symfony/dependency-injection'])) {
            self::markTestSkipped('The event dispatcher is installed for development only: no kernel can boot.');
        }

        self::bootKernel();
        $entityManager = self::getContainer()->get('doctrine.orm.entity_manager');
        self::assertInstanceOf(EntityManagerInterface::class, $entityManager);
        new SchemaTool($entityManager)->createSchema($entityManager->getMetadataFactory()->getAllMetadata());
        $entityManager->persist(new Page('about', 'About us'));
        $entityManager->flush();

        // The page's creation is purged before the test starts.
        $invalidator = $this->service(Invalidator::class, Invalidator::class);
        self::assertSame(['page:about', 'page-list'], $invalidator->pending());
        $invalidator->flush();
    }

    public function testAPageIsTaggedAndPurgedWhenItChanges(): void
    {
        $kernel = self::$kernel;
        self::assertInstanceOf(HttpKernelInterface::class, $kernel);
        self::assertInstanceOf(TerminableInterface::class, $kernel);
        $varnish = $this->service(RecordingVarnish::class, RecordingVarnish::class);
        $varnish->purged = [];

        $request = Request::create('/fr/pages/about');
        $response = $kernel->handle($request);
        self::assertSame(['<h1>About us</h1>', 'page-list site:fr page:about menu late'], [trim((string) $response->getContent()), $response->headers->get('xkey')]);
        $kernel->terminate($request, $response);
        self::assertSame([], $varnish->purged);

        $rename = Request::create('/fr/pages/about', 'POST');
        $renamed = $kernel->handle($rename);
        self::assertFalse($renamed->headers->has('xkey'));
        self::assertSame([], $varnish->purged);
        $kernel->terminate($rename, $renamed);
        self::assertSame(['page:about page-list'], $varnish->purged);
    }

    /**
     * A shared cache keeps one catalogue per language and per answer to Global Privacy Control, as the page and its
     * inline fragment say through `Vary`; the page lives as long as its shortest fragment.
     */
    public function testASharedCacheKeepsOneVariantPerLanguageAndGpc(): void
    {
        $kernel = self::$kernel;
        self::assertInstanceOf(HttpKernelInterface::class, $kernel);
        $store = sys_get_temp_dir().'/phil-http-cache-tags-bundle-test/store-'.bin2hex(random_bytes(6));
        $cache = new HttpCache($kernel, new Store($store), null, ['debug' => true]);

        try {
            $french = $cache->handle($this->catalogue(['HTTP_ACCEPT_LANGUAGE' => 'fr-CA,fr;q=0.9']));
            self::assertSame(['<h1>Catalogue</h1>Ask', 'public, s-maxage=120', 'Accept-Language, Sec-GPC', 'catalogue late', 'GET /catalogue: miss, store'], $this->seen($french));

            $english = $cache->handle($this->catalogue(['HTTP_ACCEPT_LANGUAGE' => 'en']));
            self::assertSame(['<h1>Catalog</h1>Ask', 'GET /catalogue: miss, store'], [$this->seen($english)[0], $this->seen($english)[4]]);

            self::assertSame(['<h1>Catalogue</h1>Ask', 'GET /catalogue: fresh'], $this->content($cache->handle($this->catalogue(['HTTP_ACCEPT_LANGUAGE' => 'fr-CA,fr;q=0.9']))));
            self::assertSame(['<h1>Catalog</h1>Ask', 'GET /catalogue: fresh'], $this->content($cache->handle($this->catalogue(['HTTP_ACCEPT_LANGUAGE' => 'en']))));

            // The same language with Global Privacy Control is another variant; so is a request that names no language.
            self::assertSame(['<h1>Catalogue</h1>GPC', 'GET /catalogue: miss, store'], $this->content($cache->handle($this->catalogue(['HTTP_ACCEPT_LANGUAGE' => 'fr-CA,fr;q=0.9', 'HTTP_SEC_GPC' => '1']))));
            self::assertSame(['<h1>Catalogue</h1>GPC', 'GET /catalogue: fresh'], $this->content($cache->handle($this->catalogue(['HTTP_ACCEPT_LANGUAGE' => 'fr-CA,fr;q=0.9', 'HTTP_SEC_GPC' => '1']))));
            self::assertSame(['<h1>Catalogue</h1>Ask', 'GET /catalogue: miss, store'], $this->content($cache->handle($this->catalogue([]))));
            self::assertSame(['<h1>Catalogue</h1>Ask', 'GET /catalogue: fresh'], $this->content($cache->handle($this->catalogue([]))));
        } finally {
            new Filesystem()->remove($store);
        }
    }

    public function testAVisitorOutsideTheDefaultContextGetsAPrivatePageAndTheFingerprint(): void
    {
        $kernel = self::$kernel;
        self::assertInstanceOf(HttpKernelInterface::class, $kernel);
        $fingerprint = $this->service(ContextFingerprint::class, ContextFingerprint::class);
        self::assertNull($fingerprint->current());

        $request = Request::create('/fr/pages/about', cookies: ['currency' => 'USD']);
        $switched = $kernel->handle($request);
        $cookie = $switched->headers->getCookies()[0] ?? null;
        self::assertSame(['phil_cache_context', substr(hash_hmac('sha256', 'currency=USD', hash_hkdf('sha256', 'test', 32, 'phil_http_cache_tags.context')), 0, 32), 'private'], [$cookie?->getName(), $cookie?->getValue(), $switched->headers->get('Cache-Control')]);

        $again = $kernel->handle(Request::create('/fr/pages/about', cookies: ['currency' => 'USD', 'phil_cache_context' => (string) $cookie?->getValue()]));
        self::assertSame([[], 'public, s-maxage=600'], [$again->headers->getCookies(), $again->headers->get('Cache-Control')]);

        $unknown = $kernel->handle(Request::create('/fr/pages/about', cookies: ['currency' => 'GBP']));
        self::assertSame([[], 'private'], [$unknown->headers->getCookies(), $unknown->headers->get('Cache-Control')]);
    }

    public function testAPublicationByScheduleIsPurged(): void
    {
        $entityManager = $this->service('doctrine.orm.entity_manager', EntityManagerInterface::class);
        $entityManager->persist(new Page('launch', 'Launch', new DateTimeImmutable('2026-12-17 11:58:00+00:00')));
        $entityManager->persist(new Page('early', 'Early', new DateTimeImmutable('2026-12-17 11:50:00+00:00')));
        $entityManager->persist(new Page('later', 'Later', new DateTimeImmutable('2026-12-17 12:00:01+00:00')));
        $entityManager->flush();
        $this->service(Invalidator::class, Invalidator::class)->flush();
        $varnish = $this->service(RecordingVarnish::class, RecordingVarnish::class);
        $varnish->purged = [];

        $kernel = self::$kernel;
        self::assertNotNull($kernel);
        $command = new CommandTester(new Application($kernel)->find(PurgeScheduledCommand::NAME));

        self::assertSame(0, $command->execute([]));
        self::assertSame("1 scheduled changes, 2 tags purged.\n", $command->getDisplay());
        self::assertSame(['page:launch page-list'], $this->service(RecordingVarnish::class, RecordingVarnish::class)->purged);
        self::assertSame(0, $command->execute(['--window' => '900']));
        self::assertSame('2 scheduled changes, 3 tags purged.', trim($command->getDisplay()));
    }

    /**
     * @param array<string, string> $server
     */
    private function catalogue(array $server): Request
    {
        $request = Request::create('/catalogue', server: $server);

        // Request::create() names a language by default; a visitor's request may name none.
        if (!\array_key_exists('HTTP_ACCEPT_LANGUAGE', $server)) {
            $request->headers->remove('Accept-Language');
        }

        return $request;
    }

    /**
     * @return array{string, ?string, string, ?string, ?string}
     */
    private function seen(Response $response): array
    {
        return [$this->content($response)[0], $response->headers->get('Cache-Control'), implode(', ', $response->headers->all('Vary')), $response->headers->get('xkey'), $response->headers->get('X-Symfony-Cache')];
    }

    /**
     * @return array{string, ?string}
     */
    private function content(Response $response): array
    {
        return [str_replace("\n", '', trim((string) $response->getContent())), $response->headers->get('X-Symfony-Cache')];
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $class
     *
     * @return T
     */
    private function service(string $id, string $class): object
    {
        $service = self::getContainer()->get($id);
        self::assertInstanceOf($class, $service);

        return $service;
    }
}
