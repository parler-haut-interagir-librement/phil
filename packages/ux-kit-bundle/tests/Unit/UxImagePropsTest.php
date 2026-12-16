<?php

declare(strict_types=1);

namespace Phil\UxKitBundle\Tests\Unit;

use InvalidArgumentException;
use LogicException;
use Phil\UxKitBundle\Application\ImageOrigin;
use Phil\UxKitBundle\Infrastructure\Twig\ImageExtension;
use Phil\UxKitBundle\Infrastructure\UxImage\UxImageProps;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\UX\Image\ImageTransformation;
use Symfony\UX\Image\Provider\NullProvider;
use Symfony\UX\Image\Provider\ProviderInterface;
use Symfony\UX\Image\Renderer\ImageRenderer;
use Symfony\UX\Image\Renderer\LayoutResolver;

#[CoversClass(UxImageProps::class)]
#[CoversClass(ImageExtension::class)]
final class UxImagePropsTest extends TestCase
{
    public function testAPictureHasASourceOfEachTypeAndItsSize(): void
    {
        self::assertSame([
            'src' => '/img/hall.jpg?480x320.jpeg',
            'width' => 480,
            'height' => 320,
            'layout' => 'constrained',
            'srcset' => '/img/hall.jpg?480x320.jpeg 480w, /img/hall.jpg?640x427.jpeg 640w, /img/hall.jpg?960x640.jpeg 960w',
            'sizes' => '(min-width: 480px) 480px, 100vw',
            'sources' => [
                ['type' => 'image/avif', 'srcset' => '/img/hall.jpg?480x320.avif 480w, /img/hall.jpg?640x427.avif 640w, /img/hall.jpg?960x640.avif 960w'],
                ['type' => 'image/jpeg', 'srcset' => '/img/hall.jpg?480x320.jpeg 480w, /img/hall.jpg?640x427.jpeg 640w, /img/hall.jpg?960x640.jpeg 960w'],
            ],
            'fit' => 'cover',
        ], $this->props()->of('hall.jpg', ['width' => 480, 'height' => 320]));
    }

    public function testAPinnedTypeHasNoSourceAndTheMainImageItsPriority(): void
    {
        self::assertSame([
            'src' => '/img/hall.jpg?1280x400.avif',
            'width' => 1280,
            'height' => 400,
            'layout' => 'full-width',
            'srcset' => '/img/hall.jpg?640x200.avif 640w, /img/hall.jpg?1280x400.avif 1280w',
            'sizes' => '100vw',
            'fit' => 'contain',
            'priority' => true,
        ], $this->props()->of('hall.jpg', ['width' => 1280, 'height' => 400, 'layout' => 'full-width', 'format' => 'avif', 'fit' => 'contain', 'priority' => true, 'quality' => null]));

        self::assertArrayNotHasKey('priority', $this->props()->of('hall.jpg', ['width' => 480, 'height' => 320, 'priority' => false]));
    }

    public function testTheWidthsAndTheOperationsGoToTheEngine(): void
    {
        self::assertSame(
            '/img/hall.jpg?300x200.avif&blur=5 300w, /img/hall.jpg?600x400.avif&blur=5 600w',
            $this->props()->of('hall.jpg', ['width' => 300, 'height' => 200, 'format' => 'avif', 'breakpoints' => [600, 300], 'operations' => ['imgix' => ['blur' => 9, 'sharp' => true], 'ipx' => [], 'size' => ['blur' => 5]]])['srcset'] ?? null,
        );
    }

    public function testAFitThatIsNoneOfTheRecipeIsLeftToIt(): void
    {
        self::assertArrayNotHasKey('fit', $this->props()->of('hall.jpg', ['width' => 480, 'height' => 320, 'objectFit' => 'fill']));
    }

