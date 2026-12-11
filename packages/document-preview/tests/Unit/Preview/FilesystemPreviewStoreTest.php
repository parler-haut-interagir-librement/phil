<?php

declare(strict_types=1);

namespace Phil\DocumentPreview\Tests\Unit\Preview;

use JsonException;
use Override;
use Phil\DocumentPreview\Exception\InvalidDocument;
use Phil\DocumentPreview\Exception\PreviewFailed;
use Phil\DocumentPreview\Preview\FilesystemPreviewStore;
use Phil\DocumentPreview\Preview\PreviewStore;
use Phil\DocumentPreview\Tests\Unit\Fixture\TemporaryDirectory;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(FilesystemPreviewStore::class)]
#[CoversClass(PreviewFailed::class)]
final class FilesystemPreviewStoreTest extends PreviewStoreTestCase
{
    private string $root;

    #[Override]
    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir().'/document-preview-store-'.bin2hex(random_bytes(6));
    }

    #[Override]
    protected function tearDown(): void
    {
        TemporaryDirectory::remove($this->root);
    }

    public function testAPreviewIsKeptInADirectoryOfItsMediaWithItsManifest(): void
    {
        new FilesystemPreviewStore($this->root.'/')->save(self::key('media'), self::preview());
        $directory = $this->root.'/media/'.self::key('media')->name();

        self::assertSame(['document.pdf', 'manifest.json', 'page-1.png'], $this->entries($directory));
        self::assertSame(['media'], $this->entries($this->root), 'No temporary directory is left behind.');
        self::assertJsonStringEqualsJsonString(
            '{"pageCount":2,"pdf":"document.pdf","pages":[{"page":1,"name":"page-1.png","format":"png","width":6,"height":8}]}',
            (string) file_get_contents($directory.'/manifest.json'),
        );
        self::assertSame($directory.'/page-1.png', new FilesystemPreviewStore($this->root.'/')->pathOf(self::key('media'), 'page-1.png'));
    }

    public function testANameOutsideTheManifestNeverReachesTheDisk(): void
    {
        $store = new FilesystemPreviewStore($this->root);
        $store->save(self::key('media'), self::preview());

        $this->expectException(PreviewFailed::class);
        $this->expectExceptionMessageIs(\sprintf('The preview "%s" of the media "media" holds no file "manifest.json".', self::key('media')->name()));

        $store->pathOf(self::key('media'), 'manifest.json');
    }

    public function testAManifestThatIsNoJsonIsDamaged(): void
    {
        $store = new FilesystemPreviewStore($this->root);
        $store->save(self::key('media'), self::preview());
        file_put_contents($this->root.'/media/'.self::key('media')->name().'/manifest.json', '{');

        $this->expectException(PreviewFailed::class);
        $this->expectExceptionMessageIs(\sprintf('The preview "%s" of the media "media" is damaged.', self::key('media')->name()));

        $store->find(self::key('media'));
    }

    public function testAManifestNestedDeeperThanItsShapeIsNotEvenDecoded(): void
    {
        $store = new FilesystemPreviewStore($this->root);
        $store->save(self::key('media'), self::preview());
        file_put_contents($this->root.'/media/'.self::key('media')->name().'/manifest.json', '{"pageCount":1,"pdf":null,"pages":[{"page":[1]}]}');

        try {
            $store->find(self::key('media'));
            self::fail('The manifest should be damaged.');
        } catch (PreviewFailed $previewFailed) {
            self::assertInstanceOf(JsonException::class, $previewFailed->getPrevious());
        }
    }

    public function testForgettingAMediaRemovesALinkInItWithoutFollowingIt(): void
    {
        $store = new FilesystemPreviewStore($this->root);
        $store->save(self::key('media'), self::preview());
        mkdir($this->root.'/elsewhere');
        file_put_contents($this->root.'/elsewhere/kept', '');
        symlink($this->root.'/elsewhere', $this->root.'/media/link');

        $store->forget('media');

        self::assertDirectoryDoesNotExist($this->root.'/media');
        self::assertFileExists($this->root.'/elsewhere/kept');
    }

    public function testAFileRemovedFromAKeptPreviewCannotBeRead(): void
    {
        $store = new FilesystemPreviewStore($this->root);
        $store->save(self::key('media'), self::preview());
        unlink($this->root.'/media/'.self::key('media')->name().'/page-1.png');

        $this->expectException(PreviewFailed::class);
        $this->expectExceptionMessageIs(\sprintf('The file "page-1.png" of the preview "%s" cannot be read.', self::key('media')->name()));

        $store->read(self::key('media'), 'page-1.png');
    }

    public function testARootThatCannotBeCreatedFailsTheSave(): void
    {
        file_put_contents($this->root, '');

        try {
            new FilesystemPreviewStore($this->root)->save(self::key('media'), self::preview());
            self::fail('The save should have failed.');
        } catch (PreviewFailed $previewFailed) {
            self::assertSame(\sprintf('The directory "%s/media" cannot be created.', $this->root), $previewFailed->getMessage());
        } finally {
            unlink($this->root);
        }
    }

    public function testAMediaDirectoryThatCannotBeWrittenFailsTheSave(): void
    {
        mkdir($this->root.'/media', 0o777, true);
        chmod($this->root.'/media', 0o555);

        $this->expectException(PreviewFailed::class);
        $this->expectExceptionMessageMatches('~^The directory ".+/media/\.a{64}-3p-72dpi-png\.[0-9a-f]{16}" cannot be created\.$~');

        new FilesystemPreviewStore($this->root)->save(self::key('media'), self::preview());
    }

    public function testAPreviewMadeMeanwhileByAnotherProcessIsKeptAndTheTemporaryFilesRemoved(): void
    {
        $store = new FilesystemPreviewStore($this->root);
        $store->save(self::key('media'), self::preview());
        // A directory in place that rename() cannot replace, as when another process moved its preview first.
        file_put_contents($this->root.'/media/'.self::key('media')->name().'/extra', '');
        $manifest = $this->root.'/media/'.self::key('media')->name().'/manifest.json';
        $kept = (string) file_get_contents($manifest);

        $stored = $store->save(self::key('media'), self::preview());

        self::assertSame(2, $stored->pageCount);
        self::assertSame($kept, file_get_contents($manifest));
        self::assertSame(['media'], $this->entries($this->root));
        self::assertSame([self::key('media')->name()], $this->entries($this->root.'/media'));
    }

    public function testAPreviewThatCannotBeMovedIntoPlaceFailsTheSave(): void
    {
        $directory = $this->root.'/media/'.self::key('media')->name();
        mkdir($directory, 0o777, true);
        file_put_contents($directory.'/stray', '');

        $this->expectException(PreviewFailed::class);
        $this->expectExceptionMessageIs(\sprintf('The preview "%s" cannot be moved into place.', $directory));

        new FilesystemPreviewStore($this->root)->save(self::key('media'), self::preview());
    }

    public function testAMediaIdentifierThatCouldNotNameADirectoryForgetsNothing(): void
    {
        $this->expectException(InvalidDocument::class);

        new FilesystemPreviewStore($this->root)->forget('..');
    }

    public function testPreviewsThatCannotBeRemovedFailTheForgetting(): void
    {
        $store = new FilesystemPreviewStore($this->root);
        $store->save(self::key('media'), self::preview());
        chmod($this->root.'/media/'.self::key('media')->name(), 0o555);

        $this->expectException(PreviewFailed::class);
        $this->expectExceptionMessageIs(\sprintf('The previews in "%s/media" cannot be removed.', $this->root));

        $store->forget('media');
    }

    #[Override]
    protected function store(): PreviewStore
    {
        return new FilesystemPreviewStore($this->root);
    }

    /**
     * @return list<string>
     */
    private function entries(string $directory): array
    {
        $entries = array_values(array_diff((array) scandir($directory), ['.', '..']));
        sort($entries);

        return array_map(strval(...), $entries);
    }
}
