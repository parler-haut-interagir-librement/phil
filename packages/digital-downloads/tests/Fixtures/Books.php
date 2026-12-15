<?php

declare(strict_types=1);

namespace Phil\DigitalDownloads\Tests\Fixtures;

use Phil\DigitalDownloads\File;
use Phil\DigitalDownloads\Format;
use Phil\DigitalDownloads\Product;

/**
 * The products of the tests: a book in PDF and EPUB, with a map, an album, and a free sample chapter.
 */
final class Books
{
    private function __construct()
    {
    }

    public static function pdf(string $key = 'books/guide-1.pdf'): Format
    {
        return new Format('pdf', $key, Format::PDF, 'guide.pdf', 1200);
    }

    public static function epub(): Format
    {
        return new Format('epub', 'books/guide-1.epub', 'application/epub+zip', 'guide.epub', 900);
    }

    public static function guide(?bool $watermark = null): Product
    {
        return new Product('guide', [
            new File('book', 'The guide', '1.0', [self::pdf(), self::epub()]),
            new File('map', 'The map', '1', [new Format('png', 'books/map.png', 'image/png', 'map.png', 300)]),
        ], $watermark);
    }

    public static function sample(?bool $watermark = null): Product
    {
        return new Product('sample', [new File('chapter', 'The first chapter', '1', [new Format('pdf', 'books/sample.pdf', Format::PDF, 'sample.pdf', 400)])], $watermark, free: true);
    }

    public static function album(): Product
    {
        return new Product('album', [new File('tracks', 'The tracks', '1', [new Format('zip', 'music/album.zip', 'application/zip', 'album.zip', 9000)])]);
    }
}
