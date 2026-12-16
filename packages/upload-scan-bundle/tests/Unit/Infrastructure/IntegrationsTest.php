<?php

declare(strict_types=1);

namespace Phil\UploadScanBundle\Tests\Unit\Infrastructure;

use DateTimeImmutable;
use Phil\MediaBundle\Application\MediaLibrary;
use Phil\MediaBundle\Domain\Exception\InvalidMedia;
use Phil\MediaBundle\Infrastructure\Image\GdImageProcessor;
use Phil\MonitoringBundle\Domain\Status\HealthStatus;
use Phil\UploadScan\FakeScanner;
use Phil\UploadScan\OnScanError;
use Phil\UploadScan\ScanPolicy;
use Phil\UploadScanBundle\Application\Event\FileInfected;
use Phil\UploadScanBundle\Application\UploadScanner;
use Phil\UploadScanBundle\Infrastructure\Media\ScanningMediaStorage;
use Phil\UploadScanBundle\Infrastructure\Monitoring\ScannerHealthCheck;
use Phil\UploadScanBundle\Infrastructure\Quarantine\FilesystemQuarantine;
use Phil\UploadScanBundle\Tests\Unit\Fixture\MemoryMediaRepository;
use Phil\UploadScanBundle\Tests\Unit\Fixture\MemoryMediaStorage;
use Phil\UploadScanBundle\Tests\Unit\Fixture\RecordingDispatcher;
use Phil\UploadScanBundle\Tests\Unit\Fixture\Temporary;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

/**
 * The adapters to the bundles the antivirus guards: the media storage and the health check.
 */
#[CoversClass(ScanningMediaStorage::class)]
#[CoversClass(ScannerHealthCheck::class)]
final class IntegrationsTest extends TestCase
{
    public function testAnOriginalIsScannedBeforeItIsStored(): void
    {
        $inner = new MemoryMediaStorage();
        $events = new RecordingDispatcher();
        $storage = new ScanningMediaStorage($inner, new UploadScanner(new FakeScanner(), events: $events));

        $storage->write('originals/01J/1/cover.png', 'an image');

        try {
            $storage->write('originals/01K/1/virus.png', Temporary::eicar());
            self::fail('An infected original was stored.');
        } catch (InvalidMedia $invalidMedia) {
            self::assertSame('The file contains a threat and was refused.', $invalidMedia->getMessage());
        }

        self::assertSame(['originals/01J/1/cover.png' => 'an image'], $inner->files);
        self::assertEquals([new FileInfected('virus.png', 'Eicar-Test-Signature', 'media')], $events->events);
    }

    /**
     * Non-regression of GHSA-cvr9-v475-4f6g and GHSA-f535-mffv-3hgr of EasyAdmin: behind the antivirus, an upload of
     * the media library is still stored under the type found in its bytes, never under the extension it was sent with.
     */
    public function testAScannedUploadIsStoredUnderItsDetectedType(): void
    {
        $inner = new MemoryMediaStorage();
        $library = new MediaLibrary(new MemoryMediaRepository(), new ScanningMediaStorage($inner, new UploadScanner(new FakeScanner())), new GdImageProcessor(), new MockClock(new DateTimeImmutable('2026-12-15 12:00 UTC')));
        $sent = ['photo.php.jpg' => '<?php echo 1;', 'x.html' => '<html><script>alert(1)</script></html>', 'x.phtml' => '<?php echo 1;', 'x.svg' => '<svg xmlns="http://www.w3.org/2000/svg"/>', 'x.PHP' => 'plain text', 'x.php.' => 'plain text'];

        foreach ($sent as $name => $contents) {
            $path = Temporary::file($contents);
            $library->upload($path, $name);
            Temporary::remove(\dirname($path));
        }

        self::assertSame(['photo.bin', 'x.bin', 'x.bin', 'x.bin', 'x.txt', 'x.txt'], array_map(basename(...), array_keys($inner->files)));
    }

