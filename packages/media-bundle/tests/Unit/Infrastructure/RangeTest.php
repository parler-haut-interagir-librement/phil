<?php

declare(strict_types=1);

namespace Phil\MediaBundle\Tests\Unit\Infrastructure;

use Closure;
use DateTimeImmutable;
use LogicException;
use Override;
use Phil\BrowserSecurityBundle\Application\UserContentPolicy;
use Phil\MediaBundle\Application\Contract\StreamingMediaStorage;
use Phil\MediaBundle\Application\MediaLibrary;
use Phil\MediaBundle\Application\UrlSigner;
use Phil\MediaBundle\Domain\Model\Media;
use Phil\MediaBundle\Domain\ValueObject\FileInfo;
use Phil\MediaBundle\Infrastructure\Doctrine\DoctrineMediaRepository;
use Phil\MediaBundle\Infrastructure\Http\MediaController;
use Phil\MediaBundle\Infrastructure\Image\GdImageProcessor;
use Phil\MediaBundle\Tests\Unit\Fixtures\Database;
use Phil\MediaBundle\Tests\Unit\Fixtures\Images;
use Phil\MediaBundle\Tests\Unit\Fixtures\NetworkStream;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * A file that is not an image, served as a stream and by parts (RFC 9110, 14).
 */
#[CoversClass(MediaController::class)]
final class RangeTest extends TestCase
{
    private DoctrineMediaRepository $repository;

    private UrlSigner $signer;

    private MockClock $clock;

    protected function setUp(): void
    {
        $this->repository = new DoctrineMediaRepository(Database::entityManager());
        $this->signer = new UrlSigner('secret');
        $this->clock = new MockClock(new DateTimeImmutable('2026-11-04 12:00 UTC'));
    }

    /**
     * @return iterable<string, array{string, int, int}>
     */
    public static function parts(): iterable
    {
        yield 'the first bytes' => ['bytes=0-99', 0, 99];
        yield 'the first byte' => ['bytes=0-0', 0, 0];
        yield 'from a byte on' => ['bytes=100-', 100, 999];
        yield 'the last byte' => ['bytes=999-', 999, 999];
        yield 'the last bytes' => ['bytes=-500', 500, 999];
        yield 'more last bytes than there are' => ['bytes=-5000', 0, 999];
        yield 'an end past the end' => ['bytes=900-5000', 900, 999];
        yield 'an end past what an integer holds' => ['bytes=900-99999999999999999999', 900, 999];
        yield 'the unit in capitals' => ['Bytes=1-1', 1, 1];
    }

    #[DataProvider('parts')]
    public function testAPartIsServedAlone(string $range, int $first, int $last): void
    {
        $contents = $this->contents(1000);
        $part = substr($contents, $first, $last - $first + 1);
        $streams = [
            'a file' => static fn (): mixed => self::memory($contents),
            'a stream that does not move' => static fn (): mixed => NetworkStream::open($contents),
            'a pipe' => static fn (): mixed => self::pipe($contents),
        ];

        foreach ($streams as $kind => $open) {
            $media = $this->medium(1000);
            $response = $this->controller($open)->original($this->request($media, ['Range' => $range]), $media->id, 1);

            self::assertSame(
                [Response::HTTP_PARTIAL_CONTENT, \sprintf('bytes %d-%d/1000', $first, $last), (string) \strlen($part), 'bytes', 'audio/mpeg'],
                [$response->getStatusCode(), $response->headers->get('Content-Range'), $response->headers->get('Content-Length'), $response->headers->get('Accept-Ranges'), $response->headers->get('Content-Type')],
                $kind,
            );
            self::assertSame($part, $this->sent($response), $kind);
        }
    }

    #[TestWith(['bytes=1000-'])]
    #[TestWith(['bytes=1000-1001'])]
    #[TestWith(['bytes=99999999999999999999-'])]
    #[TestWith(['bytes=-0'])]
    public function testAPartOutsideTheFileIsRefused(string $range): void
    {
        $media = $this->medium(1000);
        $response = $this->controller(fn (): mixed => NetworkStream::open($this->contents(1000)))->original($this->request($media, ['Range' => $range]), $media->id, 1);

        self::assertSame([Response::HTTP_REQUESTED_RANGE_NOT_SATISFIABLE, 'bytes */1000', ''], [$response->getStatusCode(), $response->headers->get('Content-Range'), $response->getContent()]);
        self::assertTrue($response->headers->hasCacheControlDirective('no-store'));
        self::assertSame(1, NetworkStream::$closed);
    }

