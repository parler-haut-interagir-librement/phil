<?php

declare(strict_types=1);

namespace Phil\ContentTransferBundle\Tests\Unit\Console;

use DateTimeImmutable;
use Override;
use Phil\ContentTransfer\Exporter;
use Phil\ContentTransfer\InMemoryIdentityMap;
use Phil\ContentTransfer\Item;
use Phil\ContentTransfer\ItemRef;
use Phil\ContentTransfer\PackageJson;
use Phil\ContentTransfer\Rules;
use Phil\ContentTransferBundle\Application\ContentTransfers;
use Phil\ContentTransferBundle\Application\InMemoryReceiptStore;
use Phil\ContentTransferBundle\Application\PackagePuller;
use Phil\ContentTransferBundle\Application\PackageSource;
use Phil\ContentTransferBundle\Application\Receipt;
use Phil\ContentTransferBundle\Infrastructure\Console\ImportCommand;
use Phil\ContentTransferBundle\Infrastructure\Console\PullCommand;
use Phil\ContentTransferBundle\Infrastructure\Console\PurgeCommand;
use Phil\ContentTransferBundle\Infrastructure\Console\ReceiveCommand;
use Phil\ContentTransferBundle\Tests\Fixture\MemorySite;
use Phil\ContentTransferBundle\Tests\Fixture\Packages;
use Phil\SafeHttp\Limits;
use Phil\SafeHttp\SafeHttpClient;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

#[CoversClass(PullCommand::class)]
#[CoversClass(ReceiveCommand::class)]
#[CoversClass(ImportCommand::class)]
#[CoversClass(PurgeCommand::class)]
final class CommandsTest extends TestCase
{
    private InMemoryReceiptStore $receipts;

    private MemorySite $target;

    private ContentTransfers $transfers;

    private string $file;

    #[Override]
    protected function setUp(): void
    {
        $this->receipts = new InMemoryReceiptStore();
        $this->target = new MemorySite();
        $this->transfers = new ContentTransfers($this->receipts, $this->target, new InMemoryIdentityMap(), new MockClock(), Rules::defaults(), true);
        $this->file = (string) tempnam(sys_get_temp_dir(), 'transfer');
    }

    #[Override]
    protected function tearDown(): void
    {
        @unlink($this->file);
    }

    public function testTheNames(): void
    {
        self::assertSame('phil:content-transfer:pull', PullCommand::NAME);
        self::assertSame('phil:content-transfer:receive', ReceiveCommand::NAME);
        self::assertSame('phil:content-transfer:import', ImportCommand::NAME);
        self::assertSame('phil:content-transfer:purge', PurgeCommand::NAME);
    }

    public function testAnOldPackageOverALaterOneIsWarnedOfInThePreviewAndTheImport(): void
    {
        $old = $this->transfers->receive(Packages::json(exportedAt: '2026-05-05 10:00:00 UTC'));
        $recent = $this->transfers->receive(Packages::json(exportedAt: '2026-05-10 10:00:00 UTC'));
        $tester = new CommandTester(new Command(ImportCommand::NAME, new ImportCommand($this->transfers)));

        self::assertSame(Command::SUCCESS, $tester->execute(['receipt' => $recent->id]));
        self::assertStringNotContainsString('exported later', $this->flat($tester));

        foreach ([true, false] as $dryRun) {
            self::assertSame(Command::SUCCESS, $tester->execute(['receipt' => $old->id, '--dry-run' => $dryRun]));
            self::assertStringContainsString('A package exported later, on 2026-05-10T10:00:00+00:00, was already imported from the same site', $this->flat($tester));
        }
    }

    public function testTheItemsKeptAreSaidToKeepTheirLinks(): void
    {
        $transfers = new ContentTransfers($this->receipts, $this->target, new InMemoryIdentityMap(), new MockClock(), Rules::defaults()->keepingExisting(), true);
        $tester = new CommandTester(new Command(ImportCommand::NAME, new ImportCommand($transfers)));

        $tester->execute(['receipt' => $transfers->receive(Packages::json())->id]);
        self::assertStringNotContainsString('links were not checked', $this->flat($tester));

        $tester->execute(['receipt' => $transfers->receive(Packages::json())->id]);
        self::assertStringContainsString('1 items are kept as they are; their links were not checked.', $this->flat($tester));
    }

