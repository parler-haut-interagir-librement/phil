<?php

declare(strict_types=1);

namespace Phil\ContentTransferBundle\Tests\Fixture;

use DateTimeImmutable;
use Phil\ContentTransfer\Exporter;
use Phil\ContentTransfer\Item;
use Phil\ContentTransfer\ItemRef;
use Phil\ContentTransfer\Origin;
use Phil\ContentTransfer\PackageJson;
use Symfony\Component\Clock\MockClock;

/**
 * The packages the tests receive: a page of `site-a.example` that links another page, an author and a page that
 * stays behind on the source site.
 */
final class Packages
{
    public const string EXPORTED_AT = '2026-06-01 10:00:00 UTC';

    private function __construct()
    {
    }

    public static function site(string $origin = 'site-a.example'): MemorySite
    {
        $site = new MemorySite();
        $site->give(new Item(new ItemRef('page', '42'), [
            'title' => 'Welcome',
            'body' => 'See https://'.$origin.'/about and https://'.$origin.'/gone.',
        ], [new ItemRef('page', '43'), new ItemRef('author', 'ada')], 'https://'.$origin.'/welcome'));
        $site->give(new Item(new ItemRef('page', '43'), ['title' => 'About'], url: 'https://'.$origin.'/about'));
        $site->give(new Item(new ItemRef('author', 'ada'), ['handle' => 'ada']));

        return $site;
    }

    public static function origin(string $origin = 'site-a.example'): Origin
    {
        return new Origin($origin, ['https://'.$origin], 'localhost' === $origin);
    }

    public static function json(string $origin = 'site-a.example', string $exportedAt = self::EXPORTED_AT): string
    {
        $package = new Exporter(self::site($origin), new MockClock(new DateTimeImmutable($exportedAt)))->export(self::origin($origin), [new ItemRef('page', '42')]);

        return PackageJson::encode($package);
    }
}
