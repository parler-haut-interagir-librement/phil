<?php

declare(strict_types=1);

namespace Phil\PodcastBundle\Tests\Unit\Infrastructure;

use Closure;
use Override;
use Phil\PodcastBundle\Domain\Enum\Refusal;
use Phil\PodcastBundle\Infrastructure\Http\SafeRemoteFiles;
use Phil\PodcastBundle\Tests\Unit\Fixture\AssertsRefusal;
use Phil\SafeHttp\Exception\SafeHttpException;
use Phil\SafeHttp\Retries;
use Phil\SafeHttp\SafeHttpClient;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

/**
 * Another host that answers from memory, by parts or not.
 */
#[CoversClass(SafeRemoteFiles::class)]
final class SafeRemoteFilesTest extends TestCase
{
    use AssertsRefusal;

    private const string AUDIO = 'https://cdn.example/a.mp3';

    private string $path = '';

    /** @var list<array{string, string}> the address and the range of each request */
    private array $asked = [];

    #[Override]
    protected function setUp(): void
    {
        $this->path = (string) tempnam(sys_get_temp_dir(), 'phil-podcast-bundle-test-');
    }

    #[Override]
    protected function tearDown(): void
    {
        @unlink($this->path);
    }

    public function testTheLimits(): void
    {
        $limits = SafeRemoteFiles::limits();
        self::assertSame([15.0, 120.0, 8_388_608, 5, 'PhilPodcastBundle/0.1'], [$limits->timeout, $limits->maxDuration, $limits->maxBytes, $limits->maxRedirects, $limits->userAgent]);
    }

    public function testASmallFileIsReadWhole(): void
    {
        self::assertSame('abc', $this->files(static fn (): MockResponse => new MockResponse('abc'))->read(self::AUDIO, 3));
        self::assertRefused(Refusal::Remote, fn (): string => $this->files(static fn (): MockResponse => new MockResponse('abcd'))->read(self::AUDIO, 3));
        self::assertRefused(Refusal::Remote, fn (): string => $this->files(static fn (): MockResponse => new MockResponse('abc', ['http_code' => 404]))->read(self::AUDIO, 3));
        self::assertRefused(Refusal::Remote, fn (): string => $this->files(static fn (): MockResponse => new MockResponse(str_repeat('a', 8_388_609)))->read(self::AUDIO, 9_000_000));
        self::assertInstanceOf(SafeHttpException::class, self::assertRefused(Refusal::Remote, fn (): string => $this->files(static fn (): MockResponse => new MockResponse(info: ['error' => 'down']))->read(self::AUDIO, 3))->getPrevious());
    }

    /**
     * @return iterable<string, array{array<string, string>, int|null}>
     */
    public static function sizes(): iterable
    {
        yield 'told' => [['content-length' => '7'], 7];
        yield 'one byte' => [['content-length' => '1'], 1];
        yield 'not told' => [[], null];
        yield 'none' => [['content-length' => '0'], null];
        yield 'compressed on its way' => [['content-length' => '7', 'content-encoding' => 'gzip'], null];
    }

    /**
     * @param array<string, string> $headers
     */
    #[DataProvider('sizes')]
    public function testTheSizeOfAFile(array $headers, ?int $expected): void
    {
        self::assertSame($expected, $this->files(static fn (): MockResponse => new MockResponse(str_repeat('a', (int) ($headers['content-length'] ?? 0)), ['response_headers' => ['content-type' => 'audio/mpeg', ...$headers]]))->size(self::AUDIO));
    }

    public function testAFileComesByParts(): void
    {
        foreach ([1, 8_388_608, 8_388_609] as $size) {
            $this->asked = [];
            $content = str_repeat('a', $size - 1).'z';
            $this->files($this->serving($content))->download(self::AUDIO, $this->path, $size);
            self::assertSame(hash('xxh128', $content), hash_file('xxh128', $this->path));
            self::assertSame([[self::AUDIO, ''], [self::AUDIO, 'bytes=0-8388607'], ...($size > 8_388_608 ? [[self::AUDIO, 'bytes=8388608-16777215']] : [])], $this->asked);
        }
    }

    public function testAHostWithoutPartsGivesAFileThatFitsInOne(): void
    {
        $this->files(static fn (): MockResponse => new MockResponse('abc', ['response_headers' => ['content-type' => 'audio/mpeg']]))->download(self::AUDIO, $this->path, 3);
        self::assertStringEqualsFile($this->path, 'abc');
        self::assertRefused(Refusal::Remote, fn () => $this->files(static fn (): MockResponse => new MockResponse('abcd'))->download(self::AUDIO, $this->path, 3));
        self::assertRefused(Refusal::Remote, fn () => $this->files(static fn (): MockResponse => new MockResponse(str_repeat('a', 8_388_609)))->download(self::AUDIO, $this->path, 9_000_000));
    }

