<?php

declare(strict_types=1);

namespace Phil\MediaBundle\Infrastructure\Image;

use GdImage;
use Override;
use Phil\MediaBundle\Application\ImageFormat;
use Phil\MediaBundle\Application\ImageProcessor;
use Phil\MediaBundle\Application\Transform\Geometry;
use Phil\MediaBundle\Application\Transform\Step;
use Phil\MediaBundle\Application\Xmp\ImageOrientation;
use Phil\MediaBundle\Domain\Exception\InvalidMedia;
use Phil\MediaBundle\Domain\Media\Orientation;

/**
 * Renders images with GD through the transformations of a format, transparency kept, as WebP, AVIF, JPEG or PNG;
 * the quality of the format is that of the three lossy types. With a `BinaryEncoder` for WebP or AVIF, GD draws a
 * lossless PNG that the encoder compresses. The picture is rendered upright, as its file declares it (`Orientation`).
 *
 * An image larger than the pixel limit is refused before GD decodes it: a few hundred kilobytes of PNG can hold an
 * image whose decoding takes gigabytes. So is a format whose steps would draw a canvas larger than the limit.
 */
final readonly class GdImageProcessor implements ImageProcessor
{
    public const int MAX_PIXELS = 25_000_000;

    /**
     * @param int<1, max>                   $maxPixels the largest width times height decoded
     * @param array<string, ?BinaryEncoder> $encoders  by file type, `webp` or `avif`; `null`, GD
     */
    public function __construct(
        private int $maxPixels = self::MAX_PIXELS,
        private array $encoders = [],
    ) {
    }

    #[Override]
    public function render(string $image, ImageFormat $format, array $focalPoint, string $type): string
    {
        if (!\in_array($type, ['webp', 'avif', 'jpeg', 'png'], true)) {
            throw InvalidMedia::because(\sprintf('An image is rendered as webp, avif, jpeg or png; not as "%s".', $type));
        }

        $size = @getimagesizefromstring($image);

        if (false === $size || $size[0] < 1 || $size[1] < 1) {
            throw InvalidMedia::because('The file cannot be read as an image.');
        }

        if ($size[0] * $size[1] > $this->maxPixels) {
            throw InvalidMedia::because(\sprintf('An image of %d × %d pixels is larger than the %d pixels rendered at most.', $size[0], $size[1], $this->maxPixels));
        }

        // Every canvas is checked against the limit before the image is decoded.
        $orientation = ImageOrientation::read($image);
        [$width, $height] = $orientation->size($size[0], $size[1]);
        $steps = $format->steps(Geometry::of($width, $height, $focalPoint[0], $focalPoint[1]), $this->maxPixels);
        $source = @imagecreatefromstring($image);

        if (!$source instanceof GdImage) {
            throw InvalidMedia::because('The file cannot be read as an image.');
        }

        foreach ($steps as [$step, $picture]) {
            // Turned once drawn, at the size of the first step: a second canvas of the size of a photo may not fit in memory.
            $source = $this->turn($this->draw($source, $step, $picture, $orientation), $orientation);
            $orientation = Orientation::Upright;
        }

        $source = $this->turn($source, $orientation);
        // An image no transformation redraws is encoded as decoded, transparency included.
        imagesavealpha($source, true);

        $encoder = $this->encoders[$type] ?? null;

        if (null !== $encoder) {
            return $encoder->encode($this->encoded($source, 'png', $format->quality), $format->quality);
        }

        return $this->encoded($source, $type, $format->quality);
    }

    /**
     * The step drawn as the file is oriented, still to be turned upright.
     */
    private function draw(GdImage $source, Step $step, Geometry $picture, Orientation $orientation): GdImage
    {
        [$width, $height] = $orientation->size($step->canvasWidth, $step->canvasHeight);
        [$targetLeft, $targetTop, $targetWidth, $targetHeight] = $orientation->storedArea($step->targetLeft, $step->targetTop, $step->targetWidth, $step->targetHeight, $step->canvasWidth, $step->canvasHeight);
        [$sourceLeft, $sourceTop, $sourceWidth, $sourceHeight] = $orientation->storedArea($step->sourceLeft, $step->sourceTop, $step->sourceWidth, $step->sourceHeight, $picture->width, $picture->height);
        $target = $this->canvas($width, $height);
        // A true-colour pixel is 0xAARRGGBB, its alpha from 0, opaque, to 127, transparent.
        imagefilledrectangle($target, 0, 0, $width - 1, $height - 1, $step->background ?? 0x7F000000);
        imagecopyresampled($target, $source, $targetLeft, $targetTop, $sourceLeft, $sourceTop, $targetWidth, $targetHeight, $sourceWidth, $sourceHeight);

        return $target;
    }

    private function turn(GdImage $image, Orientation $orientation): GdImage
    {
        if ($orientation->mirrors()) {
            imageflip($image, \IMG_FLIP_HORIZONTAL);
        }

        // GD turns counter-clockwise.
        $turned = 0 === $orientation->degrees() ? $image : imagerotate($image, 360 - $orientation->degrees(), 0);

        if (!$turned instanceof GdImage) {
            throw InvalidMedia::because('There is not enough memory to render this image.');
        }

        return $turned;
    }

    private function encoded(GdImage $image, string $type, int $quality): string
    {
        ob_start();

        match ($type) {
            'webp' => imagewebp($image, null, $quality),
            'avif' => imageavif($image, null, $quality),
            'jpeg' => imagejpeg($image, null, $quality),
            default => imagepng($image),
        };

        return (string) ob_get_clean();
    }

    /**
     * @param int<1, max> $width
     * @param int<1, max> $height
     */
    private function canvas(int $width, int $height): GdImage
    {
        $canvas = imagecreatetruecolor($width, $height);

        if (!$canvas instanceof GdImage) {
            throw InvalidMedia::because('There is not enough memory to render this image.');
        }

        // The original's pixels are copied as they are, transparency included.
        imagealphablending($canvas, false);

        return $canvas;
    }
}