    /**
     * The key carries the extension of the detected type, `photo.bin`: the antivirus, its event and the record of the
     * quarantine are given the name the file was sent under, the one an investigation looks for.
     */
    public function testTheAntivirusAndTheQuarantineAreGivenTheNameSent(): void
    {
        $inner = new MemoryMediaStorage();
        $events = new RecordingDispatcher();
        $directory = Temporary::directory();
        $quarantine = new FilesystemQuarantine($directory);
        $library = new MediaLibrary(new MemoryMediaRepository(), new ScanningMediaStorage($inner, new UploadScanner(new FakeScanner(), quarantine: $quarantine, events: $events)), new GdImageProcessor(), new MockClock(new DateTimeImmutable('2026-12-15 12:00 UTC')));
        $path = Temporary::file(Temporary::eicar());

        try {
            $library->upload($path, 'photo.php.jpg');
            self::fail('An infected original was stored.');
        } catch (InvalidMedia $invalidMedia) {
            self::assertSame('The file contains a threat and was refused.', $invalidMedia->getMessage());
        } finally {
            Temporary::remove(\dirname($path));
        }

        $event = $events->events[0] ?? null;
        self::assertInstanceOf(FileInfected::class, $event);
        self::assertSame(['photo.php.jpg', 'media'], [$event->name, $event->context]);
        self::assertSame('photo.php.jpg', $quarantine->file((string) $event->quarantineId)?->name);
        self::assertSame([], $inner->files);
        Temporary::remove($directory);
    }

    public function testAnOriginalWrittenWithItsNameIsKeptWhenClean(): void
    {
        $inner = new MemoryMediaStorage();
        $storage = new ScanningMediaStorage($inner, new UploadScanner(new FakeScanner(error: 'down'), new ScanPolicy(OnScanError::AcceptAndFlag)));

        $storage->writeOriginal('originals/01J/1/photo.jpg', 'an image', 'photo.php.jpg');

        self::assertSame(['originals/01J/1/photo.jpg' => 'an image'], $inner->files);

        $this->expectException(InvalidMedia::class);
        $this->expectExceptionMessageIsOrContains('The file could not be checked for threats. Please try again later.');

        new ScanningMediaStorage($inner, new UploadScanner(new FakeScanner(error: 'down')))->writeOriginal('originals/01K/1/photo.jpg', 'an image', 'photo.jpg');
    }

    public function testWhatIsRenderedFromAnOriginalIsNotScannedAgain(): void
    {
        $inner = new MemoryMediaStorage();
        $storage = new ScanningMediaStorage($inner, new UploadScanner(new FakeScanner(error: 'down')));

        $storage->write('formats/01J/1/card.webp', Temporary::eicar());
        $storage->deletePrefix('formats/01J/');

        self::assertSame(Temporary::eicar(), $storage->read('formats/01J/1/card.webp'));
        self::assertNull($storage->read('originals/none'));
        self::assertSame(['formats/01J/'], $inner->deleted);
    }

    public function testAnOriginalThatCouldNotBeScannedIsRefusedOrStoredAsThePolicySays(): void
    {
        $inner = new MemoryMediaStorage();

        try {
            new ScanningMediaStorage($inner, new UploadScanner(new FakeScanner(error: 'down')))->write('originals/a', 'x');
            self::fail('An unscanned original was stored.');
        } catch (InvalidMedia $invalidMedia) {
            self::assertSame('The file could not be checked for threats. Please try again later.', $invalidMedia->getMessage());
        }

        new ScanningMediaStorage($inner, new UploadScanner(new FakeScanner(error: 'down'), new ScanPolicy(OnScanError::AcceptAndFlag)))->write('originals/b', 'x');

        self::assertSame(['originals/b' => 'x'], $inner->files);
    }

    public function testTheHealthCheckSaysWhetherTheAntivirusAnswers(): void
    {
        $up = new ScannerHealthCheck(new FakeScanner());
        $down = new ScannerHealthCheck(new FakeScanner(reachable: false), 'antivirus');

        self::assertSame(['upload_scan', HealthStatus::Up, 'FakeScanner'], [$up->name(), $up->check()->status, $up->check()->summary]);
        self::assertSame(['antivirus', HealthStatus::Degraded, 'The antivirus does not answer: uploads are refused or flagged.'], [$down->name(), $down->check()->status, $down->check()->summary]);
    }
}
