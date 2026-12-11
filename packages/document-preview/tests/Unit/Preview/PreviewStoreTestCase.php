<?php

declare(strict_types=1);

namespace Phil\DocumentPreview\Tests\Unit\Preview;

use Phil\DocumentPreview\Exception\PreviewFailed;
use Phil\DocumentPreview\Preview\GeneratedPreview;
use Phil\DocumentPreview\Preview\PreviewKey;
use Phil\DocumentPreview\Preview\PreviewStore;
use Phil\DocumentPreview\Preview\RenderedPage;
use Phil\DocumentPreview\Tests\Unit\Fixture\Images;
use PHPUnit\Framework\TestCase;

/**
 * What every store keeps to: a preview found after it is saved, read file by file, forgotten with its media.
 */
abstract class PreviewStoreTestCase extends TestCase
{
    abstract protected function store(): PreviewStore;

    public function testNothingIsFoundBeforeItIsSaved(): void
    {
        self::assertNull($this->store()->find(self::key('media')));
    }

    public function testASavedPreviewIsFoundAndReadBack(): void
    {
        $store = $this->store();
        $saved = $store->save(self::key('media'), self::preview());

        self::assertEquals($saved, $store->find(self::key('media')));
        self::assertSame('%PDF-1.7', $store->read(self::key('media'), 'document.pdf'));
        self::assertSame(Images::png(6, 8), $store->read(self::key('media'), 'page-1.png'));
        self::assertNull($store->find(self::key('media', 'b')));
        self::assertNull($store->find(self::key('other')));
    }

    public function testAPreviewSavedTwiceKeepsTheFirst(): void
    {
        $store = $this->store();
        $first = $store->save(self::key('media'), self::preview());
        $second = $store->save(self::key('media'), new GeneratedPreview(1, null, []));

        self::assertEquals($first, $second);
        self::assertSame('%PDF-1.7', $store->read(self::key('media'), 'document.pdf'));
    }

    public function testAFileThePreviewDoesNotHoldCannotBeRead(): void
    {
        $store = $this->store();
        $store->save(self::key('media'), self::preview());

        $this->expectException(PreviewFailed::class);

        $store->read(self::key('media'), 'page-2.png');
    }

    public function testAFileOfAPreviewNeverSavedCannotBeRead(): void
    {
        $this->expectException(PreviewFailed::class);

        $this->store()->read(self::key('media'), 'document.pdf');
    }

    public function testForgettingAMediaForgetsEveryPreviewOfItAndNoOther(): void
    {
        $store = $this->store();
        $store->save(self::key('media'), self::preview());
        $store->save(self::key('media', 'b'), self::preview());
        $store->save(self::key('other'), self::preview());

        $store->forget('media');
        $store->forget('never-previewed');

        self::assertNull($store->find(self::key('media')));
        self::assertNull($store->find(self::key('media', 'b')));
        self::assertNotNull($store->find(self::key('other')));
    }

    protected static function key(string $mediaId, string $digit = 'a'): PreviewKey
    {
        return new PreviewKey($mediaId, str_repeat($digit, 64), '3p-72dpi-png');
    }

    protected static function preview(): GeneratedPreview
    {
        return new GeneratedPreview(2, '%PDF-1.7', [new RenderedPage(1, Images::png(6, 8))]);
    }
}