    public function testWithoutAProviderTheImageIsItsOwnSource(): void
    {
        $props = new UxImageProps(new ImageRenderer(new NullProvider(), new LayoutResolver()));

        self::assertSame(['src' => 'images/hall.jpg', 'width' => 480, 'height' => 320, 'layout' => 'fixed', 'fit' => 'cover'], $props->of('images/hall.jpg', ['width' => 480, 'height' => 320, 'layout' => 'fixed']));
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string}>
     */
    public static function unsized(): iterable
    {
        yield 'no height' => [['width' => 480], 'The image recipes reserve the space of "hall.jpg" before it loads: give its width and its height, or a preset that sets them.'];
        yield 'no width' => [['height' => 320, 'layout' => 'full-width'], 'The image recipes reserve the space of "hall.jpg" before it loads: give its width and its height, or a preset that sets them.'];
        yield 'an unknown option' => [['width' => 480, 'height' => 320, 'alt' => 'A hall'], 'Unknown image option "alt": expected one of "layout", "width", "height", "fit", "format", "quality", "priority", "objectFit", "breakpoints", "operations", "preset".'];
        yield 'a width in a string' => [['width' => '480', 'height' => 320], 'The image option "width" takes a value of type int, string given.'];
        yield 'a priority in a string' => [['width' => 480, 'height' => 320, 'priority' => 'yes'], 'The image option "priority" takes a value of type bool, string given.'];
        yield 'an unknown fit' => [['width' => 480, 'height' => 320, 'fit' => 'fill'], 'Invalid "fit" value "fill": expected one of "cover", "contain".'];
        yield 'an unknown layout' => [['width' => 480, 'height' => 320, 'layout' => 'fluid'], 'Invalid "layout" value "fluid": expected one of "fixed", "constrained", "full-width".'];
        yield 'widths keyed' => [['width' => 480, 'height' => 320, 'breakpoints' => [1 => 480]], 'The image option "breakpoints" is a list of widths in pixels.'];
        yield 'a width that is no number' => [['width' => 480, 'height' => 320, 'breakpoints' => [480, '960']], 'The image option "breakpoints" is a list of widths in pixels.'];
        yield 'operations of no provider' => [['width' => 480, 'height' => 320, 'operations' => [['blur' => 5]]], 'The image option "operations" maps each provider to the names and values of its operations.'];
        yield 'operations that are no map' => [['width' => 480, 'height' => 320, 'operations' => ['imgix' => 'blur']], 'The image option "operations" maps each provider to the names and values of its operations.'];
        yield 'an operation without a name' => [['width' => 480, 'height' => 320, 'operations' => ['imgix' => [5]]], 'The image option "operations" maps each provider to the names and values of its operations.'];
        yield 'an operation that is no scalar' => [['width' => 480, 'height' => 320, 'operations' => ['imgix' => ['blur' => [5]]]], 'The image option "operations" maps each provider to the names and values of its operations.'];
    }

    /**
     * @param array<string, mixed> $options
     */
    #[DataProvider('unsized')]
    public function testTheOptionsAreCheckedAndTheSpaceOfTheImageReserved(array $options, string $message): void
    {
        try {
            $this->props()->of('hall.jpg', $options);
            self::fail('The options were taken.');
        } catch (InvalidArgumentException $invalidArgumentException) {
            self::assertSame($message, $invalidArgumentException->getMessage());
        }
    }

    public function testTheTwigFunctionSaysWhenSymfonyUxImageIsMissing(): void
    {
        $extension = new ImageExtension(new ImageOrigin([], false), uxImage: $this->props());
        self::assertSame('/img/a.jpg?4x4.jpeg', $extension->uxImageProps('a.jpg', ['width' => 4, 'height' => 4, 'format' => 'jpeg'])['src']);

        $this->expectException(LogicException::class);
        $this->expectExceptionMessageIsOrContains('ux_image_props() reads the engine of Symfony UX Image: run "composer require symfony/ux-image" and register its bundle.');
        new ImageExtension(new ImageOrigin([], false))->uxImageProps('a.jpg');
    }

    private function props(): UxImageProps
    {
        $provider = new class implements ProviderInterface {
            public function getName(): string
            {
                return 'size';
            }

            public function generateUrl(ImageTransformation $transformation): string
            {
                $operations = [] === $transformation->operations ? '' : '&'.http_build_query($transformation->operations);

                return \sprintf('/img/%s?%sx%s.%s%s', $transformation->path, $transformation->width ?? '', $transformation->height ?? '', $transformation->format ?? '', $operations);
            }

            public function getSupportedOperations(): array
            {
                return ['blur'];
            }

            public function getSupportedFormats(): array
            {
                return ['avif', 'jpeg'];
            }

            public function supportsAutoFormat(): bool
            {
                return false;
            }
        };

        return new UxImageProps(new ImageRenderer($provider, new LayoutResolver([1280, 640]), ['avif', 'webp', 'jpeg']));
    }
}
