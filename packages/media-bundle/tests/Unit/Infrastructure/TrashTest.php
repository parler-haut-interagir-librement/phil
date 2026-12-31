<?php

declare(strict_types=1);

namespace Phil\MediaBundle\Tests\Unit\Infrastructure;

use Doctrine\ORM\EntityManager;
use Override;
use Phil\CreationDisclosure\DigitalSourceType;
use Phil\MediaBundle\Application\ImageFormat;
use Phil\MediaBundle\Application\MediaLibrary;
use Phil\MediaBundle\Application\UrlSigner;
use Phil\MediaBundle\Domain\Media\AiDisclosure;
use Phil\MediaBundle\Infrastructure\Doctrine\DoctrineMediaRepository;
use Phil\MediaBundle\Infrastructure\Http\MediaController;
use Phil\MediaBundle\Infrastructure\Image\GdImageProcessor;
use Phil\MediaBundle\Infrastructure\Storage\FilesystemStorage;
use Phil\MediaBundle\Infrastructure\Twig\MediaExtension;
use Phil\MediaBundle\Tests\Unit\Fixtures\Database;
use Phil\MediaBundle\Tests\Unit\Fixtures\Images;
use Phil\MediaBundle\Tests\Unit\Fixtures\MediaTrashHandler;
use Phil\MediaBundle\Tests\Unit\Fixtures\MemoryTrash;
use Phil\TrashBundle\Application\Trash;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\NativeClock;
use Symfony\Component\Config\FileLocator;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Controller\ArgumentResolver;
use Symfony\Component\HttpKernel\Controller\ControllerResolverInterface;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\EventListener\RouterListener;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\HttpCache\HttpCache;
use Symfony\Component\HttpKernel\HttpCache\Store;
use Symfony\Component\HttpKernel\HttpKernel;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Routing\Generator\UrlGenerator;
use Symfony\Component\Routing\Loader\PhpFileLoader;
use Symfony\Component\Routing\Matcher\UrlMatcher;
use Symfony\Component\Routing\RequestContext;

/**
 * A medium moved to the trash of phil/trash-bundle, by a handler written as its documentation shows: the row leaves its
 * table, the files stay for a restore. Every URL of the medium answers `404` at once, behind Symfony's `HttpCache` too,
 * which keeps the responses as a CDN would.
 */
#[CoversClass(MediaController::class)]
final class TrashTest extends TestCase
{
    private EntityManager $entityManager;

    private DoctrineMediaRepository $repository;

    private FilesystemStorage $storage;

    private MediaLibrary $library;

    private UrlGenerator $generator;

    private MediaExtension $urls;

    private HttpCache $cache;

    private string $cacheDirectory;

    protected function setUp(): void
    {
        $this->entityManager = Database::entityManager();
        $this->repository = new DoctrineMediaRepository($this->entityManager);
        $this->storage = new FilesystemStorage(Images::directory());
        $clock = new NativeClock();
        $this->library = new MediaLibrary($this->repository, $this->storage, new GdImageProcessor(), $clock, ['thumb' => ImageFormat::of('thumb', 100, 100, widths: [50])]);
        $routes = new PhpFileLoader(new FileLocator(\dirname(__DIR__, 3).'/config'))->load('routes.php');
        $routes->addPrefix('/media');

        $signer = new UrlSigner('secret');
        $this->generator = new UrlGenerator($routes, new RequestContext());
        $this->urls = new MediaExtension($this->generator, $signer, $clock);
        $controller = new MediaController($this->repository, $this->library, $signer, $clock);
        $events = new EventDispatcher();
        $requests = new RequestStack();
        $events->addSubscriber(new RouterListener(new UrlMatcher($routes, new RequestContext()), $requests));
        $events->addListener(KernelEvents::EXCEPTION, static function (ExceptionEvent $event): void {
            $exception = $event->getThrowable();
            $event->setResponse(new Response('', $exception instanceof HttpExceptionInterface ? $exception->getStatusCode() : Response::HTTP_INTERNAL_SERVER_ERROR));
        });
        $resolver = new readonly class($controller) implements ControllerResolverInterface {
            public function __construct(private MediaController $controller)
            {
            }

            #[Override]
            public function getController(Request $request): callable
            {
                $action = $request->attributes->get('_controller');
                \assert(\is_array($action) && \in_array($action[1] ?? null, ['original', 'format'], true));

                return 'original' === $action[1] ? $this->controller->original(...) : $this->controller->format(...);
            }
        };

        $this->cacheDirectory = sys_get_temp_dir().'/phil-media-trash-'.bin2hex(random_bytes(4));
        $this->cache = new HttpCache(new HttpKernel($events, $resolver, $requests, new ArgumentResolver()), new Store($this->cacheDirectory), options: ['debug' => true]);
    }

    #[Override]
    protected function tearDown(): void
    {
        new Filesystem()->remove($this->cacheDirectory);
    }

