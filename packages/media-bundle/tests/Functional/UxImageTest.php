<?php

declare(strict_types=1);

namespace Phil\MediaBundle\Tests\Functional;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Ergebnis\PHPUnit\SlowTestDetector\Attribute\MaximumDuration;
use GdImage;
use Override;
use Phil\MediaBundle\Application\MediaLibrary;
use Phil\MediaBundle\PhilMediaBundle;
use Phil\MediaBundle\Tests\Functional\App\TestKernel;
use PHPUnit\Framework\Attributes\CoversClass;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use Symfony\UX\Image\UXImageBundle;
use Twig\Environment;

#[CoversClass(PhilMediaBundle::class)]
final class UxImageTest extends KernelTestCase
{
    #[Override]
    protected static function getKernelClass(): string
    {
        return TestKernel::class;
    }

    #[Override]
    protected function setUp(): void
    {
        if (!ContainerBuilder::willBeAvailable('symfony/event-dispatcher', EventDispatcher::class, ['symfony/dependency-injection'])
            || !class_exists(UXImageBundle::class)) {
            self::markTestSkipped('The event dispatcher and symfony/ux-image are installed for development only.');
        }

        self::bootKernel(['environment' => 'ux_image']);
        $entityManager = self::getContainer()->get('doctrine.orm.entity_manager');
        self::assertInstanceOf(EntityManagerInterface::class, $entityManager);

        foreach (new SchemaTool($entityManager)->getCreateSchemaSql($entityManager->getMetadataFactory()->getAllMetadata()) as $sql) {
            $entityManager->getConnection()->executeStatement($sql);
        }
    }

    /**
     * The 64 pixels of the format are its widest declared width: the 128 pixels the density 2 asks for get the same
     * file, so the candidate repeats.
     */
    #[MaximumDuration(3000)]
    public function testSymfonyUxImageRendersTheFormatsOfTheLibraryAtTheirSignedUrls(): void
    {
        $image = imagecreatetruecolor(200, 100);
        self::assertInstanceOf(GdImage::class, $image);
        ob_start();
        imagepng($image);
        $path = (string) tempnam(sys_get_temp_dir(), 'phil-media-');
        file_put_contents($path, (string) ob_get_clean());

        $library = self::getContainer()->get(MediaLibrary::class);
        self::assertInstanceOf(MediaLibrary::class, $library);
        $media = $library->upload($path, 'photo.png');
        $twig = self::getContainer()->get('twig');
        self::assertInstanceOf(Environment::class, $twig);

        $picture = $twig->createTemplate("{{ ux_picture(media_source(media, 'thumb'), 'A black rectangle', {preset: 'thumb'}) }}")->render(['media' => $media]);
        $id = preg_quote($media->id, '{');
        self::assertMatchesRegularExpression('{^<picture><source type="image/avif" srcset="/media/'.$id.'/1/thumb\.avif\?expires=\d+&amp;signature=[^"]+ 64w, /media/'.$id.'/1/thumb\.avif\?[^"]+ 128w" sizes="\(min-width: 64px\) 64px, 100vw" /><source type="image/webp" }', $picture);
        self::assertMatchesRegularExpression('{<img src="/media/'.$id.'/1/thumb\.jpeg\?[^"]+" alt="A black rectangle" srcset="[^"]+" sizes="[^"]+" loading="lazy" width="64" height="64" style="[^"]+" /></picture>$}', $picture);

        $url = html_entity_decode($twig->createTemplate("{{ ux_image_url(media_source(media, 'thumb'), {width: 20, format: 'webp'}) }}")->render(['media' => $media]));
        self::assertMatchesRegularExpression('{^/media/'.$id.'/1/thumb@32\.webp\?expires=\d+&signature=}', $url);

        $kernel = self::$kernel;
        self::assertInstanceOf(HttpKernelInterface::class, $kernel);
        $response = $kernel->handle(Request::create($url));
        self::assertSame([200, 'image/webp'], [$response->getStatusCode(), $response->headers->get('Content-Type')]);
        self::assertSame([32, 32], \array_slice((array) getimagesizefromstring((string) $response->getContent()), 0, 2));
    }
}
