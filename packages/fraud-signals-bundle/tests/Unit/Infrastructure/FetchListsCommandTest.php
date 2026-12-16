<?php

declare(strict_types=1);

namespace Phil\FraudSignalsBundle\Tests\Unit\Infrastructure;

use Exception;
use Override;
use Phil\FraudSignalsBundle\Infrastructure\Console\FetchListsCommand;
use Phil\FraudSignalsBundle\Infrastructure\Lists\ListFiles;
use Phil\FraudSignalsBundle\Infrastructure\Lists\ListSource;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Contracts\HttpClient\Exception\TransportExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

#[CoversClass(FetchListsCommand::class)]
final class FetchListsCommandTest extends TestCase
{
    private const string TOR = 'https://lists.example/tor.txt';

    private const string DISPOSABLE = 'https://lists.example/disposable.txt';

    private string $directory;

    #[Override]
    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir().'/phil-fraud-signals-bundle-fetch-'.bin2hex(random_bytes(6));
    }

    #[Override]
    protected function tearDown(): void
    {
        foreach ($this->paths(glob($this->directory.'/*')) as $file) {
            unlink($file);
        }

        if (is_dir($this->directory)) {
            rmdir($this->directory);
        }
    }

    public function testEveryListWithAnAddressIsDownloadedCheckedAndWritten(): void
    {
        $requests = [];
        $client = new MockHttpClient(static function (string $method, string $url, array $options) use (&$requests): MockResponse {
            $requests[] = [$method, $url, $options['max_redirects'], $options['headers']];

            return new MockResponse(self::TOR === $url ? "192.0.2.1\n198.51.100.0/24\n" : "mailinator.com\n");
        });

        $tester = $this->tester($client);

        self::assertSame(Command::SUCCESS, $tester->execute([]));
        self::assertSame("192.0.2.1\n198.51.100.0/24\n", file_get_contents($this->directory.'/ip.tor.txt'));
        self::assertSame("mailinator.com\n", file_get_contents($this->directory.'/email.disposable.txt'));
        self::assertFileDoesNotExist($this->directory.'/ip.hosting.txt');
        self::assertSame([
            \sprintf('ip.tor: 2 entries written to %s/ip.tor.txt.', $this->directory),
            \sprintf('ip.hosting: no address, the application writes %s/ip.hosting.txt itself.', $this->directory),
            \sprintf('email.disposable: 1 entries written to %s/email.disposable.txt.', $this->directory),
        ], $this->lines($tester));
        self::assertCount(2, $requests);
        self::assertSame(['GET', self::TOR, 3], \array_slice($requests[0], 0, 3));
        self::assertIsArray($requests[0][3]);
        self::assertContains('Accept: text/plain', $requests[0][3]);
    }

    public function testOnlyTheNamedListsAreDownloaded(): void
    {
        $tester = $this->tester(new MockHttpClient([new MockResponse("mailinator.com\n")]));

        self::assertSame(Command::SUCCESS, $tester->execute(['signals' => ['email.disposable']]));
        self::assertFileExists($this->directory.'/email.disposable.txt');
        self::assertFileDoesNotExist($this->directory.'/ip.tor.txt');
        self::assertCount(1, $this->lines($tester));
    }

    public function testAnUnknownNameIsRefusedBeforeAnyDownload(): void
    {
        $tester = $this->tester(new MockHttpClient(static fn (): never => self::fail('Nothing is downloaded.')));

        self::assertSame(Command::INVALID, $tester->execute(['signals' => ['ip.tor', 'ip.vpn']]));
        self::assertStringContainsString('No list is read by ip.vpn. The lists: ip.tor, ip.hosting, email.disposable.', $this->display($tester));
    }

    public function testWithoutListsTheRefusalSaysSo(): void
    {
        $tester = new CommandTester(new FetchListsCommand([], new ListFiles(), new MockHttpClient()));

        self::assertSame(Command::INVALID, $tester->execute(['signals' => ['ip.tor']]));
        self::assertStringContainsString('The lists: none.', $this->display($tester));
        self::assertSame(Command::SUCCESS, $tester->execute([]));
    }

    public function testAListThatFailsKeepsItsFileAndTheOthersAreStillDownloaded(): void
    {
        new ListFiles()->write($this->directory.'/ip.tor.txt', "192.0.2.1\n");
        $tester = $this->tester(new MockHttpClient([
            new MockResponse("192.0.2.1\nnot an address\n"),
            new MockResponse("mailinator.com\n"),
        ]));

        self::assertSame(Command::FAILURE, $tester->execute([]));
        self::assertSame("192.0.2.1\n", file_get_contents($this->directory.'/ip.tor.txt'));
        self::assertFileExists($this->directory.'/email.disposable.txt');
        self::assertStringContainsString('ip.tor: Line 2 holds no IP address or network. The previous file stays.', $this->display($tester));
    }

    public function testAnAnswerOtherThanOkIsRefused(): void
    {
        $tester = $this->tester(new MockHttpClient(new MockResponse('gone', ['http_code' => 404])));

        self::assertSame(Command::FAILURE, $tester->execute(['signals' => ['ip.tor']]));
        self::assertStringContainsString('ip.tor: The server answered 404. The previous file stays.', $this->display($tester));
        self::assertFileDoesNotExist($this->directory.'/ip.tor.txt');
    }

    public function testAFailedTransferIsReported(): void
    {
        $tester = $this->tester(new MockHttpClient(new MockResponse('', ['error' => 'connection refused'])));

        self::assertSame(Command::FAILURE, $tester->execute(['signals' => ['ip.tor']]));
        self::assertStringContainsString('connection refused', $this->display($tester));
    }

    public function testAListLongerThanTheBoundIsCutShort(): void
    {
        $chunks = static function (): iterable {
            yield str_repeat('a', ListFiles::MAX_BYTES);

            yield 'b';
        };
        $tester = $this->tester(new MockHttpClient(new MockResponse($chunks())));

        self::assertSame(Command::FAILURE, $tester->execute(['signals' => ['ip.tor']]));
        self::assertStringContainsString(\sprintf('ip.tor: The server sent more than %d bytes.', ListFiles::MAX_BYTES), $this->display($tester));
    }

    public function testATransferErrorOfAnyClientIsReported(): void
    {
        $client = new MockHttpClient(static fn (): never => throw new class('The proxy refused.') extends Exception implements TransportExceptionInterface {});
        $tester = $this->tester($client);

        self::assertSame(Command::FAILURE, $tester->execute(['signals' => ['ip.tor']]));
        self::assertStringContainsString('ip.tor: The proxy refused. The previous file stays.', $this->display($tester));
    }

    public function testAListOfExactlyTheBoundIsRead(): void
    {
        $text = "192.0.2.1\n";
        $text .= str_repeat('#', ListFiles::MAX_BYTES - \strlen($text));
        $tester = $this->tester(new MockHttpClient(new MockResponse($text)));

        self::assertSame(Command::SUCCESS, $tester->execute(['signals' => ['ip.tor']]));
        self::assertSame(ListFiles::MAX_BYTES, filesize($this->directory.'/ip.tor.txt'));
    }

    public function testAListRedirectedOffHttpsIsRefused(): void
    {
        $tester = $this->tester(new MockHttpClient(new MockResponse("192.0.2.1\n", ['url' => 'http://lists.example/tor.txt'])));

        self::assertSame(Command::FAILURE, $tester->execute(['signals' => ['ip.tor']]));
        self::assertStringContainsString('ip.tor: The list was redirected off HTTPS.', $this->display($tester));
        self::assertFileDoesNotExist($this->directory.'/ip.tor.txt');
    }

    public function testTheCommandHasAClientOfItsOwnWithoutOne(): void
    {
        $command = new FetchListsCommand([], new ListFiles());

        self::assertSame(FetchListsCommand::NAME, $command->getName());
        $client = (fn (): HttpClientInterface => $this->client)->call($command);
        self::assertNotInstanceOf(MockHttpClient::class, $client);
    }

    private function tester(HttpClientInterface $client): CommandTester
    {
        return new CommandTester(new FetchListsCommand([
            new ListSource('ip.tor', true, $this->directory.'/ip.tor.txt', self::TOR, 1_000),
            new ListSource('ip.hosting', true, $this->directory.'/ip.hosting.txt', null, 1_000),
            new ListSource('email.disposable', false, $this->directory.'/email.disposable.txt', self::DISPOSABLE, 1_000),
        ], new ListFiles(), $client));
    }

    /**
     * @return list<string>
     */
    private function lines(CommandTester $tester): array
    {
        return array_values(array_filter(array_map(trim(...), explode("\n", $tester->getDisplay())), static fn (string $line): bool => '' !== $line));
    }

    private function display(CommandTester $tester): string
    {
        return (string) preg_replace('/\s+/', ' ', str_replace(['[ERROR]', '!'], '', $tester->getDisplay()));
    }

    /**
     * @param list<string>|false $paths
     *
     * @return list<string>
     */
    private function paths(array|false $paths): array
    {
        return false === $paths ? [] : $paths;
    }
}
