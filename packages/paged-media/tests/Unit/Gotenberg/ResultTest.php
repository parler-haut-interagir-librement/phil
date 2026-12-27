<?php

declare(strict_types=1);

namespace Phil\PagedMedia\Tests\Unit\Gotenberg;

use Closure;
use Generator;
use Override;
use Phil\PagedMedia\Gotenberg\Exception\InvalidRequest;
use Phil\PagedMedia\Gotenberg\Exception\ServiceUnavailable;
use Phil\PagedMedia\Gotenberg\Files;
use Phil\PagedMedia\Gotenberg\Gotenberg;
use Phil\PagedMedia\Gotenberg\InputFile;
use Phil\PagedMedia\Gotenberg\RequestOptions;
use Phil\PagedMedia\Gotenberg\Result;
use Phil\PagedMedia\Gotenberg\Stage\Merge;
use Phil\PagedMedia\Gotenberg\Webhook;
use Phil\PagedMedia\Tests\Unit\Fixture\GotenbergServer;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Component\HttpClient\Response\ResponseStream;
use Symfony\Contracts\HttpClient\ChunkInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Symfony\Contracts\HttpClient\ResponseInterface;

#[CoversClass(Result::class)]
final class ResultTest extends TestCase
{
    private GotenbergServer $server;

    /** @var list<string> */
    private array $directories = [];

    #[Override]
    protected function setUp(): void
    {
        $this->server = new GotenbergServer();
    }

    #[Override]
    protected function tearDown(): void
    {
        // Each holds files and at most one empty directory.
        foreach ($this->directories as $directory) {
            foreach ($this->files($directory) as $file) {
                is_dir($directory.'/'.$file) ? rmdir($directory.'/'.$file) : unlink($directory.'/'.$file);
            }

            rmdir($directory);
        }
    }

    #[DataProvider('dispositions')]
    public function testTheNameComesFromTheContentDisposition(string $disposition, ?string $name): void
    {
        self::assertSame($name, $this->answered(['Content-Disposition' => $disposition])->filename);
    }

    /**
     * @return iterable<array{string, ?string}>
     */
    public static function dispositions(): iterable
    {
        yield ['attachment; filename="report.pdf"', 'report.pdf'];
        yield ['attachment; filename=report.pdf', 'report.pdf'];
        yield ['attachment; FILENAME="a b.pdf"', 'a b.pdf'];
        yield ['attachment; filename="facture-ete.pdf"; filename*=UTF-8\'\'facture-%C3%A9t%C3%A9.pdf', 'facture-été.pdf'];
        yield ['attachment; filename*=utf-8\'\'r%C3%A9sum%C3%A9.zip; filename="resume.zip"', 'résumé.zip'];
        yield ['attachment; filename*=iso-8859-1\'\'a.pdf; filename="b.pdf"', 'b.pdf'];
        yield ['attachment; filename="a=b.pdf"', 'a=b.pdf'];
        yield ["attachment; FILENAME*=UTF-8''%C3%A9.pdf", 'é.pdf'];
        yield ['attachment', null];
        yield ['', null];
    }

    public function testTheRemediationCountsAreRead(): void
    {
        $result = $this->answered(['Gotenberg-Remediation-Residual' => '3', 'Gotenberg-Remediation-Rolled-Back' => '0']);

        self::assertSame(3, $result->residual);
        self::assertSame(0, $result->rolledBack);
        self::assertFalse($result->conforms());
        self::assertTrue($this->answered(['Gotenberg-Remediation-Residual' => '0'])->conforms());
        self::assertNull($this->answered([])->conforms());
        self::assertNull($this->answered(['Gotenberg-Remediation-Residual' => 'x'])->residual);
        self::assertNull($this->answered(['Gotenberg-Remediation-Rolled-Back' => '-1'])->rolledBack);
    }

    public function testAZipIsToldFromOneFile(): void
    {
        self::assertTrue($this->answered(['Content-Type' => 'application/zip'])->isZip());
        self::assertFalse($this->answered(['Content-Type' => 'application/pdf'])->isZip());
        self::assertFalse($this->answered(['Content-Type' => 'text/plain; charset=utf-8; application/zip'])->isZip());
        self::assertSame('', $this->answered([])->contentType);
    }

    public function testAWebhookLeavesTheResultDeferred(): void
    {
        $this->server->answer('', 204, []);
        $gotenberg = new Gotenberg($this->server->client, 'http://gotenberg:3000');

        $result = $gotenberg->run(Files::of(InputFile::fromContents('a.pdf', 'A')), new Merge(), new RequestOptions(webhook: new Webhook('https://app.example.com/u', 'https://app.example.com/e')));

        self::assertTrue($result->deferred);
        self::assertSame('', $result->contents());
        self::assertSame(['https://app.example.com/u'], $this->server->last()['headers']['gotenberg-webhook-url']);
    }

    public function testTheResultIsStreamedToAFile(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'phil-paged-media-');
        self::assertIsString($path);

