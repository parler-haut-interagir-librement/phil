<?php

declare(strict_types=1);

namespace Phil\MediaBundle\Application\Xmp;

/**
 * The metadata of a GIF image: its comment extensions and its application extensions — XMP among them —, all but the
 * one that loops an animation (`NETSCAPE2.0`, `ANIMEXTS1.0`).
 *
 * @internal
 */
final class GifMetadata
{
    /** The application extensions kept: they say how many times an animation plays. */
    private const array LOOPS = ['NETSCAPE2.0', 'ANIMEXTS1.0'];

    /**
     * The image with its comments and application extensions dropped, but the loop of an animation, and whatever follows
     * its trailer cut off. `null` when it is not a GIF image the reader follows to its trailer.
     */
    public static function strip(string $image): ?string
    {
        if (!str_starts_with($image, 'GIF87a') && !str_starts_with($image, 'GIF89a')) {
            return null;
        }

        $flags = Bytes::bigEndian($image, 10, 1);
        $offset = 13 + self::table($flags);
        $kept = substr($image, 0, $offset);
        $length = \strlen($image);

        while ($offset < $length) {
            $introducer = \ord($image[$offset]);
            $dropped = false;

            if (0x3B === $introducer) {
                return $kept."\x3B";
            }

            if (0x2C === $introducer) {
                // An image: its descriptor, its local colour table, the minimum code size, then its data blocks.
                $start = $offset;
                $offset = self::blocks($image, $offset + 10 + self::table(Bytes::bigEndian($image, $offset + 9, 1)) + 1);
            } elseif (0x21 === $introducer) {
                $start = $offset;
                $label = Bytes::bigEndian($image, $offset + 1, 1);
                $application = 0xFF === $label ? substr($image, $offset + 3, 11) : null;
                $offset = self::blocks($image, $offset + 2);
                $dropped = 0xFE === $label || (null !== $application && !\in_array($application, self::LOOPS, true));
            } else {
                return null;
            }

            if (null === $offset) {
                return null;
            }

            $kept .= $dropped ? '' : substr($image, $start, $offset - $start);
        }

        return null;
    }

    /**
     * The length of the colour table a packed field announces.
     */
    private static function table(int $flags): int
    {
        return 0 === ($flags & 0x80) ? 0 : 3 * (2 << ($flags & 0x07));
    }

    /**
     * The offset after a chain of data blocks and its terminator; `null` when the chain runs past the file.
     */
    private static function blocks(string $image, int $offset): ?int
    {
        $length = \strlen($image);

        while ($offset < $length) {
            $size = \ord($image[$offset]);
            $offset += 1 + $size;

            if (0 === $size) {
                return $offset;
            }
        }

        return null;
    }
}
