<?php

declare(strict_types=1);

namespace Phil\GalleryBundle\Tests\Unit\Application;

use DateTimeZone;
use GdImage;
use Phil\GalleryBundle\Application\CaptureDate;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use ValueError;

#[CoversClass(CaptureDate::class)]
final class CaptureDateTest extends TestCase
{
    public function testTheDateInTheOffsetOfTheCamera(): void
    {
        self::assertSame('2026-07-01T12:30:00+00:00', CaptureDate::fromExif('2026:07:01 08:30:00', '-04:00', new DateTimeZone('Asia/Tokyo'))?->format(\DATE_ATOM));
        self::assertSame('2026-07-01T03:00:00+00:00', CaptureDate::fromExif(' 2026:07:01 08:45:00 ', ' +05:45 ', new DateTimeZone('UTC'))?->format(\DATE_ATOM));
    }

    public function testTheDateInTheTimeZoneGivenWithoutAnOffset(): void
    {
        self::assertSame('2026-07-01T12:30:00+00:00', CaptureDate::fromExif('2026:07:01 08:30:00', null, new DateTimeZone('America/Toronto'))?->format(\DATE_ATOM));
        self::assertSame('2026-07-01T12:30:00+00:00', CaptureDate::fromExif('2026:07:01 08:30:00', 'local', new DateTimeZone('America/Toronto'))?->format(\DATE_ATOM));
        self::assertSame('2026-07-01T12:30:00+00:00', CaptureDate::fromExif('2026:07:01 08:30:00', '+04:00x', new DateTimeZone('America/Toronto'))?->format(\DATE_ATOM));
        self::assertSame('2026-01-31T23:59:59+00:00', CaptureDate::fromExif('2026:01:31 23:59:59', 4, new DateTimeZone('UTC'))?->format(\DATE_ATOM));
    }

    #[TestWith(['2026:10:25 02:30:00', 'Europe/Paris', '2026-10-25T00:30:00+00:00'])]
    #[TestWith(['2026:10:25 01:30:00', 'Europe/London', '2026-10-25T00:30:00+00:00'])]
    #[TestWith(['2026:10:25 01:30:00', 'Europe/Dublin', '2026-10-25T00:30:00+00:00'])]
    #[TestWith(['2027:04:04 01:45:00', 'Australia/Lord_Howe', '2027-04-03T14:45:00+00:00'])]
    #[TestWith(['2026:11:01 01:30:00', 'America/Toronto', '2026-11-01T05:30:00+00:00'])]
    public function testATimeTheClockShowsTwiceIsTheFirstOfTheTwo(string $date, string $timezone, string $instant): void
    {
        self::assertSame($instant, CaptureDate::fromExif($date, null, new DateTimeZone($timezone))?->format(\DATE_ATOM));
    }

    #[TestWith(['2026:10:25 01:59:59', '2026-10-24T23:59:59+00:00'])]
    #[TestWith(['2026:10:25 03:00:00', '2026-10-25T02:00:00+00:00'])]
    public function testATimeBesideTheRepeatedHourIsReadAsItIs(string $date, string $instant): void
    {
        self::assertSame($instant, CaptureDate::fromExif($date, null, new DateTimeZone('Europe/Paris'))?->format(\DATE_ATOM));
    }

    public function testTheOffsetOfTheCameraTellsTheTwoApart(): void
    {
        self::assertSame('2026-10-25T01:30:00+00:00', CaptureDate::fromExif('2026:10:25 02:30:00', '+01:00', new DateTimeZone('Europe/Paris'))?->format(\DATE_ATOM));
    }

    /**
     * @return iterable<string, array{mixed}>
     */
    public static function notDates(): iterable
    {
        yield 'none' => [null];
        yield 'zeroed by the camera' => ['0000:00:00 00:00:00'];
        yield 'blank' => ['                   '];
        yield 'with dashes' => ['2026-07-01 08:30:00'];
        yield 'a day that is not' => ['2026:02:30 08:30:00'];
        yield 'a month that is not' => ['2026:13:01 08:30:00'];
        yield 'an hour that is not' => ['2026:07:01 24:00:00'];
        yield 'a minute that is not' => ['2026:07:01 08:60:00'];
        yield 'a second that is not' => ['2026:07:01 08:30:60'];
        yield 'a prefix' => ['x2026:07:01 08:30:00'];
        yield 'a suffix' => ['2026:07:01 08:30:00x'];
        yield 'not a string' => [20260701];
    }

