<?php

declare(strict_types=1);

namespace Phil\PagedMedia\Tests\Unit\Gotenberg;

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

    public function testAResultCutShortWhileSavingIsWorthRetrying(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'phil-paged-media-');
        self::assertIsString($path);
        $this->server->answerWith(new MockResponse(['%PDF', new RuntimeException('Reset by peer')], ['response_headers' => ['Content-Type' => 'application/pdf']]));
        $result = new Gotenberg($this->server->client, 'http://gotenberg:3000')->run(Files::of(InputFile::fromContents('a.pdf', 'A')), new Merge());

        try {
            $result->saveTo($path);
            self::fail('A result cut short was saved whole.');
        } catch (ServiceUnavailable $serviceUnavailable) {
            self::assertStringStartsWith('Gotenberg could not be reached at http://gotenberg:3000/forms/pdf/merge: ', $serviceUnavailable->getMessage());
            self::assertSame('%PDF', file_get_contents($path));
        } finally {
            unlink($path);
        }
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
}
