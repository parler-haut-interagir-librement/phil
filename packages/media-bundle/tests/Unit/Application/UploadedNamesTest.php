<?php

declare(strict_types=1);

namespace Phil\MediaBundle\Tests\Unit\Application;

use DateTimeImmutable;
use Phil\MediaBundle\Application\MediaLibrary;
use Phil\MediaBundle\Domain\Model\Media;
use Phil\MediaBundle\Domain\ValueObject\FileInfo;
use Phil\MediaBundle\Infrastructure\Doctrine\DoctrineMediaRepository;
use Phil\MediaBundle\Infrastructure\Image\GdImageProcessor;
use Phil\MediaBundle\Infrastructure\Storage\FilesystemStorage;
use Phil\MediaBundle\Tests\Unit\Fixtures\Database;
use Phil\MediaBundle\Tests\Unit\Fixtures\Images;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

/**
 * Non-regression of GHSA-cvr9-v475-4f6g and GHSA-f535-mffv-3hgr of EasyAdmin, on the library's own upload path: the
 * name a file is stored under comes from the type found in its bytes, never from the name it was sent under, so a
 * storage served by a web server never holds a script or a page.
 */
#[CoversClass(MediaLibrary::class)]
#[CoversClass(Media::class)]
#[CoversClass(FileInfo::class)]
final class UploadedNamesTest extends TestCase
{
    /** Extensions a web server runs, or a browser opens as a page or a script. */
    private const string DANGEROUS = '/\.(php\d*|phtml|phar|pht|inc|html?|xhtml|shtml|svgz?|xml|xsl|js|mjs|cgi|pl|py|sh|asp|aspx|jsp|htaccess)(\.|$)/i';

    /**
     * @return iterable<string, array{string, string, string}>
     */
    public static function sentNames(): iterable
    {
        yield 'a JPEG with a script before its extension' => ['photo.php.jpg', Images::jpeg(4, 4), 'photo.jpg'];
        yield 'a script under an image name' => ['photo.php.jpg', '<?php echo 1;', 'photo.bin'];
        yield 'a page' => ['x.html', '<!DOCTYPE html><html><body>x</body></html>', 'x.bin'];
        yield 'a page under an image name' => ['x.png', '<html><script>alert(1)</script></html>', 'x.bin'];
        yield 'a PHP template' => ['x.phtml', '<?php echo 1;', 'x.bin'];
        yield 'an SVG image' => ['x.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>', 'x.bin'];
        yield 'an upper case extension' => ['x.PHP', 'plain text', 'x.txt'];
        yield 'a trailing dot' => ['x.php.', 'plain text', 'x.txt'];
        yield 'a trailing space' => ['x.php ', 'plain text', 'x.txt'];
        yield 'an encoded null byte' => ['shell.php%00.png', Images::png(4, 4), 'shell.png'];
        yield 'a numbered PHP extension' => ['x.pHp5', Images::gif(4, 4), 'x.gif'];
        yield 'a server configuration' => ['.htaccess', 'AddType application/x-httpd-php .png', 'htaccess.txt'];
        yield 'a shell script' => ['run.sh', "#!/bin/sh\necho", 'run.bin'];
        yield 'an XML document' => ['feed.xml', '<?xml version="1.0"?><a/>', 'feed.bin'];
        yield 'a PDF' => ['rapport.pdf', '%PDF-1.4', 'rapport.pdf'];
        yield 'a name of dots' => ['...', 'plain text', 'file.txt'];
    }