    public function testEveryUrlOfAMediumInTheTrashIsNotFoundAtOnceBehindACache(): void
    {
        $media = $this->library->upload(Images::file(Images::png(400, 200)), 'fête.png');
        $first = $this->urls->url($media, 'thumb', 'png');
        $served = $this->get($first);
        self::assertSame(Response::HTTP_OK, $served->getStatusCode());
        $this->library->replace($media, Images::file(Images::png(300, 300)), 'fête.png');

        $urls = [
            'original' => $this->urls->url($media),
            'original, until it expires' => new MediaExtension($this->generator, new UrlSigner('secret'), new NativeClock(), 3600)->url($media),
            'format' => $this->urls->url($media, 'thumb'),
            'narrower width' => $this->urls->url($media, 'thumb', 'png', 50),
            'original converted' => $this->urls->url($media, 'original', 'avif'),
        ];

        foreach ($urls as $case => $url) {
            self::assertSame(Response::HTTP_OK, $this->get($url)->getStatusCode(), $case);
            self::assertSame(Response::HTTP_OK, $this->get($url)->getStatusCode(), $case.', kept by the cache');
        }

        $replaced = $this->get($first);
        self::assertSame(Response::HTTP_NOT_FOUND, $replaced->getStatusCode(), 'the previous version, served before its replacement');

        new Trash(new MemoryTrash($this->entityManager), [new MediaTrashHandler($this->entityManager, $this->storage)], new NativeClock())->trash($media);

        $urls['with another query'] = $urls['format'].'&utm_source=feed';

        foreach ($urls as $case => $url) {
            $trashed = $this->get($url);
            self::assertSame(Response::HTTP_NOT_FOUND, $trashed->getStatusCode(), $case);
        }

        self::assertNotNull($this->storage->read($media->storageKey()), 'the files stay for a restore: the URLs are cut by the record');
    }

    public function testACacheThatHoldsTheFileIsAnsweredWithoutTheFileBeingRead(): void
    {
        $media = $this->library->upload(Images::file(Images::png(40, 20)), 'a.png');
        $url = $this->urls->url($media, 'thumb');
        $this->get($url);
        $served = $this->get($url);
        $etag = $served->getEtag();
        self::assertStringContainsString('valid', (string) $served->headers->get('X-Symfony-Cache'), 'asked again with its ETag');
        self::assertSame([true, true, '0'], [$served->headers->hasCacheControlDirective('immutable'), $served->headers->hasCacheControlDirective('max-age'), $served->headers->getCacheControlDirective('s-maxage')]);
        self::assertIsString($etag);
        self::assertSame('"'.hash('xxh128', json_encode([2, explode('?', $url)[0], [0.5, 0.5], null, 'none', $this->library->format('thumb')->fingerprint()], \JSON_THROW_ON_ERROR)).'"', $etag, 'the path, the focal point, the declared source type, the AI disclosure and the format');
        $this->library->focus($media, 0.1, 0.9);
        $moved = $this->get($url);
        self::assertNotSame($etag, $moved->getEtag(), 'another focal point is another rendering at the same path');
        self::assertStringContainsString('invalid', (string) $moved->headers->get('X-Symfony-Cache'));
        $etag = $moved->getEtag();
        self::assertIsString($etag);

        $this->storage->deletePrefix('formats/'.$media->id);
        $this->storage->deletePrefix('originals/'.$media->id);

        $request = Request::create('http://localhost'.$url, server: ['HTTP_IF_NONE_MATCH' => $etag]);
        $controller = new MediaController($this->repository, $this->library, new UrlSigner('secret'), new NativeClock());
        $notModified = $controller->format($request, $media->id, 1, 'thumb', 'webp');

        self::assertSame([Response::HTTP_NOT_MODIFIED, '', $etag, '0'], [$notModified->getStatusCode(), $notModified->getContent(), $notModified->getEtag(), $notModified->headers->getCacheControlDirective('s-maxage')]);

        $withoutTheFormat = new MediaController($this->repository, new MediaLibrary($this->repository, $this->storage, new GdImageProcessor(), new NativeClock()), new UrlSigner('secret'), new NativeClock());

        try {
            $withoutTheFormat->format($request, $media->id, 1, 'thumb', 'webp');
            self::fail('A format no longer declared is not kept alive by a 304.');
        } catch (NotFoundHttpException $notFoundHttpException) {
            self::assertSame('There is no format "thumb".', $notFoundHttpException->getMessage());
        }
    }

    public function testTheTagFollowsWhatAMediumDeclaresAndTheOriginalIsAnsweredWithoutBeingRead(): void
    {
        $media = $this->library->upload(Images::file(Images::png(40, 20)), 'a.png');
        $url = $this->urls->url($media);
        $converted = $this->urls->url($media, 'original', 'png');
        $tags = [$this->get($url)->getEtag(), $this->get($converted)->getEtag()];
        $media->license('CC0-1.0', AiDisclosure::Assisted);
        $tags[] = $this->get($converted)->getEtag();
        $media->disclose(DigitalSourceType::CompositeWithTrainedAlgorithmicMedia);
        $tags[] = $this->get($converted)->getEtag();
        $media->focus(0.5, 0.25);
        $tags[] = $this->get($converted)->getEtag();
        $media->focus(0.25, 0.25);
        $tags[] = $this->get($converted)->getEtag();

        self::assertNotContains(null, $tags);
        self::assertSame($tags, array_values(array_unique($tags)), 'the path, the AI disclosure, the source type, each coordinate');

        $etag = $this->get($url)->getEtag();
        self::assertIsString($etag);
        $this->storage->deletePrefix('originals/'.$media->id);
        $this->storage->deletePrefix('formats/'.$media->id);

        $request = Request::create('http://localhost'.$url, server: ['HTTP_IF_NONE_MATCH' => $etag]);
        $notModified = new MediaController($this->repository, $this->library, new UrlSigner('secret'), new NativeClock())->original($request, $media->id, 1);
        self::assertSame([Response::HTTP_NOT_MODIFIED, ''], [$notModified->getStatusCode(), $notModified->getContent()]);
    }

    private function get(string $url): Response
    {
        return $this->cache->handle(Request::create('http://localhost'.$url));
    }
}
