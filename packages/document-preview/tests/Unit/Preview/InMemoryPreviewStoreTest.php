<?php

declare(strict_types=1);

namespace Phil\DocumentPreview\Tests\Unit\Preview;

use Override;
use Phil\DocumentPreview\Exception\PreviewFailed;
use Phil\DocumentPreview\Preview\InMemoryPreviewStore;
use Phil\DocumentPreview\Preview\PreviewStore;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(InMemoryPreviewStore::class)]
#[CoversClass(PreviewFailed::class)]
final class InMemoryPreviewStoreTest extends PreviewStoreTestCase
{
    public function testAMissingFileIsNamedInTheFailure(): void
    {
        $this->expectException(PreviewFailed::class);
        $this->expectExceptionMessageIs(\sprintf('The preview "%s" of the media "media" holds no file "page-9.png".', self::key('media')->name()));

        $this->store()->read(self::key('media'), 'page-9.png');
    }

    #[Override]
    protected function store(): PreviewStore
    {
        return new InMemoryPreviewStore();
    }
}
