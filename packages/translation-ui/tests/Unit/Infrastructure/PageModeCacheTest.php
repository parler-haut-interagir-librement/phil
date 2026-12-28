<?php

declare(strict_types=1);

namespace Phil\TranslationUi\Tests\Unit\Infrastructure;

use Phil\TranslationUi\Infrastructure\Cache\PageModeCache;
use Phil\TranslationUi\Tests\Unit\Fixture\Mode;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Cache\Adapter\TagAwareAdapter;
use Symfony\Contracts\Cache\ItemInterface;

#[CoversClass(PageModeCache::class)]
final class PageModeCacheTest extends TestCase
{
    public function testATranslatorNeitherReadsNorFillsTheCache(): void
    {
        $mode = new Mode();
        $cache = new PageModeCache(new TagAwareAdapter(new ArrayAdapter()), $mode);
        $drawn = 0;
        $draw = static function (ItemInterface $item) use (&$drawn): int {
            $item->tag('page');

            return ++$drawn;
        };

        self::assertSame([1, 2], [$cache->get('a', $draw), $cache->get('a', $draw)]);

        $mode->isOn = false;

        self::assertSame([3, 3], [$cache->get('a', $draw), $cache->get('a', $draw)]);

        $mode->isOn = true;

        self::assertSame(4, $cache->get('a', $draw));

        $mode->isOn = false;

        self::assertSame(3, $cache->get('a', $draw), 'what the visitors read is untouched');
    }

    public function testTheCacheKeepsItsOtherActs(): void
    {
        $mode = new Mode();
        $mode->isOn = false;

        $cache = new PageModeCache(new TagAwareAdapter(new ArrayAdapter()), $mode);
        $tagged = static function (ItemInterface $item): string {
            $item->tag('page');

            return 'kept';
        };
        $again = static fn (): string => 'again';
        $metadata = null;

        $cache->get('a', $tagged);
        self::assertSame('kept', $cache->get('a', $again, null, $metadata));
        self::assertSame(['page' => 'page'], $metadata[ItemInterface::METADATA_TAGS] ?? null);
        self::assertSame('again', $cache->get('a', $again, \INF), 'computed early, as asked');

        $cache->get('b', $tagged);
        self::assertTrue($cache->delete('b'));
        self::assertSame('again', $cache->get('b', $again));

        $cache->get('c', $tagged);
        self::assertTrue($cache->invalidateTags(['page']));
        self::assertSame('again', $cache->get('c', $again));
    }
}
