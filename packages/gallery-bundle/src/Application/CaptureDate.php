<?php

declare(strict_types=1);

namespace Phil\GalleryBundle\Application;

use DateTimeImmutable;
use DateTimeZone;

/**
 * The instant a photo was taken, from the EXIF of its original file: `DateTimeOriginal`, in the offset of
 * `OffsetTimeOriginal` (EXIF 2.31) when the camera wrote one, else in the time zone given. Read it before the file is
 * published: phil/media-bundle serves images stripped of their EXIF.
 *
 * Needs `ext-exif`; without it, or for a file without that date, there is none.
 */
final class CaptureDate
{
    private const string EXIF_DATE = 'Y:m:d H:i:s';

    private const string EXIF_OFFSET = '/^[+-]\d{2}:\d{2}$/D';

    private function __construct()
    {
    }

    /**
     * @param resource|string $file a path or an open stream of a JPEG or TIFF image
     */
    public static function of(mixed $file, DateTimeZone $timezone): ?DateTimeImmutable
    {
        if (!\function_exists('exif_read_data')) {
            return null;
        }

        set_error_handler(static fn (): bool => true);

        try {
            $exif = exif_read_data($file, 'EXIF', true);
        } finally {
            restore_error_handler();
        }

        $section = \is_array($exif) ? $exif['EXIF'] ?? null : null;
        $section = \is_array($section) ? $section : [];

        return self::fromExif($section['DateTimeOriginal'] ?? null, $section['OffsetTimeOriginal'] ?? null, $timezone);
    }

    /**
     * The instant of an EXIF date, `YYYY:MM:DD HH:MM:SS`, and its offset, `+HH:MM`; a date a camera left blank or
     * zeroed is none. Without an offset, a time the clock shows twice, when it goes back, is the first of the two.
     */
    public static function fromExif(mixed $date, mixed $offset, DateTimeZone $timezone): ?DateTimeImmutable
    {
        if (!\is_string($date)) {
            return null;
        }

        $date = trim($date);
        $zone = \is_string($offset) && 1 === preg_match(self::EXIF_OFFSET, trim($offset)) ? new DateTimeZone(trim($offset)) : $timezone;
        $at = DateTimeImmutable::createFromFormat(self::EXIF_DATE, $date, $zone);

        // A date out of range, such as the zeroed one, rolls over and no longer reads the same.
        return false === $at || $at->format(self::EXIF_DATE) !== $date ? null : self::firstPass($at)->setTimezone(new DateTimeZone('UTC'));
    }

    /**
     * The first of the two moments a repeated hour names; any other moment as it is. PHP gives the first in some time
     * zones and the second in others.
     */
    private static function firstPass(DateTimeImmutable $moment): DateTimeImmutable
    {
        $zone = $moment->getTimezone();

        // An offset such as +02:00 has no location, and getTransitions() would return false.
        if (false === $zone->getLocation()) {
            return $moment;
        }

        $wall = $moment->getTimestamp() + $moment->getOffset();
        $first = $moment;

        // A day and a half on each side covers every offset.
        foreach ($zone->getTransitions($wall - 129_600, $wall + 129_600) as $change) {
            $time = $wall - $change['offset'];
            // Not setTimestamp(), which falls back on the second moment in Dublin.
            $read = new DateTimeImmutable('@'.$time)->setTimezone($zone);

            if ($time < $first->getTimestamp() && $read->getOffset() === $change['offset']) {
                $first = $read;
            }
        }

        return $first;
    }
}
