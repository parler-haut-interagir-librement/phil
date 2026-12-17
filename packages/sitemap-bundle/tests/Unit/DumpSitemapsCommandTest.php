<?php

declare(strict_types=1);

namespace Phil\SitemapBundle\Tests\Unit;

use DirectoryIterator;
use Override;
use Phil\Sitemap\InvalidSitemap;
use Phil\Sitemap\Url;
use Phil\Sitemap\UrlContainer;
use Phil\Sitemap\UrlProvider;
use Phil\Sitemap\XmlWriter;
use Phil\SitemapBundle\Infrastructure\Console\DumpSitemapsCommand;
use Phil\SitemapBundle\Infrastructure\Sitemaps;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Symfony\Component\AssetMapper\Compressor\ChainCompressor;
use Symfony\Component\AssetMapper\Compressor\CompressorInterface;
use Symfony\Component\AssetMapper\Compressor\GzipCompressor;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Routing\RequestContext;

#[CoversClass(DumpSitemapsCommand::class)]
final class DumpSitemapsCommandTest extends TestCase
{
    private string $directory;

    private BufferedOutput $output;

    #[Override]
    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir().'/phil-sitemap-dump-'.bin2hex(random_bytes(4));
        mkdir($this->directory);
        file_put_contents($this->directory.'/sitemap.xml', 'previous index');
        file_put_contents($this->directory.'/sitemap.old.xml', 'previous file');
        $this->output = new BufferedOutput();
    }

    #[Override]
    protected function tearDown(): void
    {
        chmod($this->directory, 0o775);
        new Filesystem()->remove($this->directory);
    }

    public function testAFailingProviderLeavesThePreviousDumpWhole(): void
    {
        $failing = new class implements UrlProvider {
            public function provide(UrlContainer $urls, ?string $section): void
            {
                throw new RuntimeException('The database is down.');
            }
        };

        try {
            $this->dump($failing);
            self::fail('The provider did not fail.');
        } catch (RuntimeException $runtimeException) {
            self::assertSame('The database is down.', $runtimeException->getMessage());
        }

        self::assertSame(['sitemap.old.xml' => 'previous file', 'sitemap.xml' => 'previous index'], $this->files());
    }

    public function testAFileThatCannotBeWrittenKeepsThePreviousIndex(): void
    {
        $this->makeTheDirectoryReadOnly();

        self::assertSame(Command::FAILURE, $this->dump($this->pages()));
        $written = $this->output->fetch();
        self::assertStringContainsString('The file "sitemap.news.xml" cannot be written', $written);
        self::assertStringNotContainsString('sitemap.news.xml: 1 pages', $written, 'the command stops at the first write that fails');

        chmod($this->directory, 0o775);
        self::assertSame(['sitemap.old.xml' => 'previous file', 'sitemap.xml' => 'previous index'], $this->files());
    }

    public function testTheNewFilesReplaceTheOldOnesAndNoTemporaryFileStays(): void
    {
        file_put_contents($this->directory."/sitemap.kept.xml\n", 'not a sitemap: its name goes on past .xml');

        self::assertSame(Command::SUCCESS, $this->dump($this->pages()));

        $files = $this->files();
        self::assertSame(["sitemap.kept.xml\n", 'sitemap.news.xml', 'sitemap.xml'], array_keys($files));
        self::assertStringContainsString('<loc>https://example.com/sitemap.news.xml</loc>', $files['sitemap.xml']);
        self::assertStringContainsString('<loc>https://example.com/a</loc>', $files['sitemap.news.xml']);
    }

    /**
     * The report names each file with its pages and bytes, and a part with the limit that closed it: the pages, or the
     * bytes, which long addresses reach first.
     */
    public function testTheReportSaysWhichLimitCutAFile(): void
    {
        $pages = new class implements UrlProvider {
            public function provide(UrlContainer $urls, ?string $section): void
            {
                foreach (range(1, 5) as $number) {
                    $urls->add(new Url('https://example.com/news/'.$number), 'news');
                }

                $urls->add(new Url('https://example.com/'.str_repeat('l', 1500)), 'long');
                $urls->add(new Url('https://example.com/'.str_repeat('m', 1500)), 'long');
                $urls->add(new Url('https://example.com/about'), 'pages');
            }
        };
        $page = \strlen(XmlWriter::url(new Url('https://example.com/news/1')));
        $frame = \strlen(XmlWriter::urlset([]));
        $command = new DumpSitemapsCommand(new Sitemaps([$pages]), new RequestContext(host: 'example.com', scheme: 'https'), $this->directory, 2, maxBytes: 2000);

        self::assertSame(Command::SUCCESS, $command(new SymfonyStyle(new ArrayInput([]), $this->output)));
        $report = $this->output->fetch();

        self::assertStringContainsString(\sprintf('sitemap.news_0.xml: 2 pages, %d bytes, cut at the pages limit', $frame + 2 * $page), $report);
        self::assertStringContainsString('sitemap.news_1.xml: 2 pages, '.($frame + 2 * $page).' bytes, cut at the pages limit', $report);
        self::assertStringContainsString('sitemap.news_2.xml: 1 pages, '.($frame + $page).' bytes'."\n", $report);
        self::assertMatchesRegularExpression('/sitemap\.long_0\.xml: 1 pages, \d+ bytes, cut at the bytes limit\n/', $report);
        self::assertMatchesRegularExpression('/sitemap\.long_1\.xml: 1 pages, \d+ bytes\n/', $report);
        self::assertMatchesRegularExpression('/sitemap\.pages\.xml: 1 pages, \d+ bytes\n/', $report);
        self::assertSame(['sitemap.long_0.xml', 'sitemap.long_1.xml', 'sitemap.news_0.xml', 'sitemap.news_1.xml', 'sitemap.news_2.xml', 'sitemap.pages.xml', 'sitemap.xml'], array_keys($this->files()));
    }

    public function testABaseUrlOnLocalhostIsRefusedUnlessAllowed(): void
    {
        $refused = new DumpSitemapsCommand(new Sitemaps([$this->pages()]), new RequestContext(), $this->directory, 50000);

        try {
            $refused(new SymfonyStyle(new ArrayInput([]), $this->output), baseUrl: 'http://localhost:8000');
            self::fail('An index on localhost was written.');
        } catch (InvalidSitemap) {
        }

        $allowed = new DumpSitemapsCommand(new Sitemaps([$this->pages()]), new RequestContext(), $this->directory, 50000, allowLocalhost: true);
        self::assertSame(Command::SUCCESS, $allowed(new SymfonyStyle(new ArrayInput([]), $this->output), baseUrl: 'http://localhost:8000'));
        self::assertStringContainsString('<loc>http://localhost:8000/sitemap.news.xml</loc>', $this->files()['sitemap.xml']);
    }

    public function testTheRoutersLocalhostIsRefusedWithoutABaseUrl(): void
    {
        $command = new DumpSitemapsCommand(new Sitemaps([$this->pages()]), new RequestContext(), $this->directory, 50000);

        self::assertSame(Command::FAILURE, $command(new SymfonyStyle(new ArrayInput([]), $this->output)));
        self::assertStringContainsString('framework.router.default_uri', $this->output->fetch());
        self::assertSame(['sitemap.old.xml' => 'previous file', 'sitemap.xml' => 'previous index'], $this->files());
    }

    public function testAMissingDirectoryIsMadeWithItsParents(): void
    {
        $umask = umask(0);

        try {
            self::assertSame(Command::SUCCESS, $this->dump($this->pages(), $this->directory.'/made/deeper/'));
        } finally {
            umask($umask);
        }

        self::assertSame(0o775, fileperms($this->directory.'/made/deeper') & 0o777);
        self::assertFileExists($this->directory.'/made/deeper/sitemap.news.xml');
        self::assertStringContainsString('writtenin'.$this->directory.'/made/deeper:1files', $this->compact($this->output->fetch()));
    }

    public function testADirectoryThatCannotBeMadeIsRefused(): void
    {
        $this->makeTheDirectoryReadOnly();

        self::assertSame(Command::FAILURE, $this->dump($this->pages(), $this->directory.'/made'));
        $written = $this->compact($this->output->fetch());
        self::assertStringContainsString('Thedirectory"'.$this->directory.'/made"cannotbemade.', $written);
        self::assertStringNotContainsString('cannotbewritten', $written, 'the command stops there');
    }

    /**
     * The temporary files are written in the directory itself, so a parent that cannot be written does not matter.
     */
    public function testADirectoryUnderAParentThatCannotBeWrittenIsWritten(): void
    {
        mkdir($this->directory.'/public');
        chmod($this->directory, 0o555);

        self::assertSame(Command::SUCCESS, $this->dump($this->pages(), $this->directory.'/public'));
        self::assertSame(['.', '..', 'sitemap.news.xml', 'sitemap.xml'], scandir($this->directory.'/public'));
    }

    public function testAFileThatCannotBeRenamedLeavesNoTemporaryFile(): void
    {
        mkdir($this->directory.'/sitemap.news.xml');
        touch($this->directory.'/sitemap.news.xml/taken');

        self::assertSame(Command::FAILURE, $this->dump($this->pages()));
        self::assertStringContainsString('The file "sitemap.news.xml" cannot be written', $this->output->fetch());
        self::assertSame(['.', '..', 'sitemap.news.xml', 'sitemap.old.xml', 'sitemap.xml'], scandir($this->directory));
        self::assertSame('previous index', file_get_contents($this->directory.'/sitemap.xml'));
    }

    public function testTheSectionsAreGzippedAtTheBestCompression(): void
    {
        self::assertSame(Command::SUCCESS, $this->dump($this->pages(), gzip: true));

        $gzip = (string) file_get_contents($this->directory.'/sitemap.news.xml.gz');
        self::assertSame(2, \ord($gzip[8]), 'the extra flags of the gzip header say: the slowest, best compression');
        self::assertStringContainsString('<loc>https://example.com/a</loc>', (string) gzdecode($gzip));
        self::assertStringContainsString('<loc>https://example.com/sitemap.news.xml.gz</loc>', (string) file_get_contents($this->directory.'/sitemap.xml'));
    }

    public function testTheSectionsAreNotGzippedByDefault(): void
    {
        $command = new DumpSitemapsCommand(new Sitemaps([$this->pages()]), new RequestContext(host: 'example.com', scheme: 'https'), $this->directory, 50000);

        self::assertSame(Command::SUCCESS, $command(new SymfonyStyle(new ArrayInput([]), $this->output)));
        self::assertSame(['sitemap.news.xml', 'sitemap.xml'], array_keys($this->files()));
    }

    public function testEachFileWrittenIsReportedWithItsPages(): void
    {
        self::assertSame(Command::SUCCESS, $this->dump($this->pages()));
        self::assertStringContainsString('sitemap.news.xml: 1 pages', $this->output->fetch());
    }

    public function testAGivenBaseUrlWinsOverTheRoutersAndLosesItsTrailingSlash(): void
    {
        $command = new DumpSitemapsCommand(new Sitemaps([$this->pages()]), new RequestContext(host: 'example.com', scheme: 'https'), $this->directory, 50000);

        self::assertSame(Command::SUCCESS, $command(new SymfonyStyle(new ArrayInput([]), $this->output), baseUrl: 'https://static.example.org/maps/'));
        self::assertStringContainsString('<loc>https://static.example.org/maps/sitemap.news.xml</loc>', $this->files()['sitemap.xml']);
    }

    public function testOnlyTheFilesNamedLikeASitemapAreRemoved(): void
    {
        file_put_contents($this->directory.'/old.sitemap.old.xml', 'not a sitemap: its name does not start with sitemap.');

        self::assertSame(Command::SUCCESS, $this->dump($this->pages()));
        self::assertSame(['old.sitemap.old.xml', 'sitemap.news.xml', 'sitemap.xml'], array_keys($this->files()));
    }

    public function testEachFileGetsItsCompressedCopies(): void
    {
        self::assertSame(Command::SUCCESS, $this->dump($this->pages(), compressor: $this->compressor()));

        $files = $this->files();
        self::assertSame(['sitemap.news.xml', 'sitemap.news.xml.br', 'sitemap.news.xml.zst', 'sitemap.xml', 'sitemap.xml.br', 'sitemap.xml.zst'], array_keys($files));
        self::assertSame('br:'.$files['sitemap.xml'], $files['sitemap.xml.br']);
        self::assertSame('zst:'.$files['sitemap.news.xml'], $files['sitemap.news.xml.zst']);
    }

    public function testTheGzipCompressorOfAssetMapperWritesAGzipCopy(): void
    {
        self::assertSame(Command::SUCCESS, $this->dump($this->pages(), compressor: new ChainCompressor([new GzipCompressor()])));

        $files = $this->files();
        self::assertSame(['sitemap.news.xml', 'sitemap.news.xml.gz', 'sitemap.xml', 'sitemap.xml.gz'], array_keys($files));
        self::assertSame($files['sitemap.xml'], gzdecode($files['sitemap.xml.gz']));
    }

    public function testAGzippedSectionIsNotCompressedAgain(): void
    {
        self::assertSame(Command::SUCCESS, $this->dump($this->pages(), gzip: true, compressor: $this->compressor()));
        self::assertSame(['sitemap.news.xml.gz', 'sitemap.xml', 'sitemap.xml.br', 'sitemap.xml.zst'], array_keys($this->files()));
    }

    /**
     * @return iterable<string, array{int, string}>
     */
    public static function compressorFailures(): iterable
    {
        yield 'on a section' => [1, 'sitemap.news.xml'];
        yield 'on the index' => [2, 'sitemap.xml'];
    }

    #[DataProvider('compressorFailures')]
    public function testACompressorThatFailsKeepsThePreviousDump(int $failingCall, string $file): void
    {
        self::assertSame(Command::FAILURE, $this->dump($this->pages(), compressor: $this->compressor($failingCall)));
        self::assertStringContainsString('The file "'.$file.'" cannot be written', $this->output->fetch());
        self::assertSame(['sitemap.old.xml' => 'previous file', 'sitemap.xml' => 'previous index'], $this->files());
    }

    public function testEverySectionGetsItsCompressedCopies(): void
    {
        self::assertSame(Command::SUCCESS, $this->dump($this->twoSections(), compressor: $this->compressor()));
        self::assertSame(['sitemap.events.xml', 'sitemap.events.xml.br', 'sitemap.events.xml.zst', 'sitemap.news.xml', 'sitemap.news.xml.br', 'sitemap.news.xml.zst', 'sitemap.xml', 'sitemap.xml.br', 'sitemap.xml.zst'], array_keys($this->files()));
    }

    /**
     * The section written before the one whose compression fails leaves no temporary file either.
     */
    public function testACompressorThatFailsOnALaterSectionKeepsThePreviousDump(): void
    {
        self::assertSame(Command::FAILURE, $this->dump($this->twoSections(), compressor: $this->compressor(2)));
        self::assertSame(['sitemap.old.xml' => 'previous file', 'sitemap.xml' => 'previous index'], $this->files());
    }

    public function testACopyThatCannotBeRenamedLeavesNoTemporaryFile(): void
    {
        mkdir($this->directory.'/sitemap.xml.zst');
        touch($this->directory.'/sitemap.xml.zst/taken');

        self::assertSame(Command::FAILURE, $this->dump($this->pages(), compressor: $this->compressor()));
        self::assertStringContainsString('The file "sitemap.xml.zst" cannot be written', $this->output->fetch());
        self::assertSame(['.', '..', 'sitemap.news.xml', 'sitemap.news.xml.br', 'sitemap.news.xml.zst', 'sitemap.old.xml', 'sitemap.xml', 'sitemap.xml.br', 'sitemap.xml.zst'], scandir($this->directory));
        self::assertSame('previous index', file_get_contents($this->directory.'/sitemap.xml'));
    }

    /**
     * Copies a web server would send in place of the new files are removed once no compressor writes them.
     */
    public function testTheCompressedCopiesOfAnEarlierDumpAreRemoved(): void
    {
        foreach (['sitemap.xml.br', 'sitemap.xml.zst', 'sitemap.xml.gz', 'sitemap.news.xml.br', 'sitemap.old.xml.zst'] as $copy) {
            file_put_contents($this->directory.'/'.$copy, 'previous copy');
        }

        self::assertSame(Command::SUCCESS, $this->dump($this->pages()));
        self::assertSame(['sitemap.news.xml', 'sitemap.xml'], array_keys($this->files()));
    }

    /**
     * @return iterable<string, array{RequestContext, string}>
     */
    public static function routers(): iterable
    {
        yield 'http on its port' => [new RequestContext(host: 'example.com', scheme: 'http', httpPort: 80), 'http://example.com/sitemap.news.xml'];
        yield 'http on another port, under a path' => [new RequestContext(baseUrl: '/shop', host: 'example.com', scheme: 'http', httpPort: 8080), 'http://example.com:8080/shop/sitemap.news.xml'];
        yield 'https on another port' => [new RequestContext(host: 'example.com', scheme: 'https', httpPort: 8080, httpsPort: 8443), 'https://example.com:8443/sitemap.news.xml'];
        // The ports next to the defaults, and each default for the other scheme, are written.
        yield 'https on 442' => [new RequestContext(host: 'example.com', scheme: 'https', httpsPort: 442), 'https://example.com:442/sitemap.news.xml'];
        yield 'https on 444' => [new RequestContext(host: 'example.com', scheme: 'https', httpsPort: 444), 'https://example.com:444/sitemap.news.xml'];
        yield 'http on 79' => [new RequestContext(host: 'example.com', scheme: 'http', httpPort: 79), 'http://example.com:79/sitemap.news.xml'];
        yield 'http on 81' => [new RequestContext(host: 'example.com', scheme: 'http', httpPort: 81), 'http://example.com:81/sitemap.news.xml'];
        yield 'http on 443' => [new RequestContext(host: 'example.com', scheme: 'http', httpPort: 443), 'http://example.com:443/sitemap.news.xml'];
        yield 'https on 80' => [new RequestContext(host: 'example.com', scheme: 'https', httpsPort: 80), 'https://example.com:80/sitemap.news.xml'];
    }

    #[DataProvider('routers')]
    public function testTheBaseUrlIsTheRoutersAddress(RequestContext $context, string $loc): void
    {
        self::assertSame(Command::SUCCESS, $this->dump($this->pages(), context: $context));
        self::assertStringContainsString('<loc>'.$loc.'</loc>', (string) file_get_contents($this->directory.'/sitemap.xml'));
    }

    private function dump(UrlProvider $provider, ?string $directory = null, bool $gzip = false, ?RequestContext $context = null, ?CompressorInterface $compressor = null): int
    {
        $command = new DumpSitemapsCommand(new Sitemaps([$provider]), $context ?? new RequestContext(host: 'example.com', scheme: 'https'), $this->directory, 50000, compressor: $compressor);

        return $command(new SymfonyStyle(new ArrayInput([]), $this->output), $directory, gzip: $gzip);
    }

    /**
     * A compressor that writes a Brotli copy, then a Zstandard one, each the file behind the name of its format; it
     * fails at the call given, after its Brotli copy.
     */
    private function compressor(int $failingCall = 0): CompressorInterface
    {
        return new class($failingCall) implements CompressorInterface {
            private int $calls = 0;

            public function __construct(private readonly int $failingCall)
            {
            }

            public function compress(string $path): void
            {
                file_put_contents($path.'.br', 'br:'.file_get_contents($path));

                if (++$this->calls === $this->failingCall) {
                    throw new RuntimeException('The brotli command failed.');
                }

                file_put_contents($path.'.zst', 'zst:'.file_get_contents($path));
            }
        };
    }

    /**
     * The output without its spaces and line breaks, which the console puts where its width ends.
     */
    private function compact(string $output): string
    {
        return (string) preg_replace('/\s+/', '', $output);
    }

    private function pages(): UrlProvider
    {
        return new class implements UrlProvider {
            public function provide(UrlContainer $urls, ?string $section): void
            {
                $urls->add(new Url('https://example.com/a'), 'news');
            }
        };
    }

    private function twoSections(): UrlProvider
    {
        return new class implements UrlProvider {
            public function provide(UrlContainer $urls, ?string $section): void
            {
                $urls->add(new Url('https://example.com/a'), 'news');
                $urls->add(new Url('https://example.com/b'), 'events');
            }
        };
    }

    /**
     * Every file of the directory and its content, hidden ones included, by name.
     *
     * @return array<string, string>
     */
    private function files(): array
    {
        $files = [];

        foreach (new DirectoryIterator($this->directory) as $file) {
            if (!$file->isDot()) {
                $files[$file->getFilename()] = (string) file_get_contents($file->getPathname());
            }
        }

        ksort($files);

        return $files;
    }

    /**
     * A user who writes even in a read-only directory, such as root in a container, cannot see these failures.
     */
    private function makeTheDirectoryReadOnly(): void
    {
        chmod($this->directory, 0o555);
        clearstatcache();

        if (is_writable($this->directory)) {
            self::markTestSkipped('The tests run as a user who writes in a read-only directory.');
        }
    }
}
