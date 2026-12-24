<?php

declare(strict_types=1);

namespace Phil\PressKitBundle\Tests\Unit\Application;

use Override;
use Phil\PressKitBundle\Application\Exception\ArchiveFailed;
use Phil\PressKitBundle\Application\KitFile;
use Phil\PressKitBundle\Application\KitMedium;
use Phil\PressKitBundle\Application\PressKitArchive;
use Phil\PressKitBundle\Application\PressKitText;
use Phil\PressKitBundle\Application\ShownPressKit;
use Phil\PressKitBundle\Domain\Biography;
use Phil\PressKitBundle\Domain\Logo;
use Phil\PressKitBundle\Domain\LogoVariant;
use Phil\PressKitBundle\Domain\PressKit;
use Phil\PressKitBundle\Tests\Unit\Fixture\Kits;
use Phil\PressKitBundle\Tests\Unit\Fixture\MemoryKitFiles;
use Phil\PressKitBundle\Tests\Unit\Fixture\TemporaryFiles;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use ZipArchive;

#[CoversClass(PressKitArchive::class)]
#[CoversClass(ArchiveFailed::class)]
final class PressKitArchiveTest extends TestCase
{
    use TemporaryFiles;

    private string $path;

    #[Override]
    protected function setUp(): void
    {
        $this->path = sys_get_temp_dir().'/phil-press-kit-test-'.bin2hex(random_bytes(4)).'.zip';
    }

    #[Override]
    protected function tearDown(): void
    {
        if (is_file($this->path)) {
            unlink($this->path);
        }
    }

    public function testTheArchiveHoldsTheTextsTheReleasesAndTheFiles(): void
    {
        $kit = Kits::full();
        $files = new MemoryKitFiles([
            Kits::LOGO => new KitFile('logo light.svg', 'image/svg+xml', '<svg/>'),
            Kits::PHOTO => new KitFile('night.jpg', 'image/jpeg', 'jpeg'),
            Kits::PORTRAIT => new KitFile('ada.png', 'image/png', 'png'),
        ]);

        $shown = new ShownPressKit($kit, [$kit->releases[0]], [Kits::PHOTO => new KitMedium(4, 'Photo: X', 'CC-BY-4.0')]);
        $temporary = self::temporaryFiles();

        new PressKitArchive($files)->write($shown, $this->path);

        self::assertNoTemporaryFileSince($temporary);
        self::assertSame([
            'press-kit.md' => new PressKitText()->kit($shown, ['photos/01-night.jpg' => Kits::PHOTO]),
            'releases/2026-10-01-announce.md' => new PressKitText()->release($kit->releases[0]),
            'logos/01-light-logo-light.svg' => '<svg/>',
            'photos/01-night.jpg' => 'jpeg',
            'photos/02-logo-light.svg' => '<svg/>',
            'team/01-ada.png' => 'png',
        ], $this->entries());
        self::assertSame([Kits::LOGO, Kits::DARK_LOGO, Kits::PHOTO, Kits::LOGO, Kits::PORTRAIT], $files->asked);
    }

    public function testThePortraitOfTheSecondPersonIsNumberedAfterThePerson(): void
    {
        $kit = new PressKit('k', 'n', true, biographies: [new Biography('a', 't'), new Biography('b', 't', portrait: Kits::PORTRAIT)]);

        new PressKitArchive(new MemoryKitFiles([Kits::PORTRAIT => new KitFile('b.png', 'image/png', 'png')]))->write(new ShownPressKit($kit, []), $this->path);

        self::assertSame(['press-kit.md', 'team/02-b.png'], array_keys($this->entries()));
    }

    public function testTheHeadingsAreThoseOfTheTextGiven(): void
    {
        new PressKitArchive(new MemoryKitFiles(), new PressKitText(['facts' => 'Fiche']))->write(new ShownPressKit(Kits::full(), []), $this->path);

        self::assertStringContainsString('## Fiche', $this->entries()['press-kit.md']);
    }

    public function testTheFilesMayWeighTheSizeAllowed(): void
    {
        $files = new MemoryKitFiles([Kits::LOGO => new KitFile('a.png', 'image/png', '12345'), Kits::DARK_LOGO => new KitFile('b.png', 'image/png', '67890')]);

        $kit = new PressKit('k', 'n', true, logos: [new Logo(Kits::LOGO, LogoVariant::Light), new Logo(Kits::DARK_LOGO, LogoVariant::Dark)]);

        new PressKitArchive($files, maxBytes: 10)->write(new ShownPressKit($kit, []), $this->path);

        self::assertSame(['press-kit.md', 'logos/01-light-a.png', 'logos/02-dark-b.png'], array_keys($this->entries()));
    }