        try {
            $this->server->answerWith(new MockResponse(['%PDF', '-1.7', ' body'], ['response_headers' => ['Content-Type' => 'application/pdf']]));
            $result = new Gotenberg($this->server->client, 'http://gotenberg:3000')->run(Files::of(InputFile::fromContents('a.pdf', 'A')), new Merge());
            file_put_contents($path, 'longer previous content');

            $result->saveTo($path);

            self::assertSame('%PDF-1.7 body', file_get_contents($path));
        } finally {
            unlink($path);
        }
    }

    public function testAResultCannotBeSavedWhereNothingCanBeWritten(): void
    {
        $this->expectException(InvalidRequest::class);
        $this->expectExceptionMessageIsOrContains('The file "/nonexistent/dir/out.pdf" cannot be written.');

        $this->answered([])->saveTo('/nonexistent/dir/out.pdf');
    }

    public function testASavedResultIsPrivateWhateverTheUmask(): void
    {
        $directory = $this->directory();
        file_put_contents($directory.'/replaced.pdf', 'open to all');
        chmod($directory.'/replaced.pdf', 0o644);
        $umask = umask(0);

        try {
            $this->answered([])->saveTo($directory.'/new.pdf');
            $this->answered([])->saveTo($directory.'/replaced.pdf');
        } finally {
            umask($umask);
        }

        self::assertSame(0o600, fileperms($directory.'/new.pdf') & 0o777);
        self::assertSame(0o600, fileperms($directory.'/replaced.pdf') & 0o777);
        self::assertSame('%PDF', file_get_contents($directory.'/replaced.pdf'));
        self::assertSame(['new.pdf', 'replaced.pdf'], $this->files($directory));
    }

    public function testAResultIsNeverSavedOutsideADirectoryThatCannotBeWritten(): void
    {
        $directory = $this->directory();
        chmod($directory, 0o500);

        if (is_writable($directory)) {
            self::markTestSkipped('This user writes in a read-only directory, as root does.');
        }

        $before = $this->strayFiles();

        try {
            $this->answered([])->saveTo($directory.'/out.pdf');
            self::fail('A result was saved in a directory that cannot be written.');
        } catch (InvalidRequest $invalidRequest) {
            self::assertSame(\sprintf('The file "%s/out.pdf" cannot be written.', $directory), $invalidRequest->getMessage());
        } finally {
            chmod($directory, 0o700);
        }

        self::assertSame([], $this->files($directory));
        self::assertSame($before, $this->strayFiles());
    }

    public function testAResultIsNotSavedOverADirectory(): void
    {
        $directory = $this->directory();
        mkdir($directory.'/out.pdf');

        try {
            $this->answered([])->saveTo($directory.'/out.pdf');
            self::fail('A result was saved over a directory.');
        } catch (InvalidRequest $invalidRequest) {
            self::assertSame(\sprintf('The file "%s/out.pdf" cannot be written.', $directory), $invalidRequest->getMessage());
        }

        self::assertSame(['out.pdf'], $this->files($directory));
        self::assertSame([], $this->files($directory.'/out.pdf'));
    }

    public function testAResultCutShortIsWorthRetrying(): void
    {
        $this->server->answerWith(new MockResponse(['%PDF', new RuntimeException('Reset by peer')], ['response_headers' => ['Content-Type' => 'application/pdf']]));
        $result = new Gotenberg($this->server->client, 'http://gotenberg:3000')->run(Files::of(InputFile::fromContents('a.pdf', 'A')), new Merge());

        try {
            $result->contents();
            self::fail('A result cut short was read whole.');
        } catch (ServiceUnavailable $serviceUnavailable) {
            self::assertStringStartsWith('Gotenberg could not be reached at http://gotenberg:3000/forms/pdf/merge: ', $serviceUnavailable->getMessage());
        }
    }

    public function testAResultCutShortLeavesTheFormerFileAsItWas(): void
    {
        $directory = $this->directory();
        file_put_contents($directory.'/out.pdf', 'the former file');
        chmod($directory.'/out.pdf', 0o644);

        foreach (['/out.pdf', '/new.pdf'] as $name) {
            try {
                $this->streamed(['%PDF', new RuntimeException('Reset by peer')])->saveTo($directory.$name);
                self::fail('A result cut short was saved.');
            } catch (ServiceUnavailable $serviceUnavailable) {
                self::assertStringStartsWith('Gotenberg could not be reached at http://gotenberg:3000/forms/pdf/merge: ', $serviceUnavailable->getMessage());
            }
        }

        self::assertSame(['out.pdf'], $this->files($directory));
        self::assertSame('the former file', file_get_contents($directory.'/out.pdf'));
        self::assertSame(0o644, fileperms($directory.'/out.pdf') & 0o777);
    }

    public function testTheFormerFileStaysUntilTheLastByte(): void
    {
        $directory = $this->directory();
        file_put_contents($directory.'/out.pdf', 'the former file');
        $during = [];

        $this->arriving(static function () use ($directory, &$during): iterable {
            yield '%PDF';
            $during[] = file_get_contents($directory.'/out.pdf');
            yield '-1.7';
            $during[] = file_get_contents($directory.'/out.pdf');
        })->saveTo($directory.'/out.pdf');

        self::assertSame(['the former file', 'the former file'], $during);
        self::assertSame('%PDF-1.7', file_get_contents($directory.'/out.pdf'));
        self::assertSame(['out.pdf'], $this->files($directory));
    }

    /**
     * Whoever writes in the directory puts a file of theirs in place of the one being written: it is not taken for the
     * result.
     */
    public function testAFilePutInPlaceOfTheOneBeingWrittenIsRefused(): void
    {
        $directory = $this->directory();
        file_put_contents($directory.'/out.pdf', 'the former file');

        try {
            $this->arriving(function () use ($directory): iterable {
                yield '%PDF';
                $temporary = $this->files($directory)[0];
                self::assertStringStartsWith('.gotenberg-', $temporary);
                file_put_contents($directory.'/swapped', 'not the result');
                rename($directory.'/swapped', $directory.'/'.$temporary);
                yield '-1.7';
            })->saveTo($directory.'/out.pdf');
            self::fail('A file put in place of the result was saved.');
        } catch (InvalidRequest $invalidRequest) {
            self::assertSame(\sprintf('The file "%s/out.pdf" cannot be written.', $directory), $invalidRequest->getMessage());
        }

        self::assertSame('the former file', file_get_contents($directory.'/out.pdf'));
        self::assertSame(['out.pdf'], $this->files($directory));
    }

    /**
     * A limit on the size of the files stands for a disk that fills up: the write stops short without an exception.
     */
    public function testAResultTheDiskCannotHoldLeavesTheFormerFile(): void
    {
        $directory = $this->directory();
        file_put_contents($directory.'/out.pdf', 'the former file');
        $result = $this->streamed(['%PDF', '-1.7']);
        $limits = posix_getrlimit(\POSIX_RLIMIT_FSIZE);
        self::assertIsArray($limits);
        [$soft, $hard] = array_map(static fn (int|string $limit): int => \is_int($limit) ? $limit : \POSIX_RLIMIT_INFINITY, array_values($limits));
        pcntl_signal(\SIGXFSZ, \SIG_IGN);
        posix_setrlimit(\POSIX_RLIMIT_FSIZE, 6, $hard);

        try {
            $result->saveTo($directory.'/out.pdf');
            $message = null;
        } catch (InvalidRequest $invalidRequest) {
            $message = $invalidRequest->getMessage();
        } finally {
            posix_setrlimit(\POSIX_RLIMIT_FSIZE, $soft, $hard);
            pcntl_signal(\SIGXFSZ, \SIG_DFL);
        }

        self::assertSame(\sprintf('The file "%s/out.pdf" cannot be written.', $directory), $message);
        self::assertSame('the former file', file_get_contents($directory.'/out.pdf'));
        self::assertSame(['out.pdf'], $this->files($directory));
    }

    /**
     * A new empty directory, removed with what it holds after the test.
     */
    private function directory(): string
    {
        $directory = sys_get_temp_dir().'/phil-paged-media-'.bin2hex(random_bytes(6));
        mkdir($directory, 0o700);
        $this->directories[] = $directory;

        return $directory;
    }

    /**
     * @return list<string>
     */
    private function files(string $directory): array
    {
        $files = scandir($directory);
        self::assertIsArray($files);
        $files = array_values(array_diff($files, ['.', '..']));
        sort($files);

        return $files;
    }

    /**
     * The files tempnam() would leave in the system's temporary directory after falling back on it.
     *
     * @return list<string>
     */
    private function strayFiles(): array
    {
        $files = glob(sys_get_temp_dir().'/.gotenberg-*');

        return false === $files ? [] : $files;
    }

    /**
     * @param array<string, string> $headers
     */
    private function answered(array $headers): Result
    {
        $this->server->answer('%PDF', 200, $headers);

        return new Gotenberg($this->server->client, 'http://gotenberg:3000')->run(Files::of(InputFile::fromContents('a.pdf', 'A')), new Merge());
    }

    /**
     * A result whose bytes come while it is saved: a mock response makes its whole body before that.
     *
     * @param Closure(): iterable<string> $body
     */
    private function arriving(Closure $body): Result
    {
        $response = self::createStub(ResponseInterface::class);
        $client = self::createStub(HttpClientInterface::class);
        $client->method('stream')->willReturn(new ResponseStream((static function () use ($response, $body): Generator {
            foreach ($body() as $content) {
                $chunk = self::createStub(ChunkInterface::class);
                $chunk->method('getContent')->willReturn($content);

                yield $response => $chunk;
            }
        })()));

        return new Result($client, $response, false, 'application/pdf', null, null, null, null, null);
    }

    /**
     * @param list<string|RuntimeException> $body
     */
    private function streamed(array $body): Result
    {
        $this->server->answerWith(new MockResponse($body, ['response_headers' => ['Content-Type' => 'application/pdf']]));

        return new Gotenberg($this->server->client, 'http://gotenberg:3000')->run(Files::of(InputFile::fromContents('a.pdf', 'A')), new Merge());
    }
}
