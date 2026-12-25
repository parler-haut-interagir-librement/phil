<?php

declare(strict_types=1);

namespace Phil\ClassifiedsBundle\Tests\Unit\Application;

use Override;
use Phil\ClassifiedsBundle\Domain\Event\AdAwaitsReview;
use Phil\ClassifiedsBundle\Domain\Exception\AdProblem;
use Phil\ClassifiedsBundle\Domain\Exception\UnknownAd;
use Phil\ClassifiedsBundle\Domain\Model\Ad;
use Phil\ClassifiedsBundle\Domain\Outcome;
use Phil\ClassifiedsBundle\Domain\Photo;
use Phil\ClassifiedsBundle\Tests\Unit\Fixture\AssertsRefusal;
use Phil\ClassifiedsBundle\Tests\Unit\Fixture\Images;
use Phil\ClassifiedsBundle\Tests\Unit\Fixture\World;
use Phil\Listings\ListingStatus;
use Phil\Listings\Moderation;
use PHPUnit\Framework\Attributes\CoversNamespace;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Symfony\Component\Filesystem\Filesystem;

#[CoversNamespace('Phil\ClassifiedsBundle')]
final class AdPhotosTest extends TestCase
{
    use AssertsRefusal;

    private string $directory;

    #[Override]
    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir().'/phil-classifieds-photos-'.bin2hex(random_bytes(6));
        mkdir($this->directory);
    }

    #[Override]
    protected function tearDown(): void
    {
        new Filesystem()->remove($this->directory);
    }

    public function testTheFirstPhotoIsTheOneListsShow(): void
    {
        $world = new World();
        $world->ad();

        $path = $this->image();

        foreach (['The box', 'The board', 'The pieces'] as $alt) {
            $this->add($world, $path, $alt);
        }

        self::assertSame(['photo-1' => 'The box', 'photo-2' => 'The board', 'photo-3' => 'The pieces'], $this->photos($world->stored()));
        self::assertSame(4, $world->stored()->revision());
        self::assertProblem(AdProblem::TooManyPhotos, fn (): Ad => $this->add($world, $path));
        self::assertCount(3, $world->store->kept);

        $ada = World::member('ada');
        $world->photos->order(World::id('ad-1'), $ada, ['photo-3', 'photo-1', 'photo-2']);
        $world->photos->describe(World::id('ad-1'), $ada, 'photo-1', 'The box, open');
        $world->photos->remove(World::id('ad-1'), $ada, 'photo-3');
        self::assertSame([0, 1], array_keys($world->stored()->photos()));
        // The photo refused was not sent to the store: it took no identifier.
        self::assertArrayHasKey('photo-4', $this->photos($this->add($world, $path)));
        $world->photos->remove(World::id('ad-1'), $ada, 'photo-4');

        self::assertSame(['photo-1' => 'The box, open', 'photo-2' => 'The board'], $this->photos($world->stored()));
        self::assertSame(['photo-1', 'photo-2'], array_keys($world->store->kept));
        self::assertSame(9, $world->stored()->revision());
    }

    public function testAnOrderNamesEachPhotoOnce(): void
    {
        $world = new World();
        $world->ad();
        $this->add($world, $this->image());
        $this->add($world, $this->image());

        foreach ([['photo-1'], ['photo-1', 'photo-1'], ['photo-1', 'photo-9'], ['photo-1', 'photo-2', 'photo-2']] as $order) {
            self::assertProblem(AdProblem::UnknownPhoto, static fn (): Ad => $world->photos->order(World::id('ad-1'), World::member('ada'), $order));
        }

        self::assertProblem(AdProblem::UnknownPhoto, static fn (): Ad => $world->photos->describe(World::id('ad-1'), World::member('ada'), 'photo-9', 'Text'));
        self::assertProblem(AdProblem::InvalidAltText, static fn (): Ad => $world->photos->describe(World::id('ad-1'), World::member('ada'), 'photo-1', ''));
        self::assertSame(3, $world->stored()->revision());
    }

    public function testThePhotoOfAnotherAdIsLeftAlone(): void
    {
        $world = new World();
        $world->ad();
        $world->ad('ad-2', 'bob');
        $this->add($world, $this->image());

        self::assertProblem(AdProblem::UnknownPhoto, static fn (): Ad => $world->photos->remove(World::id('ad-2'), World::member('bob'), 'photo-1'));
        self::assertThrows(UnknownAd::class, static fn (): Ad => $world->photos->remove(World::id('ad-1'), World::member('bob'), 'photo-1'));
        self::assertThrows(UnknownAd::class, fn (): Ad => $world->photos->add(World::id('ad-1'), World::member('bob'), $this->image(), 'Text'));
        self::assertSame(['photo-1'], array_keys($world->store->kept));
    }

    public function testAFileThatIsNoImageIsRefused(): void
    {
        $world = new World();
        $world->ad();
        mkdir($this->directory.'/folder');

        foreach ([
            $this->directory.'/none.jpg',
            $this->directory.'/folder',
            $this->file('empty.jpg', ''),
            $this->file('page.jpg', '<html><script>alert(1)</script></html>'),
            $this->file('drawing.jpg', '<svg xmlns="http://www.w3.org/2000/svg" width="9" height="9"/>'),
            $this->file('animation.gif', base64_decode('R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7', true)),
            $this->file('cut.png', substr((string) file_get_contents($this->image()), 0, 12)),
            'data://image/png;base64,'.base64_encode((string) file_get_contents($this->image())),
        ] as $path) {
            self::assertProblem(AdProblem::InvalidPhoto, fn (): Ad => $this->add($world, $path), message: $path);
        }

        self::assertProblem(AdProblem::InvalidAltText, fn (): Ad => $this->add($world, $this->image(), ''));
        self::assertSame([], $world->store->kept);
    }

    /**
     * @param 'image/avif'|'image/jpeg'|'image/webp' $type
     */
    #[DataProvider('types')]
    public function testTheOtherTypesOfImages(string $type): void
    {
        if ('image/avif' === $type && !\function_exists('imageavif')) {
            self::markTestSkipped('This PHP writes no AVIF.');
        }

        $world = new World();
        $world->ad();

        $path = $this->directory.'/image';
        $image = Images::of(16, 16);
        self::assertTrue(match ($type) {
            'image/avif' => imageavif($image, $path),
            'image/jpeg' => imagejpeg($image, $path),
            'image/webp' => imagewebp($image, $path),
        });

        self::assertCount(1, $this->add($world, $path)->photos());
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function types(): iterable
    {
        yield 'AVIF' => ['image/avif'];

        yield 'JPEG' => ['image/jpeg'];

        yield 'WebP' => ['image/webp'];
    }

    public function testAHeavyFileIsRefused(): void
    {
        $world = new World();
        $world->ad();

        $image = (string) file_get_contents($this->image());

        $this->add($world, $this->file('exact.png', str_pad($image, 100_000, "\0")));
        self::assertProblem(AdProblem::PhotoTooLarge, fn (): Ad => $this->add($world, $this->file('heavy.png', str_pad($image, 100_001, "\0"))));
    }

    /**
     * Only the header is read: a few bytes may declare an image that no one could render.
     */
    public function testAnImageTheLibraryNeverShowsIsRefused(): void
    {
        $world = new World();
        $world->ad();

        foreach ([[16_383, 1], [1, 16_383], [5_000, 5_000]] as [$width, $height]) {
            $this->add($world, $this->file('kept.png', $this->header($width, $height)));
        }

        $world->ad('ad-2');

        foreach ([[16_384, 1], [1, 16_384], [5_000, 5_001], [6_000, 5_000]] as [$width, $height]) {
            self::assertProblem(AdProblem::PhotoTooLarge, fn (): Ad => $world->photos->add(World::id('ad-2'), World::member('ada'), $this->file('huge.png', $this->header($width, $height)), 'Text'));
        }

        foreach ([[0, 5], [5, 0]] as [$width, $height]) {
            self::assertProblem(AdProblem::InvalidPhoto, fn (): Ad => $world->photos->add(World::id('ad-2'), World::member('ada'), $this->file('flat.png', $this->header($width, $height)), 'Text'));
        }
    }

    public function testPhotosFollowTheDelayOfTheText(): void
    {
        $world = new World();
        $world->ad();
        $this->add($world, $this->image());
        $world->travel('+24 hours');

        self::assertForbidden(fn (): Ad => $this->add($world, $this->image()));
        self::assertForbidden(static fn (): Ad => $world->photos->remove(World::id('ad-1'), World::member('ada'), 'photo-1'));
        self::assertSame(['photo-1'], array_keys($world->store->kept));
        self::assertCount(1, $world->stored()->photos());
    }

    public function testANewPhotoGoesToTheModerators(): void
    {
        $world = new World(moderation: Moderation::BeforePublication);
        $world->ad();
        $world->ads->approve(World::id('ad-1'), 1);
        $world->dispatcher->flush();

        self::assertSame(ListingStatus::PendingReview, $this->add($world, $this->image())->status());
        self::assertSame(ListingStatus::PendingReview, $world->stored()->status());
        self::assertEquals([new AdAwaitsReview(World::id('ad-1'), World::member('ada'), false)], $world->dispatcher->flush());
    }

    public function testAnExpiredAdKeepsItsStateWhenItsPhotosChange(): void
    {
        $world = new World(editHours: null);
        $world->ad();
        $world->travel('+31 days');

        self::assertSame(ListingStatus::Expired, $this->add($world, $this->image())->status());
    }

    public function testAPhotoIsNotKeptWhenTheAdChangedMeanwhile(): void
    {
        $world = new World();
        $world->ad();
        $world->store->meanwhile = static fn (): Ad => $world->ads->close(World::id('ad-1'), World::member('ada'), Outcome::Sold);
        self::assertForbidden(fn (): Ad => $this->add($world, $this->image()));
        self::assertSame([], $world->store->kept);

        $world->ad('ad-2');
        $world->store->meanwhile = static function () use ($world): void {
            $world->upkeep->delete($world->stored('ad-2'));
        };
        self::assertThrows(UnknownAd::class, fn (): Ad => $world->photos->add(World::id('ad-2'), World::member('ada'), $this->image(), 'Text'));
        self::assertSame([], $world->store->kept);
    }

    public function testTheLastPlaceIsTakenOnce(): void
    {
        $world = new World();
        $world->ad();
        $this->add($world, $this->image());
        $this->add($world, $this->image());
        $world->store->meanwhile = function () use ($world): void {
            $world->store->meanwhile = null;
            $this->add($world, $this->image());
        };

        self::assertProblem(AdProblem::TooManyPhotos, fn (): Ad => $this->add($world, $this->image()));
        self::assertCount(3, $world->stored()->photos());
        self::assertCount(3, $world->store->kept);
    }

    /**
     * The ad no longer names the photo even when its file cannot be deleted.
     */
    public function testAPhotoLeavesTheAdBeforeItsFile(): void
    {
        $world = new World();
        $world->ad();
        $this->add($world, $this->image());
        $world->store->down = true;

        self::assertThrows(RuntimeException::class, static fn (): Ad => $world->photos->remove(World::id('ad-1'), World::member('ada'), 'photo-1'));
        self::assertSame([], $world->stored()->photos());
    }

    private function add(World $world, string $path, string $alt = 'The box'): Ad
    {
        return $world->photos->add(World::id('ad-1'), World::member('ada'), $path, $alt);
    }

    private function image(): string
    {
        $path = $this->directory.'/image.png';
        Images::png($path, 8, 6);

        return $path;
    }

    private function file(string $name, string $contents): string
    {
        file_put_contents($this->directory.'/'.$name, $contents);

        return $this->directory.'/'.$name;
    }

    /**
     * The header of a PNG image, without its pixels.
     */
    private function header(int $width, int $height): string
    {
        $chunk = 'IHDR'.pack('NNCCCCC', $width, $height, 8, 2, 0, 0, 0);

        return "\x89PNG\r\n\x1a\n".pack('N', 13).$chunk.pack('N', crc32($chunk));
    }

    /**
     * @return array<string, string>
     */
    private function photos(Ad $ad): array
    {
        return array_column(array_map(static fn (Photo $photo): array => ['id' => $photo->id, 'alt' => $photo->alt], $ad->photos()), 'alt', 'id');
    }
}