    public function testFilesBeyondTheSizeAllowedAreRefusedBeforeTheArchiveIsWritten(): void
    {
        $files = new MemoryKitFiles([Kits::LOGO => new KitFile('a.png', 'image/png', '12345'), Kits::DARK_LOGO => new KitFile('b.png', 'image/png', '678901')]);

        try {
            new PressKitArchive($files, maxBytes: 10)->write(new ShownPressKit(Kits::full(), []), $this->path);
            self::fail('The archive was written.');
        } catch (ArchiveFailed $archiveFailed) {
            self::assertSame('The files of the press kit "lantern" exceed the 10 bytes an archive may hold.', $archiveFailed->getMessage());
        }

        self::assertFileDoesNotExist($this->path);
        self::assertSame([], $files->asked, 'The known sizes are enough.');
    }

    public function testAFileOfUnknownSizeCountsForNothingUntilItIsRead(): void
    {
        $kit = new PressKit('k', 'n', true, logos: [new Logo(Kits::LOGO, LogoVariant::Light), new Logo(Kits::DARK_LOGO, LogoVariant::Dark)]);
        $archive = static fn (int $bytes): PressKitArchive => new PressKitArchive(new MemoryKitFiles([], [Kits::LOGO => new KitMedium($bytes)]), maxBytes: 10);

        $archive(10)->write(new ShownPressKit($kit, []), $this->path);
        self::assertSame(['press-kit.md'], array_keys($this->entries()));

        $this->expectException(ArchiveFailed::class);

        $archive(11)->write(new ShownPressKit($kit, []), $this->path);
    }

    public function testFilesServedHeavierThanTheirKnownSizeAreRefused(): void
    {
        $files = new MemoryKitFiles(
            [Kits::LOGO => new KitFile('a.png', 'image/png', '12345'), Kits::DARK_LOGO => new KitFile('b.png', 'image/png', '678901')],
            [Kits::LOGO => new KitMedium(5), Kits::DARK_LOGO => new KitMedium(5)],
        );
        $kit = new PressKit('k', 'n', true, logos: [new Logo(Kits::LOGO, LogoVariant::Light), new Logo(Kits::DARK_LOGO, LogoVariant::Dark)]);
        $temporary = self::temporaryFiles();

        try {
            new PressKitArchive($files, maxBytes: 10)->write(new ShownPressKit($kit, []), $this->path);
            self::fail('The archive was written.');
        } catch (ArchiveFailed $archiveFailed) {
            self::assertSame('The files of the press kit "k" exceed the 10 bytes an archive may hold.', $archiveFailed->getMessage());
        }

        self::assertFileDoesNotExist($this->path);
        self::assertSame([Kits::LOGO, Kits::DARK_LOGO], $files->asked);
        self::assertNoTemporaryFileSince($temporary);
    }

    public function testTheDefaultSizeAllowedIsAHundredMebibytes(): void
    {
        self::assertSame(100 * 1024 * 1024, PressKitArchive::DEFAULT_MAX_BYTES);
    }

    public function testAnArchiveThatCannotBeOpenedIsRefused(): void
    {
        $this->expectExceptionObject(ArchiveFailed::unwritable(sys_get_temp_dir()));

        new PressKitArchive(new MemoryKitFiles())->write(new ShownPressKit(Kits::bare(), []), sys_get_temp_dir());
    }

    public function testAnArchiveThatCannotBeClosedIsRefused(): void
    {
        $path = sys_get_temp_dir().'/phil-press-kit-missing-'.bin2hex(random_bytes(4)).'/kit.zip';

        $this->expectExceptionObject(ArchiveFailed::unwritable($path));

        new PressKitArchive(new MemoryKitFiles())->write(new ShownPressKit(Kits::bare(), []), $path);
    }

    /**
     * @return array<string, string>
     */
    private function entries(): array
    {
        $zip = new ZipArchive();
        self::assertTrue($zip->open($this->path, ZipArchive::RDONLY));
        $entries = [];

        for ($index = 0; $index < $zip->count(); ++$index) {
            $name = (string) $zip->getNameIndex($index);
            $entries[$name] = (string) $zip->getFromIndex($index);
        }

        $zip->close();

        return $entries;
    }
}
