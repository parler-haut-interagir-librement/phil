<?php

declare(strict_types=1);

namespace Phil\MediaBundle\Tests\Unit\Application;

use DateTimeImmutable;
use Phil\MediaBundle\Application\MediaLibrary;
use Phil\MediaBundle\Infrastructure\Doctrine\DoctrineMediaRepository;
use Phil\MediaBundle\Infrastructure\Image\GdImageProcessor;
use Phil\MediaBundle\Tests\Unit\Fixtures\Database;
use Phil\MediaBundle\Tests\Unit\Fixtures\Images;
use Phil\MediaBundle\Tests\Unit\Fixtures\NamedStorage;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

/**
 * A storage told the name each original was sent under, which the key no longer carries since the key takes the
 * extension of the detected type.
 */
#[CoversClass(MediaLibrary::class)]
final class NamedStorageTest extends TestCase
{
    public function testAnOriginalIsWrittenWithTheNameItWasSentUnder(): void
    {
        $storage = new NamedStorage();
        $library = new MediaLibrary(new DoctrineMediaRepository(Database::entityManager()), $storage, new GdImageProcessor(), new MockClock(new DateTimeImmutable('2026-12-15 12:00 UTC')));

        $media = $library->upload(Images::file('<?php echo 1;'), 'photo.php.jpg');
        $library->replace($media, Images::file('plain text'), 'été.php');

        self::assertSame([
            ['originals/'.$media->id.'/1/photo.bin', '<?php echo 1;', 'photo.php.jpg'],
            ['originals/'.$media->id.'/2/ete.txt', 'plain text', 'été.php'],
        ], $storage->originals);
        self::assertSame([], $storage->written);
    }
}