    #[DataProvider('notDates')]
    public function testNoDate(mixed $date): void
    {
        self::assertNull(CaptureDate::fromExif($date, '+00:00', new DateTimeZone('UTC')));
    }

    #[RequiresPhpExtension('exif')]
    public function testTheDateOfAFile(): void
    {
        $file = $this->jpeg([0x9003 => '2026:07:01 08:30:00', 0x9011 => '-04:00']);

        self::assertSame('2026-07-01T12:30:00+00:00', CaptureDate::of($file, new DateTimeZone('UTC'))?->format(\DATE_ATOM));

        $stream = fopen($file, 'r');
        self::assertIsResource($stream);

        self::assertSame('2026-07-01T12:30:00+00:00', CaptureDate::of($stream, new DateTimeZone('UTC'))?->format(\DATE_ATOM));
    }

    #[RequiresPhpExtension('exif')]
    public function testTheDateOfAFileWithoutAnOffset(): void
    {
        self::assertSame('2026-07-01T08:30:00+00:00', CaptureDate::of($this->jpeg([0x9003 => '2026:07:01 08:30:00']), new DateTimeZone('UTC'))?->format(\DATE_ATOM));
    }

    #[RequiresPhpExtension('exif')]
    public function testAFileWithoutADate(): void
    {
        self::assertNull(CaptureDate::of($this->jpeg([0x9011 => '-04:00']), new DateTimeZone('UTC')));
    }

    #[RequiresPhpExtension('exif')]
    public function testAFileThatIsNoImageWarnsNoOne(): void
    {
        $file = tempnam(sys_get_temp_dir(), 'gallery');
        self::assertIsString($file);
        file_put_contents($file, 'not an image');
        $warnings = [];
        set_error_handler(static function (int $level, string $message) use (&$warnings): bool {
            $warnings[] = $message;

            return true;
        });

        error_clear_last();

        try {
            self::assertNull(CaptureDate::of($file, new DateTimeZone('UTC')));
            // PHP keeps the last error only when no handler has taken it.
            self::assertNull(error_get_last());
            trigger_error('after', \E_USER_NOTICE);
        } finally {
            restore_error_handler();
            unlink($file);
        }

        self::assertSame(['after'], $warnings);
    }

    #[RequiresPhpExtension('exif')]
    public function testTheErrorHandlerIsGivenBackWhenTheReadFails(): void
    {
        $before = set_error_handler(null);
        restore_error_handler();

        try {
            CaptureDate::of("photo\0.jpg", new DateTimeZone('UTC'));
            self::fail('A path holds no null byte.');
        } catch (ValueError) {
        }

        $after = set_error_handler(null);
        restore_error_handler();
        self::assertSame($before, $after);
    }

    public function testADateBetweenSpaces(): void
    {
        self::assertSame('2026-07-01T08:30:00+00:00', CaptureDate::fromExif(' 2026:07:01 08:30:00 ', null, new DateTimeZone('UTC'))?->format(\DATE_ATOM));
    }

    /**
     * A JPEG image of 2 by 2 pixels whose EXIF holds these text tags of the Exif IFD.
     *
     * @param array<int, string> $tags
     */
    private function jpeg(array $tags): string
    {
        $exifIfd = 8 + 2 + 12 + 4;
        $data = $exifIfd + 2 + 12 * \count($tags) + 4;
        $entries = '';
        $values = '';

        foreach ($tags as $tag => $value) {
            $value .= "\0";
            $entries .= pack('vvVV', $tag, 2, \strlen($value), $data + \strlen($values));
            $values .= $value;
        }

        $tiff = "II*\0".pack('V', 8).pack('v', 1).pack('vvVV', 0x8769, 4, 1, $exifIfd).pack('V', 0).pack('v', \count($tags)).$entries.pack('V', 0).$values;
        $app1 = "Exif\0\0".$tiff;
        $image = imagecreatetruecolor(2, 2);
        self::assertInstanceOf(GdImage::class, $image);
        ob_start();
        imagejpeg($image);
        $jpeg = (string) ob_get_clean();
        $file = tempnam(sys_get_temp_dir(), 'gallery');
        self::assertIsString($file);
        file_put_contents($file, "\xFF\xD8\xFF\xE1".pack('n', \strlen($app1) + 2).$app1.substr($jpeg, 2));
        register_shutdown_function(static fn (): bool => !is_file($file) || unlink($file));

        return $file;
    }
}
