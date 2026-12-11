<?php

declare(strict_types=1);

namespace Phil\GalleryBundle\Tests\Unit\Domain;

use DateTimeImmutable;
use Phil\GalleryBundle\Domain\Exception\InvalidGallery;
use Phil\GalleryBundle\Domain\Model\Photo;
use Phil\GalleryBundle\Domain\PhotoStatus;
use Phil\MediaBundle\Domain\ValueObject\MediaId;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(Photo::class)]
final class PhotoTest extends TestCase
{
    private const string ID = '0192f3c4-1d2e-7a3b-8c4d-000000000001';

    private const string ALBUM = '0192f3c4-1d2e-7a3b-8c4d-5e6f7a8b9c0d';

    private const string MEDIA = '0192f3c4-1d2e-7a3b-8c4d-00000000000a';

    public function testANewPhotoWaits(): void
    {
        $at = new DateTimeImmutable('2026-12-10 UTC');
        $photo = new Photo(self::ID, self::ALBUM, MediaId::fromString(self::MEDIA), 3, 'ana', $at);

        self::assertSame(self::ID, $photo->id());
        self::assertSame(self::ALBUM, $photo->albumId());
        self::assertSame(self::MEDIA, $photo->media()->value);
        self::assertSame(3, $photo->position());
        self::assertSame('ana', $photo->contributor());
        self::assertSame($at, $photo->addedAt());
        self::assertSame(PhotoStatus::Pending, $photo->status());
        self::assertFalse($photo->isPublished());
        self::assertNull($photo->caption());
        self::assertNull($photo->alt());
        self::assertNull($photo->takenAt());
    }

    public function testAPhotoOfAnEditorHasNoContributor(): void
    {
        self::assertNull(new Photo(self::ID, self::ALBUM, MediaId::fromString(self::MEDIA), 0, null, new DateTimeImmutable())->contributor());
    }

    public function testItsValuesAreChecked(): void
    {
        $this->expectException(InvalidGallery::class);
        $this->expectExceptionMessageIsOrContains('The album identifier');

        new Photo(self::ID, 'album', MediaId::fromString(self::MEDIA), 0, null, new DateTimeImmutable());
    }

    public function testItsIdentifierIsChecked(): void
    {
        $this->expectException(InvalidGallery::class);
        $this->expectExceptionMessageIsOrContains('The photo identifier');

        new Photo('photo', self::ALBUM, MediaId::fromString(self::MEDIA), 0, null, new DateTimeImmutable());
    }

    public function testItsContributorIsChecked(): void
    {
        $this->expectException(InvalidGallery::class);

        new Photo(self::ID, self::ALBUM, MediaId::fromString(self::MEDIA), 0, 'ana@example.com', new DateTimeImmutable());
    }

    public function testAPlaceIsZeroOrMore(): void
    {
        $photo = $this->photo();
        $photo->moveTo(0);

        self::assertSame(0, $photo->position());

        $this->expectException(InvalidGallery::class);
        $this->expectExceptionMessageIsOrContains("A photo's place in its album is 0 or more.");

        $photo->moveTo(-1);
    }

    public function testANegativePlaceIsRefusedAtOnce(): void
    {
        $this->expectException(InvalidGallery::class);

        new Photo(self::ID, self::ALBUM, MediaId::fromString(self::MEDIA), -1, null, new DateTimeImmutable());
    }

    public function testDescribedAndDated(): void
    {
        $photo = $this->photo();
        $photo->describe(' The lake ', ' A canoe on a lake ', null);
        $photo->date(new DateTimeImmutable('2026-07-01 08:00:00-04:00'));

        self::assertSame('The lake', $photo->caption());
        self::assertSame('A canoe on a lake', $photo->alt());
        self::assertSame('2026-07-01T12:00:00+00:00', $photo->takenAt()?->format(\DATE_ATOM));

        $photo->date(null);

        self::assertNull($photo->takenAt());
    }

    public function testItsOwnTextStandsBeforeItsMediums(): void
    {
        $photo = $this->photo();

        self::assertSame('The medium', $photo->altFor(' The medium '));
        self::assertNull($photo->altFor(null));
        self::assertNull($photo->altFor(' '));

        $photo->describe(null, 'The photo', null);

        self::assertSame('The photo', $photo->altFor('The medium'));
    }

    public function testPublishedWithTheTextOfItsMedium(): void
    {
        $photo = $this->photo();
        $photo->publish('The medium');

        self::assertSame(PhotoStatus::Published, $photo->status());
        self::assertTrue($photo->isPublished());

        $photo->hide();

        self::assertSame(PhotoStatus::Hidden, $photo->status());
        self::assertFalse($photo->isPublished());

        $photo->describe(null, 'The photo', null);
        $photo->publish(null);

        self::assertTrue($photo->isPublished());
    }

    public function testNotPublishedWithoutAText(): void
    {
        $photo = $this->photo();

        $this->expectException(InvalidGallery::class);
        $this->expectExceptionMessageIsOrContains("A photo is shown with an alternative text, its own or its medium's: describe it first.");

        $photo->publish(' ');
    }

    public function testAShownPhotoKeepsAText(): void
    {
        $photo = $this->photo();
        $photo->describe(null, 'The photo', null);
        $photo->publish(null);
        $photo->describe('Caption', null, 'The medium');

        self::assertNull($photo->alt());
        self::assertSame('Caption', $photo->caption());

        $this->expectException(InvalidGallery::class);
        $this->expectExceptionMessageIsOrContains("A shown photo keeps an alternative text, its own or its medium's.");

        $photo->describe('Another', null, null);
    }

    public function testAHiddenPhotoKeepsAText(): void
    {
        $photo = $this->photo();
        $photo->publish('The medium');
        $photo->hide();

        try {
            $photo->describe('Another', null, ' ');
            self::fail('A hidden photo keeps a text.');
        } catch (InvalidGallery) {
            self::assertNull($photo->caption());
        }
    }

    public function testAWaitingPhotoMayLackAText(): void
    {
        $photo = $this->photo();
        $photo->describe('Caption', null, null);

        self::assertSame('Caption', $photo->caption());
    }

    public function testItsContributorIsForgotten(): void
    {
        $photo = $this->photo();
        $photo->forgetContributor();

        self::assertNull($photo->contributor());
    }

    private function photo(): Photo
    {
        return new Photo(self::ID, self::ALBUM, MediaId::fromString(self::MEDIA), 1, 'ana', new DateTimeImmutable('2026-12-10 UTC'));
    }
}
