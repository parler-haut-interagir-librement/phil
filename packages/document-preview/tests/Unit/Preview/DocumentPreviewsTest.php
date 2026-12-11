<?php

declare(strict_types=1);

namespace Phil\DocumentPreview\Tests\Unit\Preview;

use Override;
use Phil\DocumentPreview\DocumentFormat;
use Phil\DocumentPreview\Preview\DocumentPreviews;
use Phil\DocumentPreview\Preview\ImageFormat;
use Phil\DocumentPreview\Preview\InMemoryPreviewStore;
use Phil\DocumentPreview\Preview\ThumbnailOptions;
use Phil\DocumentPreview\Tests\Unit\Fixture\CountingGenerator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(DocumentPreviews::class)]
final class DocumentPreviewsTest extends TestCase
{
    private string $file;

    #[Override]
    protected function setUp(): void
    {
        $this->file = (string) tempnam(sys_get_temp_dir(), 'previews');
        file_put_contents($this->file, 'PK');
    }

    #[Override]
    protected function tearDown(): void
    {
        @unlink($this->file);
    }

    public function testAPreviewIsMadeOnceThenFoundInTheStore(): void
    {
        $generator = new CountingGenerator();
        $previews = new DocumentPreviews($generator, new InMemoryPreviewStore());

        $first = $previews->preview('media', $this->file, DocumentFormat::Docx);
        $again = $previews->preview('media', $this->file, DocumentFormat::Docx);

        self::assertSame(1, $generator->calls);
        self::assertSame([$this->file, DocumentFormat::Docx], [$generator->path, $generator->format]);
        self::assertEquals(new ThumbnailOptions(), $generator->thumbnails);
        self::assertEquals($first, $again);
        self::assertSame('document.pdf', $first->pdf);
        self::assertEquals($first, $previews->kept('media', $this->file));
    }

    public function testANewVersionOfTheFileOrOtherOptionsMakeANewPreview(): void
    {
        $generator = new CountingGenerator();
        $store = new InMemoryPreviewStore();
        $options = new ThumbnailOptions(1, 96, ImageFormat::Jpeg);
        new DocumentPreviews($generator, $store)->preview('media', $this->file, DocumentFormat::Docx);

        new DocumentPreviews($generator, $store, $options)->preview('media', $this->file, DocumentFormat::Docx);
        self::assertSame($options, $generator->thumbnails);
        file_put_contents($this->file, 'PK2');
        new DocumentPreviews($generator, $store)->preview('media', $this->file, DocumentFormat::Docx);

        self::assertSame(3, $generator->calls);
    }

    public function testNothingIsKeptBeforeThePreviewIsMade(): void
    {
        self::assertNull(new DocumentPreviews(new CountingGenerator(), new InMemoryPreviewStore())->kept('media', $this->file));
    }

    public function testForgettingAMediaMakesItsPreviewAgain(): void
    {
        $generator = new CountingGenerator();
        $previews = new DocumentPreviews($generator, new InMemoryPreviewStore());
        $previews->preview('media', $this->file, DocumentFormat::Odt);

        $previews->forget('media');

        self::assertNull($previews->kept('media', $this->file));
        $previews->preview('media', $this->file, DocumentFormat::Odt);
        self::assertSame(2, $generator->calls);
    }
}
