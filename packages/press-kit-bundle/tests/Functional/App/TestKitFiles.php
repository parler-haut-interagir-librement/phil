<?php

declare(strict_types=1);

namespace Phil\PressKitBundle\Tests\Functional\App;

use Override;
use Phil\PressKitBundle\Application\Contract\KitFiles;
use Phil\PressKitBundle\Application\KitFile;
use Phil\PressKitBundle\Application\KitMedium;

/**
 * The files of the media of the tests: a logo in SVG, a photo in PNG, and a portrait too heavy for the archive.
 */
final class TestKitFiles implements KitFiles
{
    public const string LOGO = '0193a5b2-7c1d-7e8f-9a0b-1c2d3e4f5a01';

    public const string PHOTO = '0193a5b2-7c1d-7e8f-9a0b-1c2d3e4f5a03';

    public const string HEAVY = '0193a5b2-7c1d-7e8f-9a0b-1c2d3e4f5a09';

    #[Override]
    public function file(string $medium): ?KitFile
    {
        return match ($medium) {
            self::LOGO => new KitFile('logo light.svg', 'image/svg+xml', '<svg xmlns="http://www.w3.org/2000/svg"/>'),
            self::PHOTO => new KitFile('night.png', 'image/png', 'PNG'),
            self::HEAVY => new KitFile('heavy.png', 'image/png', str_repeat('x', 100)),
            default => null,
        };
    }

    #[Override]
    public function describe(string $medium): ?KitMedium
    {
        return match ($medium) {
            self::LOGO => new KitMedium(42, license: KitMedium::ALL_RIGHTS_RESERVED),
            self::PHOTO => new KitMedium(3, 'Photo: Ada <X>', 'CC-BY-4.0'),
            self::HEAVY => new KitMedium(100),
            default => null,
        };
    }
}