    public function testThePurgeSaysHowManyReceiptsItDeleted(): void
    {
        $clock = new MockClock();
        $transfers = new ContentTransfers($this->receipts, $this->target, new InMemoryIdentityMap(), $clock, Rules::defaults(), true);
        $transfers->receive(Packages::json());

        $clock->modify('+8 days');
        $tester = new CommandTester(new Command(PurgeCommand::NAME, new PurgeCommand($transfers, 7)));

        self::assertSame(Command::SUCCESS, $tester->execute([]));
        self::assertStringContainsString('1 receipts deleted.', $this->flat($tester));
        self::assertSame([], $this->receipts->recent(1));
    }

    public function testAPullKeepsThePackageAndSaysHowToPreviewIt(): void
    {
        $tester = $this->pull([new MockResponse(Packages::json(), ['response_headers' => ['Content-Type' => 'application/json']])]);

        self::assertSame(Command::SUCCESS, $tester->execute(['source' => 'site-a', 'roots' => ['page:42'], '--depth' => '1']));

        $receipt = $this->only();
        self::assertSame('site-a', $receipt->source);
        self::assertStringContainsString('Received 3 items from "site-a.example" as '.$receipt->id.'. Preview: phil:content-transfer:import '.$receipt->id.' --dry-run', $this->flat($tester));
    }

    public function testAPullGoesThreeLinksDeepByDefault(): void
    {
        $response = new MockResponse(Packages::json(), ['response_headers' => ['Content-Type' => 'application/json']]);

        self::assertSame(Command::SUCCESS, $this->pull([$response])->execute(['source' => 'site-a', 'roots' => ['page:42']]));
        self::assertStringEndsWith('&depth=3', $response->getRequestUrl());
    }

    public function testAPullThatFailsSaysWhy(): void
    {
        $tester = $this->pull([new MockResponse('', ['http_code' => 404])]);

        self::assertSame(Command::FAILURE, $tester->execute(['source' => 'site-a', 'roots' => ['page:42']]));
        self::assertStringContainsString('The source site "site-a" answered with the status 404.', $this->flat($tester));
        self::assertSame(Command::FAILURE, $tester->execute(['source' => 'site-a', 'roots' => ['page']]));
        self::assertStringContainsString('The key of an item is its kind and its identifier', $this->flat($tester));
    }

    public function testAFileIsReceived(): void
    {
        file_put_contents($this->file, Packages::json());
        $tester = new CommandTester(new Command(ReceiveCommand::NAME, new ReceiveCommand($this->transfers)));

        self::assertSame(Command::SUCCESS, $tester->execute(['file' => $this->file, '--origin' => 'site-a.example']));

        $receipt = $this->only();
        self::assertNull($receipt->source);
        self::assertStringContainsString('Received 3 items from "site-a.example" as '.$receipt->id.'.', $this->flat($tester));
    }

    public function testAFileOnLocalhostIsReceivedOnlyWhenAllowed(): void
    {
        file_put_contents($this->file, Packages::json('localhost'));
        $tester = new CommandTester(new Command(ReceiveCommand::NAME, new ReceiveCommand($this->transfers)));

        self::assertSame(Command::FAILURE, $tester->execute(['file' => $this->file]));
        self::assertSame(Command::SUCCESS, $tester->execute(['file' => $this->file, '--allow-localhost' => true]));
        self::assertTrue($this->only()->allowLocalhost);
    }

    public function testAFileOfAnotherSiteOrUnreadableIsRefused(): void
    {
        file_put_contents($this->file, Packages::json('site-c.example'));
        $tester = new CommandTester(new Command(ReceiveCommand::NAME, new ReceiveCommand($this->transfers)));

        self::assertSame(Command::FAILURE, $tester->execute(['file' => $this->file, '--origin' => 'site-a.example']));
        self::assertStringContainsString('The package comes from "site-c.example", not from "site-a.example".', $this->flat($tester));
        self::assertSame(Command::FAILURE, $tester->execute(['file' => $this->file.'.missing']));
        self::assertStringContainsString('cannot be read.', $this->flat($tester));
        self::assertSame(Command::FAILURE, $tester->execute(['file' => sys_get_temp_dir()]));
        self::assertStringContainsString('cannot be read.', $this->flat($tester));
        self::assertSame([], $this->receipts->recent(1));
    }

    public function testAFileLargerThanAPackageIsRefusedWithoutReadingItAll(): void
    {
        $handle = fopen($this->file, 'w');
        self::assertIsResource($handle);
        ftruncate($handle, 64 * 1024 * 1024 + 1024);
        fclose($handle);
        $tester = new CommandTester(new Command(ReceiveCommand::NAME, new ReceiveCommand($this->transfers)));

        self::assertSame(Command::FAILURE, $tester->execute(['file' => $this->file]));
        self::assertStringContainsString('A package is 67108864 bytes at most.', $this->flat($tester));
    }

