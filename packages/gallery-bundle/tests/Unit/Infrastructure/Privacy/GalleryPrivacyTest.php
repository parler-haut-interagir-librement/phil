<?php

declare(strict_types=1);

namespace Phil\GalleryBundle\Tests\Unit\Infrastructure\Privacy;

use DateTimeImmutable;
use Phil\GalleryBundle\Application\Contributions;
use Phil\GalleryBundle\Application\Galleries;
use Phil\GalleryBundle\Application\GalleryMaintenance;
use Phil\GalleryBundle\Domain\ContributionPolicy;
use Phil\GalleryBundle\Domain\Visibility;
use Phil\GalleryBundle\Infrastructure\Policy\ConfiguredGalleryPolicy;
use Phil\GalleryBundle\Infrastructure\Privacy\GalleryPrivacy;
use Phil\GalleryBundle\Tests\Fixture\World;
use Phil\PrivacyBundle\Domain\Retention\ErasureEffect;
use Phil\PrivacyBundle\Domain\Subject\DataSubject;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(GalleryPrivacy::class)]
#[CoversClass(GalleryMaintenance::class)]
final class GalleryPrivacyTest extends TestCase
{
    public function testAMemberIsExportedThenErasedAndTheReportStaysTheSame(): void
    {
        $world = new World(policy: new ConfiguredGalleryPolicy([World::EDITOR], true));
        $galleries = new Galleries($world->desk);
        $contributions = new Contributions($world->desk);
        $camp = $galleries->create(World::EDITOR, 'Camp', null, Visibility::Members);
        $galleries->acceptContributions($camp->id(), World::EDITOR, ContributionPolicy::Members);
        $galleries->create('ana', 'Mine', 'Summer.', Visibility::Private);

        $image = $world->media->image()->id;
        $photo = $contributions->submit($camp->id(), 'ana', $image);
        $photo->describe('The lake', 'A lake at dawn', null);
        $photo->date(new DateTimeImmutable('2026-07-01 06:00:00 UTC'));

        $world->repository->save($photo);
        $contributions->submit($camp->id(), 'bob', $world->media->image()->id);

        $privacy = new GalleryPrivacy(new GalleryMaintenance($world->desk));
        $ana = DataSubject::fromString('ana');

        self::assertSame('gallery', $privacy->module()->value);
        self::assertSame([
            'albums' => [['title' => 'Mine', 'description' => 'Summer.', 'visibility' => 'private', 'created_at' => '2026-12-10T12:00:00+00:00']],
            'photos' => [[
                'media' => $image,
                'caption' => 'The lake',
                'alt' => 'A lake at dawn',
                'taken_at' => '2026-07-01T06:00:00+00:00',
                'status' => 'pending',
                'added_at' => '2026-12-10T12:00:00+00:00',
            ]],
        ], $privacy->export($ana));
        self::assertNull(new GalleryMaintenance($world->desk)->export('bob')['photos'][0]['taken_at'], 'a photo without a date');

        $report = $privacy->erase($ana);

        self::assertSame([
            'phil_gallery_photo' => ErasureEffect::Deleted,
            'phil_gallery_photo.contributor' => ErasureEffect::Redacted,
            'phil_gallery_album.owner' => ErasureEffect::Pseudonymised,
        ], $report->effects);
        self::assertSame([], $privacy->export($ana));
        self::assertCount(1, $world->repository->contributedBy('bob'));
        self::assertEquals($report, $privacy->erase($ana));
    }

    public function testTheExportGivesTheAlternativeTextThePageShows(): void
    {
        $world = new World(policy: new ConfiguredGalleryPolicy([World::EDITOR], true));
        $galleries = new Galleries($world->desk);
        $contributions = new Contributions($world->desk);
        $camp = $galleries->create(World::EDITOR, 'Camp', null, Visibility::Members);
        $galleries->acceptContributions($camp->id(), World::EDITOR, ContributionPolicy::Members);

        $gone = $world->media->image();
        $contributions->submit($camp->id(), 'bob', $world->media->image()->id);
        $own = $contributions->submit($camp->id(), 'bob', $world->media->image()->id);
        $own->describe(null, 'A lake at dawn', null);

        $world->repository->save($own);
        $contributions->submit($camp->id(), 'bob', $gone->id);
        $world->media->forget($gone);

        self::assertSame(['A medium', 'A lake at dawn', null], array_column(new GalleryMaintenance($world->desk)->export('bob')['photos'], 'alt'));
    }

    public function testASubjectThatCannotBeAMemberHasNothingHere(): void
    {
        $privacy = new GalleryPrivacy(new GalleryMaintenance(new World()->desk));
        $address = DataSubject::fromString('ana@example.org');

        self::assertSame([], $privacy->export($address));
        self::assertSame('gallery', $privacy->erase($address)->module->value);
    }
}