    public function testOnlyTypesNoBrowserOpensAsAPageKeepAnExtensionOfTheirOwn(): void
    {
        $expected = [
            'image/jpeg' => 'jpg', 'image/png' => 'png', 'image/gif' => 'gif', 'image/webp' => 'webp', 'image/avif' => 'avif',
            'image/bmp' => 'bmp', 'image/tiff' => 'tif', 'image/heic' => 'heic', 'application/pdf' => 'pdf', 'text/plain' => 'txt',
            'text/csv' => 'csv', 'application/json' => 'json', 'application/zip' => 'zip', 'application/msword' => 'doc',
            'application/vnd.ms-excel' => 'xls',
            'application/vnd.openxmlformats-officedocument.wordprocessingml.document' => 'docx',
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' => 'xlsx',
            'application/vnd.openxmlformats-officedocument.presentationml.presentation' => 'pptx',
            'application/vnd.oasis.opendocument.text' => 'odt', 'application/vnd.oasis.opendocument.spreadsheet' => 'ods',
            'application/vnd.oasis.opendocument.presentation' => 'odp', 'application/vnd.ms-powerpoint' => 'ppt',
            'application/vnd.oasis.opendocument.graphics' => 'odg', 'application/rtf' => 'rtf', 'text/rtf' => 'rtf',
            'application/epub+zip' => 'epub', 'text/calendar' => 'ics', 'audio/mpeg' => 'mp3', 'audio/ogg' => 'ogg',
            'audio/x-wav' => 'wav', 'audio/wav' => 'wav', 'audio/flac' => 'flac', 'audio/x-flac' => 'flac', 'audio/aac' => 'aac',
            'audio/mp4' => 'm4a', 'audio/x-m4a' => 'm4a', 'audio/webm' => 'weba', 'audio/x-aiff' => 'aif', 'audio/midi' => 'mid',
            'video/mp4' => 'mp4', 'video/webm' => 'webm', 'video/quicktime' => 'mov', 'video/x-m4v' => 'm4v',
            'video/x-msvideo' => 'avi', 'video/x-matroska' => 'mkv', 'video/mpeg' => 'mpg', 'video/ogg' => 'ogv', 'video/3gpp' => '3gp',
            'application/gzip' => 'gz', 'application/x-gzip' => 'gz', 'application/x-tar' => 'tar', 'application/x-bzip2' => 'bz2',
            'application/x-xz' => 'xz', 'application/zstd' => 'zst', 'application/x-7z-compressed' => '7z',
            'application/vnd.rar' => 'rar', 'application/x-rar' => 'rar',
            'application/java-archive' => 'bin', 'application/vnd.ms-word.document.macroenabled.12' => 'bin',
            'application/vnd.ms-excel.sheet.macroenabled.12' => 'bin', 'application/x-msdownload' => 'bin',
            'application/x-sh' => 'bin', 'application/x-executable' => 'bin', 'image/x-icon' => 'bin',
            'text/html' => 'bin', 'application/xhtml+xml' => 'bin', 'image/svg+xml' => 'bin', 'text/xml' => 'bin', 'text/x-php' => 'bin',
            'application/x-httpd-php' => 'bin', 'text/javascript' => 'bin', 'application/octet-stream' => 'bin',
        ];

        foreach ($expected as $type => $extension) {
            self::assertSame('a.'.$extension, FileInfo::of('a.php.html', $type, 1)->storedFilename(), $type);
        }

        self::assertSame(array_filter($expected, static fn (string $extension): bool => 'bin' !== $extension), FileInfo::STORED_EXTENSIONS);
    }

    #[DataProvider('sentNames')]
    public function testAnUploadIsStoredUnderTheNameOfItsDetectedType(string $sent, string $contents, string $stored): void
    {
        $directory = Images::directory();
        $library = new MediaLibrary(new DoctrineMediaRepository(Database::entityManager()), new FilesystemStorage($directory), new GdImageProcessor(), new MockClock(new DateTimeImmutable('2026-12-15 12:00 UTC')));

        $media = $library->upload(Images::file($contents), $sent);

        self::assertSame(['originals/'.$media->id.'/1/'.$stored, trim($sent)], [$media->storageKey(), $media->file()->filename]);
        self::assertSame([$stored], array_values(array_diff((array) scandir($directory.'/originals/'.$media->id.'/1'), ['.', '..'])));
        self::assertDoesNotMatchRegularExpression(self::DANGEROUS, $stored);

        $library->replace($media, Images::file($contents), 'again.'.$sent);

        self::assertSame('originals/'.$media->id.'/2/again.'.substr($stored, (int) strrpos($stored, '.') + 1), $media->storageKey());
        self::assertDoesNotMatchRegularExpression(self::DANGEROUS, $media->storageKey());
    }
}
