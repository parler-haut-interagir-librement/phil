<?php

declare(strict_types=1);

namespace Phil\WalletPasses\Apple;

use Phil\WalletPasses\Exception\PassRefused;

/**
 * The PNG images of a pass, by the name Apple gives them: `icon.png`, `icon@2x.png`, `logo@3x.png`. The icon is
 * required: a pass without one does not open.
 */
final readonly class Artwork
{
    public const int MAX_BYTES = 1_048_576;

    /** The only names an image may have: no path comes from outside. */
    private const string NAME = '/^(icon|logo|strip|background|thumbnail)(?:@[23]x)?\.png$/D';

    /**
     * @param array<string, string> $images
     */
    private function __construct(
        public array $images,
    ) {
    }

    /**
     * @param array<string, string> $images the bytes of each image, by its name
     *
     * @throws PassRefused when the icon is missing, or a name or an image is refused
     */
    public static function of(array $images): self
    {
        if (!isset($images['icon.png'])) {
            throw PassRefused::because('A pass has an icon, "icon.png".');
        }

        foreach ($images as $name => $bytes) {
            if (1 !== preg_match(self::NAME, $name)) {
                throw PassRefused::because('An image of a pass is an icon, a logo, a strip, a background or a thumbnail, in PNG, such as "logo@2x.png".');
            }

            if (\strlen($bytes) > self::MAX_BYTES) {
                throw PassRefused::because(\sprintf('The image "%s" is larger than %d bytes.', $name, self::MAX_BYTES));
            }

            $size = @getimagesizefromstring($bytes);

            if (false === $size || \IMAGETYPE_PNG !== $size[2]) {
                throw PassRefused::because(\sprintf('The image "%s" is not a PNG image.', $name));
            }
        }

        return new self($images);
    }

    /**
     * Each kind of image given, whatever its resolutions.
     *
     * @return list<string>
     */
    public function kinds(): array
    {
        return array_values(array_unique(array_map(static fn (string $name): string => explode('@', basename($name, '.png'))[0], array_keys($this->images))));
    }
}