    public function testTheDryRunShowsThePlanAndWritesNothing(): void
    {
        $receipt = $this->transfers->receive(Packages::json());
        $tester = new CommandTester(new Command(ImportCommand::NAME, new ImportCommand($this->transfers)));

        self::assertSame(Command::SUCCESS, $tester->execute(['receipt' => $receipt->id, '--dry-run' => true]));

        $output = $this->flat($tester);
        self::assertMatchesRegularExpression('/Action\s+Items/', $output);
        self::assertMatchesRegularExpression('/create\s+3/', $output);
        self::assertMatchesRegularExpression('/update\s+0/', $output);
        self::assertMatchesRegularExpression('/unresolved\s+0/', $output);
        self::assertStringContainsString('These links will still point to the source site: * page:42 → https://site-a.example/gone', $output);
        self::assertStringContainsString('Nothing was written. Import: phil:content-transfer:import '.$receipt->id, $output);
        self::assertSame([], $this->target->records);
    }

    public function testTheImportWritesAndSaysSo(): void
    {
        $receipt = $this->transfers->receive(Packages::json());
        $tester = new CommandTester(new Command(ImportCommand::NAME, new ImportCommand($this->transfers)));

        self::assertSame(Command::SUCCESS, $tester->execute(['receipt' => $receipt->id]));
        self::assertStringContainsString('Imported.', $this->flat($tester));
        self::assertStringNotContainsString('Nothing was written', $this->flat($tester));
        self::assertCount(2, $this->target->records['page'] ?? []);

        self::assertSame(Command::FAILURE, $tester->execute(['receipt' => $receipt->id]));
        self::assertStringContainsString('was let go after its import', $this->flat($tester));
    }

    public function testAStoredPackageTheLibraryRefusesIsNamed(): void
    {
        $this->receipts->add(new Receipt('01JD5Z0000000000000000000A', 'site-a.example', null, str_repeat('0', 64), new DateTimeImmutable('@0'), new DateTimeImmutable('@0'), 1, false), '{}');
        $tester = new CommandTester(new Command(ImportCommand::NAME, new ImportCommand($this->transfers)));

        self::assertSame(Command::FAILURE, $tester->execute(['receipt' => '01JD5Z0000000000000000000A', '--dry-run' => true]));
        self::assertStringContainsString('[ERROR]', $tester->getDisplay());
    }

    public function testAnUnknownReceiptIsNamed(): void
    {
        $tester = new CommandTester(new Command(ImportCommand::NAME, new ImportCommand($this->transfers)));

        self::assertSame(Command::FAILURE, $tester->execute(['receipt' => '01JD5Z0000000000000000000A', '--dry-run' => true]));
        self::assertStringContainsString('No package was received under "01JD5Z0000000000000000000A".', $this->flat($tester));
    }

    public function testAPlanWithNoLinkLeftWarnsOfNone(): void
    {
        $site = new MemorySite();
        $site->give(new Item(new ItemRef('page', '1'), ['title' => 'Alone']));

        $json = PackageJson::encode(new Exporter($site, new MockClock())->export(Packages::origin(), [new ItemRef('page', '1')]));
        $receipt = $this->transfers->receive($json);
        $tester = new CommandTester(new Command(ImportCommand::NAME, new ImportCommand($this->transfers)));

        self::assertSame(Command::SUCCESS, $tester->execute(['receipt' => $receipt->id, '--dry-run' => true]));
        self::assertStringNotContainsString('still point', $this->flat($tester));
    }

    /**
     * @param list<MockResponse> $responses
     */
    private function pull(array $responses): CommandTester
    {
        $client = new SafeHttpClient(new MockHttpClient($responses), new Limits(), ['site-a.example' => '93.184.215.14']);
        $puller = new PackagePuller([new PackageSource('site-a', 'https://site-a.example/export', 'site-a.example', 'token', false)], $this->transfers, $client);

        return new CommandTester(new Command(PullCommand::NAME, new PullCommand($puller)));
    }

    private function only(): Receipt
    {
        $receipts = $this->receipts->recent(2);
        self::assertCount(1, $receipts);

        return $receipts[0];
    }

    /**
     * The output on one line, as wide as the terminal of the run may be: a note's continuation lines start with "!".
     */
    private function flat(CommandTester $tester): string
    {
        return (string) preg_replace('/\s+/', ' ', (string) preg_replace('/^ ! /m', ' ', $tester->getDisplay()));
    }
}