    /**
     * @param array<string, string> $headers
     */
    #[TestWith([[]])]
    #[TestWith([['Range' => 'bytes=0-1,5-6']])]
    #[TestWith([['Range' => 'bytes=9-1']])]
    #[TestWith([['Range' => 'bytes=-']])]
    #[TestWith([['Range' => 'bytes=a-b']])]
    #[TestWith([['Range' => "bytes=0-1\n"]])]
    #[TestWith([['Range' => 'items=0-1']])]
    #[TestWith([['Range' => 'x bytes=0-1']])]
    #[TestWith([['Range' => 'bytes=0-1', 'If-Range' => '"another"']])]
    #[TestWith([['Range' => 'bytes=0-1', 'If-Range' => 'Wed, 04 Nov 2026 12:00:00 GMT']])]
    public function testTheWholeFileIsServedOtherwise(array $headers): void
    {
        $media = $this->medium(1000);
        $response = $this->controller(fn (): mixed => NetworkStream::open($this->contents(1000)))->original($this->request($media, $headers), $media->id, 1);

        self::assertSame([Response::HTTP_OK, null, '1000', 'bytes'], [$response->getStatusCode(), $response->headers->get('Content-Range'), $response->headers->get('Content-Length'), $response->headers->get('Accept-Ranges')]);
        self::assertSame(0, NetworkStream::$closed);
        self::assertSame($this->contents(1000), $this->sent($response));
        self::assertSame(1, NetworkStream::$closed);
    }

    public function testAPartIsServedForTheSameFileOnly(): void
    {
        $media = $this->medium(1000);
        $controller = $this->controller(fn (): mixed => self::memory($this->contents(1000)));
        $etag = (string) $controller->original($this->request($media), $media->id, 1)->getEtag();

        self::assertSame(Response::HTTP_PARTIAL_CONTENT, $controller->original($this->request($media, ['Range' => 'bytes=0-1', 'If-Range' => $etag]), $media->id, 1)->getStatusCode());
        self::assertSame(Response::HTTP_NOT_MODIFIED, $controller->original($this->request($media, ['Range' => 'bytes=0-1', 'If-None-Match' => $etag]), $media->id, 1)->getStatusCode());
    }

    public function testTheHeadersAreAskedForWithoutTheFile(): void
    {
        $media = $this->medium(1000);
        $request = $this->request($media, ['Range' => 'bytes=0-1']);
        $request->setMethod('HEAD');

        $response = $this->controller(fn (): mixed => NetworkStream::open($this->contents(1000)))->original($request, $media->id, 1);

        self::assertSame(1, NetworkStream::$closed);
        self::assertSame([Response::HTTP_OK, '1000', ''], [$response->getStatusCode(), $response->headers->get('Content-Length'), $this->sent($response)]);
    }

    public function testAnEmptyFileHasNoPart(): void
    {
        $media = $this->medium(0);
        $response = $this->controller(static fn (): mixed => self::memory(''))->original($this->request($media, ['Range' => 'bytes=0-1']), $media->id, 1);

        self::assertSame([Response::HTTP_OK, '0', ''], [$response->getStatusCode(), $response->headers->get('Content-Length'), $this->sent($response)]);
    }

    /**
     * The size the storage tells wins over the one kept, so that the length announced is the one sent.
     */
    public function testTheSizeOfTheStreamIsTheOneAnnounced(): void
    {
        $media = $this->medium(1000);
        $response = $this->controller(static fn (): mixed => self::memory('abc'))->original($this->request($media, ['Range' => 'bytes=1-']), $media->id, 1);

        self::assertSame(['bytes 1-2/3', '2', 'bc'], [$response->headers->get('Content-Range'), $response->headers->get('Content-Length'), $this->sent($response)]);
    }

    #[TestWith([0])]
    #[TestWith([200])]
    public function testTheStreamIsClosedWhenTheSendingIsCut(int $first): void
    {
        $media = $this->medium(1000);
        $response = $this->controller(fn (): mixed => NetworkStream::open($this->contents(1000), 100))->original($this->request($media, ['Range' => \sprintf('bytes=%d-', $first)]), $media->id, 1);

        try {
            $this->sent($response);
            self::fail('The stream fails.');
        } catch (RuntimeException $runtimeException) {
            self::assertSame('The connection was cut.', $runtimeException->getMessage());
        }

        self::assertSame(1, NetworkStream::$closed);
    }

    #[TestWith([0])]
    #[TestWith([800])]
    public function testAFileShorterThanItWasStopsAtItsEnd(int $first): void
    {
        $media = $this->medium(1000);
        $response = $this->controller(fn (): mixed => NetworkStream::open($this->contents(500)))->original($this->request($media, ['Range' => \sprintf('bytes=%d-', $first)]), $media->id, 1);

        self::assertSame(0 === $first ? $this->contents(500) : '', $this->sent($response));
        self::assertSame(1, NetworkStream::$closed);
    }

    public function testAFileOfThirtyMebibytesIsNeverHeldInMemory(): void
    {
        $size = 30 * 1024 * 1024;
        $path = Images::file('');
        $file = fopen($path, 'r+');
        self::assertIsResource($file);
        ftruncate($file, $size);
        fclose($file);
        $media = $this->medium($size);
        $controller = $this->controller(static fn (): mixed => fopen($path, 'r'));

        foreach ([[[], $size], [['Range' => 'bytes=1048576-'], $size - 1_048_576]] as [$headers, $expected]) {
            $response = $controller->original($this->request($media, $headers), $media->id, 1);
            $sent = 0;
            $longest = 0;
            memory_reset_peak_usage();
            $before = memory_get_peak_usage();
            ob_start(static function (string $chunk) use (&$sent, &$longest): string {
                $sent += \strlen($chunk);
                $longest = max($longest, \strlen($chunk));

                return '';
            });
            $response->sendContent();
            ob_end_clean();

            self::assertSame($expected, $sent);
            self::assertSame(65_536, $longest);
            self::assertLessThan(8 * 1024 * 1024, memory_get_peak_usage() - $before);
        }
    }

