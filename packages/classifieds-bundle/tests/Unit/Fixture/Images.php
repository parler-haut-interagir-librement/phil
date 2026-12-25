<?php

declare(strict_types=1);

namespace Phil\ClassifiedsBundle\Tests\Unit\Fixture;

use GdImage;
use RuntimeException;

/**
 * Black images of the size asked for.
 */
final class Images
{
    /**
     * @param positive-int $width
     * @param positive-int $height
     */
    public static function of(int $width, int $height): GdImage
    {
        $image = imagecreatetruecolor($width, $height);

        return $image instanceof GdImage ? $image : throw new RuntimeException('GD made no image.');
    }

    /**
     * @param positive-int $width
     * @param positive-int $height
     */
    public static function png(string $path, int $width, int $height): void
    {
        imagepng(self::of($width, $height), $path);
    }
}
