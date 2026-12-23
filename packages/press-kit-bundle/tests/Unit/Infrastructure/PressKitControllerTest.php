<?php

declare(strict_types=1);

namespace Phil\PressKitBundle\Tests\Unit\Infrastructure;

use Override;
use Phil\PressKitBundle\Application\Exception\ArchiveFailed;
use Phil\PressKitBundle\Application\KitFile;
use Phil\PressKitBundle\Application\PressKitArchive;
use Phil\PressKitBundle\Application\PressKits;
use Phil\PressKitBundle\Infrastructure\Http\PressKitController;
use Phil\PressKitBundle\Infrastructure\Memory\InMemoryPressKitStore;
use Phil\PressKitBundle\Tests\Unit\Fixture\Kits;
use Phil\PressKitBundle\Tests\Unit\Fixture\MemoryKitFiles;
use Phil\PressKitBundle\Tests\Unit\Fixture\TemporaryFiles;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Twig\Environment;
use Twig\Loader\ArrayLoader;
use ZipArchive;

#[CoversClass(PressKitController::class)]
final class PressKitControllerTest extends TestCase
{
    use TemporaryFiles;

    private PressKitController $controller;

    private PressKitController $default;

    #[Override]
    protected function setUp(): void
    {
        $files = new MemoryKitFiles([
            Kits::LOGO => new KitFile('logo light.svg', 'image/svg+xml', '<svg/>'),
            Kits::PHOTO => new KitFile('night.jpg', 'image/jpeg', 'JPEG'),
        ]);
        $kits = new PressKits(new InMemoryPressKitStore(Kits::full(), Kits::bare('draft', published: false)), new MockClock('2026-12-01 UTC'));
        $twig = new Environment(new ArrayLoader(['kit.html.twig' => '{{ press_kit.kit.name }}: {{ press_kit.releases|length }}', '@PhilPressKit/page.html.twig' => 'default']));

        $this->controller = new PressKitController($kits, new PressKitArchive($files), $files, $twig, 'kit.html.twig');
        $this->default = new PressKitController($kits, new PressKitArchive($files), $files, $twig);
    }

    public function testThePageRendersTheKitWithTheTemplateGiven(): void
    {
        $response = $this->controller->page('lantern');

        self::assertSame('Lantern: 1', $response->getContent());
        self::assertSame(200, $response->getStatusCode());
        self::assertSame('max-age=300, public', $response->headers->get('Cache-Control'));
        self::assertSame('default', $this->default->page('lantern')->getContent());
    }

    public function testAKitNotPublishedIsNotFound(): void
    {
        $this->expectExceptionObject(new NotFoundHttpException('No press kit "draft" is published.'));

        $this->controller->page('draft');
    }

    public function testTheArchiveIsDownloadedThenRemoved(): void
    {
        $response = $this->controller->archive('lantern');

        self::assertInstanceOf(BinaryFileResponse::class, $response);
        self::assertSame('application/zip', $response->headers->get('Content-Type'));
        self::assertSame('attachment; filename=lantern-press-kit.zip', $response->headers->get('Content-Disposition'));
        self::assertSame('max-age=300, public', $response->headers->get('Cache-Control'));
        $path = $response->getFile()->getPathname();
        self::assertStringStartsWith(realpath(sys_get_temp_dir()).'/phil-press-kit-', (string) realpath($path));

        $zip = new ZipArchive();
        self::assertTrue($zip->open($path));
        self::assertSame('<svg/>', $zip->getFromName('logos/01-light-logo-light.svg'));
        $zip->close();

        ob_start();
        $response->sendContent();
        ob_end_clean();
        self::assertFileDoesNotExist($path);
    }

    public function testTheArchiveOfAKitNotPublishedIsNotFound(): void
    {
        $this->expectException(NotFoundHttpException::class);

        $this->controller->archive('draft');
    }

    public function testAnImageIsServedInline(): void
    {
        $response = $this->controller->file('lantern', Kits::PHOTO);

        self::assertSame('JPEG', $response->getContent());
        self::assertSame('image/jpeg', $response->headers->get('Content-Type'));
        self::assertSame('inline; filename=night.jpg', $response->headers->get('Content-Disposition'));
        self::assertSame('nosniff', $response->headers->get('X-Content-Type-Options'));
        self::assertSame("default-src 'none'; style-src 'unsafe-inline'; sandbox", $response->headers->get('Content-Security-Policy'));
        self::assertSame('max-age=300, public', $response->headers->get('Cache-Control'));
    }

    public function testAnSvgIsDownloaded(): void
    {
        self::assertSame('attachment; filename=logo-light.svg', $this->controller->file('lantern', Kits::LOGO)->headers->get('Content-Disposition'));
    }

    public function testAMediumGoneIsNotFound(): void
    {
        $this->expectExceptionObject(new NotFoundHttpException('No published press kit shows this file.'));

        $this->controller->file('lantern', Kits::PORTRAIT);
    }

    public function testAMediumOfAKitNotPublishedIsNotFound(): void
    {
        $this->expectExceptionObject(new NotFoundHttpException('No published press kit shows this file.'));

        $this->controller->file('draft', Kits::LOGO);
    }

    public function testAnArchiveRefusedLeavesNoFile(): void
    {
        $files = new MemoryKitFiles([Kits::LOGO => new KitFile('a.png', 'image/png', '12345')]);
        $controller = new PressKitController(new PressKits(new InMemoryPressKitStore(Kits::full()), new MockClock()), new PressKitArchive($files, maxBytes: 1), $files, new Environment(new ArrayLoader()));
        $before = self::temporaryFiles();

        try {
            $controller->archive('lantern');
            self::fail('The archive was written.');
        } catch (ArchiveFailed) {
            self::assertNoTemporaryFileSince($before);
        }
    }
}