    public function testAPartIsCheckedAsTheWholeFileIs(): void
    {
        $media = $this->medium(1000);
        $controller = $this->controller(static fn (): mixed => throw new LogicException('Nothing is read.'));
        $request = $this->request($media, ['Range' => 'bytes=0-1']);

        foreach (['an old version' => [0, '12:00'], 'an address that expired' => [1, '14:00']] as $case => [$version, $time]) {
            $this->clock->modify('2026-11-04 '.$time.' UTC');

            try {
                $controller->original($request, $media->id, $version);
                self::fail($case);
            } catch (NotFoundHttpException) {
                self::assertSame('bytes=0-1', $request->headers->get('Range'));
            }
        }
    }

    public function testAMissingFileIsNotFoundBeforeAnythingIsSent(): void
    {
        $media = $this->medium(1000);

        $this->expectException(NotFoundHttpException::class);
        $this->controller(static fn (): mixed => null)->original($this->request($media), $media->id, 1);
    }

    public function testThePolicyOfUserContentCoversAPart(): void
    {
        if (!class_exists(UserContentPolicy::class)) {
            self::markTestSkipped('phil/browser-security-bundle is not installed.');
        }

        $media = $this->medium(1000);
        $response = $this->controller(fn (): mixed => self::memory($this->contents(1000)), new UserContentPolicy())->original($this->request($media, ['Range' => 'bytes=0-1']), $media->id, 1);

        self::assertSame([Response::HTTP_PARTIAL_CONTENT, 'inline; filename=piste.mp3', 'same-origin', 'no-referrer', 'immutable, max-age=3600, must-revalidate, public, s-maxage=0'], [$response->getStatusCode(), $response->headers->get('Content-Disposition'), $response->headers->get('Cross-Origin-Resource-Policy'), $response->headers->get('Referrer-Policy'), $response->headers->get('Cache-Control')]);
        self::assertStringStartsWith("default-src 'none';", (string) $response->headers->get('Content-Security-Policy'));
    }

    /**
     * @param Closure(): mixed $open
     */
    private function controller(Closure $open, ?UserContentPolicy $policy = null): MediaController
    {
        $storage = new readonly class($open) implements StreamingMediaStorage {
            /**
             * @param Closure(): mixed $open
             */
            public function __construct(private Closure $open)
            {
            }

            #[Override]
            public function write(string $key, string $contents): void
            {
                throw new LogicException('Nothing is written.');
            }

            #[Override]
            public function read(string $key): ?string
            {
                throw new LogicException('The file is never read whole.');
            }

            #[Override]
            public function readStream(string $key): mixed
            {
                $stream = ($this->open)();

                return \is_resource($stream) ? $stream : null;
            }

            #[Override]
            public function deletePrefix(string $prefix): void
            {
                throw new LogicException('Nothing is deleted.');
            }
        };

        return new MediaController($this->repository, new MediaLibrary($this->repository, $storage, new GdImageProcessor(), $this->clock), $this->signer, $this->clock, $policy);
    }

    private function medium(int $size): Media
    {
        $media = Media::upload(FileInfo::of('piste.mp3', 'audio/mpeg', $size), null, $this->clock->now());
        $this->repository->save($media);

        return $media;
    }

    /**
     * @param array<string, string> $headers
     */
    private function request(Media $media, array $headers = []): Request
    {
        $path = \sprintf('/%s/1/original', $media->id);
        $expires = $this->clock->now()->getTimestamp() + 3600;
        $request = Request::create($path, parameters: ['expires' => $expires, 'signature' => $this->signer->signature($path, $expires)]);
        $request->headers->add($headers);

        return $request;
    }

    private function sent(Response $response): string
    {
        $sent = '';
        $level = ob_get_level();
        ob_start(static function (string $chunk) use (&$sent): string {
            $sent .= $chunk;

            return '';
        });

        try {
            $response->sendContent();
        } finally {
            while ($level < ob_get_level()) {
                ob_end_clean();
            }
        }

        return $sent;
    }

    private function contents(int $size): string
    {
        return substr(str_repeat(implode('', range('a', 'z')).'0123456789', 1 + intdiv($size, 36)), 0, $size);
    }

    /**
     * @return resource
     */
    private static function memory(string $contents): mixed
    {
        $stream = fopen('php://memory', 'w+');
        self::assertIsResource($stream);
        fwrite($stream, $contents);
        rewind($stream);

        return $stream;
    }

    /**
     * @return resource
     */
    private static function pipe(string $contents): mixed
    {
        $ends = stream_socket_pair(\STREAM_PF_UNIX, \STREAM_SOCK_STREAM, \STREAM_IPPROTO_IP);
        self::assertIsArray($ends);
        fwrite($ends[1], $contents);
        fclose($ends[1]);

        return $ends[0];
    }
}