    public function testAFileTooLargeStopsAtItsFirstPart(): void
    {
        self::assertRefused(Refusal::AudioSize, fn () => $this->files($this->serving(str_repeat('a', 8_388_609)))->download(self::AUDIO, $this->path, 8_388_608), ['%max%' => 8]);
        self::assertCount(2, $this->asked);
        self::assertStringEqualsFile($this->path, '');
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function wrongParts(): iterable
    {
        yield 'none told' => [['response_headers' => []]];
        yield 'another start alone' => [['response_headers' => ['content-range' => 'bytes 1-2/3']]];
        yield 'another end alone' => [['response_headers' => ['content-range' => 'bytes 0-1/3']]];
        yield 'words after it' => [['response_headers' => ['content-range' => 'bytes 0-2/3 more']]];
        yield 'another start' => [['response_headers' => ['content-range' => 'bytes 1-3/9']]];
        yield 'another length' => [['response_headers' => ['content-range' => 'bytes 0-3/9']]];
        yield 'past the end' => [['response_headers' => ['content-range' => 'bytes 0-2/2']]];
        yield 'an unknown size' => [['response_headers' => ['content-range' => 'bytes 0-2/*']]];
        yield 'words around it' => [['response_headers' => ['content-range' => 'x bytes 0-2/3']]];
        yield 'refused' => [['http_code' => 416, 'response_headers' => ['content-range' => 'bytes 0-2/3']]];
    }

    /**
     * @param array<string, mixed> $answer
     */
    #[DataProvider('wrongParts')]
    public function testAPartThatIsNotTheOneAskedIsRefused(array $answer): void
    {
        $serve = static fn (string $range): MockResponse => '' === $range ? new MockResponse('') : new MockResponse('abc', ['http_code' => 206, ...$answer]);
        self::assertRefused(Refusal::Remote, fn () => $this->files($serve)->download(self::AUDIO, $this->path, 100));
    }

    public function testAnEmptyPartIsRefused(): void
    {
        $serve = static fn (string $range): MockResponse => '' === $range ? new MockResponse('') : new MockResponse('', ['http_code' => 206, 'response_headers' => ['content-range' => 'bytes 0-0/3']]);
        self::assertRefused(Refusal::Remote, fn () => $this->files($serve)->download(self::AUDIO, $this->path, 100));
    }

    public function testAnEmptyPartFurtherOnIsRefused(): void
    {
        $asked = 0;
        $serve = static function (string $range) use (&$asked): MockResponse {
            return match (++$asked) {
                1 => new MockResponse(''),
                2 => new MockResponse('abc', ['http_code' => 206, 'response_headers' => ['content-range' => 'Bytes 0-2/6']]),
                3 => new MockResponse('', ['http_code' => 206, 'response_headers' => ['content-range' => 'bytes 3-2/6']]),
                default => new MockResponse('def', ['http_code' => 206, 'response_headers' => ['content-range' => 'bytes 3-5/6']]),
            };
        };
        self::assertRefused(Refusal::Remote, fn () => $this->files($serve)->download(self::AUDIO, $this->path, 100));
        self::assertSame(3, $asked);
        self::assertStringEqualsFile($this->path, 'abc');
    }

    public function testAPartLongerThanAskedIsRefused(): void
    {
        $serve = static fn (string $range): MockResponse => '' === $range ? new MockResponse('') : new MockResponse(str_repeat('a', 8_388_609), ['http_code' => 206, 'response_headers' => ['content-range' => 'bytes 0-8388607/8388608']]);
        self::assertRefused(Refusal::Remote, fn () => $this->files($serve)->download(self::AUDIO, $this->path, 9_000_000));
    }

    public function testTheLimitIsToldInMegabytes(): void
    {
        foreach ([2_097_151 => 1, 2_097_152 => 2] as $maxBytes => $megabytes) {
            $serve = static fn (string $range): MockResponse => '' === $range ? new MockResponse('') : new MockResponse('abc', ['http_code' => 206, 'response_headers' => ['content-range' => 'bytes 0-2/9999999']]);
            self::assertRefused(Refusal::AudioSize, fn () => $this->files($serve)->download(self::AUDIO, $this->path, $maxBytes), ['%max%' => $megabytes]);
        }
    }

    /**
     * The file is replaced on its host between two parts.
     */
    public function testAFileThatChangesOnItsWayIsRefused(): void
    {
        $part = static fn (int $total, string $etag, int $first = 6): Closure => static fn (string $range): MockResponse => match ($range) {
            '' => new MockResponse(''),
            'bytes=0-8388607' => new MockResponse('abc', ['http_code' => 206, 'response_headers' => ['content-range' => 'bytes 0-2/'.$first, 'etag' => '"1"']]),
            default => new MockResponse('def', ['http_code' => 206, 'response_headers' => ['content-range' => 'bytes 3-5/'.$total, 'etag' => $etag]]),
        };
        $this->files($part(6, '"1"'))->download(self::AUDIO, $this->path, 100);
        self::assertStringEqualsFile($this->path, 'abcdef');

        foreach ([[7, '"1"', 6], [6, '"2"', 6], [6, '"1"', 9]] as [$total, $etag, $first]) {
            self::assertRefused(Refusal::Remote, fn () => $this->files($part($total, $etag, $first))->download(self::AUDIO, $this->path, 100));
        }
    }

    public function testThePartsAreAskedWhereTheRedirectsEnd(): void
    {
        $serve = $this->serving('abc');
        $files = $this->files(static fn (string $range, string $url): MockResponse => self::AUDIO === $url ? new MockResponse('', ['http_code' => 302, 'response_headers' => ['location' => 'https://far.example/b.mp3']]) : $serve($range, $url));
        $files->download(self::AUDIO, $this->path, 3);
        self::assertStringEqualsFile($this->path, 'abc');
        self::assertSame([[self::AUDIO, ''], ['https://far.example/b.mp3', ''], ['https://far.example/b.mp3', 'bytes=0-8388607']], $this->asked);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function privateAddresses(): iterable
    {
        yield 'this host' => ['http://127.0.0.1/a.mp3'];
        yield 'the metadata of a cloud' => ['http://169.254.169.254/latest'];
        yield 'a name that leads there' => ['https://inside.example/a.mp3'];
        yield 'a redirect that leads there' => ['https://cdn.example/inside'];
    }

    #[DataProvider('privateAddresses')]
    public function testAPrivateNetworkIsNeverReached(string $address): void
    {
        $files = fn (): SafeRemoteFiles => $this->files(static fn (): MockResponse => new MockResponse('', ['http_code' => 302, 'response_headers' => ['location' => 'http://10.0.0.1/a.mp3']]));
        self::assertRefused(Refusal::Remote, static fn (): string => $files()->read($address, 9));
        self::assertRefused(Refusal::Remote, static fn (): ?int => $files()->size($address));
        self::assertRefused(Refusal::Remote, fn () => $files()->download($address, $this->path, 9));
        self::assertSame([], array_filter($this->asked, static fn (array $one): bool => !str_starts_with($one[0], 'https://cdn.example/')));
    }

    public function testAFailureBetweenTwoPartsIsRefused(): void
    {
        $files = $this->files(static fn (string $range): MockResponse => '' === $range ? new MockResponse('') : new MockResponse(info: ['error' => 'down']));
        self::assertInstanceOf(SafeHttpException::class, self::assertRefused(Refusal::Remote, fn () => $files->download(self::AUDIO, $this->path, 9))->getPrevious());
    }

    public function testAPathThatCannotBeWritten(): void
    {
        $this->expectExceptionObject(new RuntimeException('The audio file cannot be written.'));
        $this->files($this->serving('abc'))->download(self::AUDIO, $this->path.'/none', 9);
    }

    public function testADirectoryCannotBeWritten(): void
    {
        $this->expectExceptionObject(new RuntimeException('The audio file cannot be written.'));
        $this->files($this->serving('abc'))->download(self::AUDIO, \dirname($this->path), 9);
    }

    /**
     * @return Closure(string, string): MockResponse
     */
    private function serving(string $content): Closure
    {
        return static function (string $range) use ($content): MockResponse {
            if (1 !== preg_match('/^bytes=(\d+)-(\d+)$/', $range, $bounds)) {
                return new MockResponse('', ['response_headers' => ['content-type' => 'audio/mpeg']]);
            }

            [$from, $to] = [(int) $bounds[1], (int) $bounds[2]];
            $part = substr($content, $from, $to - $from + 1);

            return new MockResponse($part, ['http_code' => 206, 'response_headers' => ['content-type' => 'audio/mpeg', 'content-range' => \sprintf('bytes %d-%d/%d', $from, $from + \strlen($part) - 1, \strlen($content))]]);
        };
    }

    /**
     * @param Closure(string, string): MockResponse $serve from the range asked for, empty for none, and the address
     */
    private function files(Closure $serve): SafeRemoteFiles
    {
        $http = new MockHttpClient(function (string $method, string $url, array $options) use ($serve): MockResponse {
            $headers = \is_array($options['normalized_headers'] ?? null) ? $options['normalized_headers'] : [];
            $line = \is_array($headers['range'] ?? null) ? $headers['range'][0] ?? '' : '';
            $range = \is_string($line) ? substr($line, \strlen('Range: ')) : '';
            $this->asked[] = [$url, $range];
            self::assertSame('GET', $method);
            self::assertSame('' !== $range, ['Accept-Encoding: identity'] === ($headers['accept-encoding'] ?? null));

            return $serve($range, $url);
        });

        return new SafeRemoteFiles(new SafeHttpClient($http, SafeRemoteFiles::limits(), ['cdn.example' => '93.184.215.14', 'far.example' => '93.184.215.15', 'inside.example' => '192.168.0.1'], new Retries(0)));
    }
}
