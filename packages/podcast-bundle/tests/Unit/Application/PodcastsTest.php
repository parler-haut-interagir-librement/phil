<?php

declare(strict_types=1);

namespace Phil\PodcastBundle\Tests\Unit\Application;

use DateTimeImmutable;
use Phil\PodcastBundle\Application\Podcasts;
use Phil\PodcastBundle\Domain\Enum\Refusal;
use Phil\PodcastBundle\Domain\Exception\NotFound;
use Phil\PodcastBundle\Domain\Model\Episode;
use Phil\PodcastBundle\Domain\Model\Podcast;
use Phil\PodcastBundle\Domain\Model\PrivateFeed;
use Phil\PodcastBundle\Domain\ValueObject\EpisodeDetails;
use Phil\PodcastBundle\Infrastructure\Doctrine\DoctrinePodcastRepository;
use Phil\PodcastBundle\Tests\Unit\Fixture\World;
use Phil\PodcastBundle\Tests\Unit\Fixture\WorldTestCase;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(DoctrinePodcastRepository::class)]
#[CoversClass(Podcasts::class)]
final class PodcastsTest extends WorldTestCase
{
    private const string UNKNOWN = '01a2afb6-1e0b-7b55-88f5-c554316961c1';

    /**
     * The two examples of the specification of `podcast:guid`.
     */
    public function testTheGuidIsTheOneOfPodcasting20(): void
    {
        self::assertSame('917393e3-1b1e-5cef-ace4-edaa54e1f810', Podcasts::guidOf('mp3s.nashownotes.com/pc20rss.xml'));
        self::assertSame('917393e3-1b1e-5cef-ace4-edaa54e1f810', Podcasts::guidOf('HTTPS://mp3s.nashownotes.com/pc20rss.xml'));
        self::assertSame('9b024349-ccf0-5f69-a609-6b82873eab3c', Podcasts::guidOf('http://podnews.net/rss/'));
    }

    public function testAPodcastIsCreatedOnceUnderItsSlug(): void
    {
        $podcast = $this->world->podcasts->create('show', World::show());
        self::assertSame(Podcasts::guidOf('site.example/podcasts/show/feed.xml'), $podcast->guid);
        self::assertEquals(new DateTimeImmutable(World::NOW), $podcast->updatedAt());
        $this->world->entityManager->clear();
        self::assertSame([$podcast->id, $podcast->id], [$this->world->podcasts->get(strtoupper($podcast->id))?->id, $this->world->podcasts->bySlug('show')?->id]);
        self::assertSame([null, null], [$this->world->podcasts->get(self::UNKNOWN), $this->world->podcasts->bySlug('other')]);
        self::assertNull(self::assertRefused(Refusal::SlugTaken, fn (): Podcast => $this->world->podcasts->create('show', World::show()))->getPrevious(), 'refused before the database is');
        self::assertRefused(Refusal::Slug, fn (): Podcast => $this->world->podcasts->create('Show', World::show()), ['%max%' => 100]);
    }

    public function testASlugTakenAtTheSameInstantIsRefusedToo(): void
    {
        $this->world->podcast();
        $late = new Podcast(self::UNKNOWN, 'show', self::UNKNOWN, World::show(), $this->world->clock->now());
        self::assertNotNull(self::assertRefused(Refusal::SlugTaken, fn () => $this->world->podcastRows->add($late))->getPrevious());
    }

    public function testThePodcastsAreListedBySlug(): void
    {
        foreach (['b', 'c', 'a'] as $slug) {
            $this->world->podcast($slug);
        }

        $slugs = static fn (array $podcasts): array => array_map(static fn (Podcast $one): string => $one->slug, $podcasts);
        self::assertSame(['a', 'b', 'c'], $slugs($this->world->podcasts->all()));
        self::assertSame(['b'], $slugs($this->world->podcasts->all(1, 1)));

        for ($number = 1; $number <= 98; ++$number) {
            $id = \sprintf('01a2afb6-1e0b-7b55-88f5-%012d', $number);
            $this->world->entityManager->persist(new Podcast($id, 'podcast-'.$number, $id, World::show(), $this->world->clock->now()));
        }

        $this->world->entityManager->flush();
        self::assertCount(100, $this->world->podcasts->all());
    }

    public function testAnUpdate(): void
    {
        $id = $this->world->podcast()->id;
        $this->world->clock->modify('+1 hour');
        $this->world->podcasts->update($id, World::show('Changed'));

        $podcast = $this->world->afresh(fn (): ?Podcast => $this->world->podcasts->get($id));
        self::assertSame('Changed', $podcast?->details()->title);
        self::assertEquals(new DateTimeImmutable('2027-03-20 13:00 UTC'), $podcast->updatedAt());
        $this->expectExceptionObject(NotFound::of('podcast'));
        $this->world->podcasts->update(self::UNKNOWN, World::show());
    }

    public function testAPodcastMovesAndComesBack(): void
    {
        $id = $this->world->podcast()->id;
        $this->world->clock->modify('+1 hour');
        self::assertSame('https://new.example/feed', $this->world->podcasts->moveTo($id, ' https://NEW.example/feed ')->movedTo());
        $podcast = $this->world->afresh(fn (): ?Podcast => $this->world->podcasts->get($id));
        self::assertSame('https://new.example/feed', $podcast?->movedTo());
        self::assertEquals(new DateTimeImmutable('2027-03-20 13:00 UTC'), $podcast->updatedAt());

        foreach (['https://site.example/podcasts/show/feed.xml', 'http://site.example/podcasts/show/feed.xml/'] as $itself) {
            self::assertRefused(Refusal::MovedToItself, fn (): Podcast => $this->world->podcasts->moveTo($id, $itself));
        }

        self::assertRefused(Refusal::Link, fn (): Podcast => $this->world->podcasts->moveTo($id, 'javascript:alert(1)'));
        self::assertSame('https://new.example/feed', $this->world->podcasts->get($id)?->movedTo());
        self::assertNull($this->world->podcasts->moveBack($id)->movedTo());
    }

    /**
     * More episodes than one read of the list holds, one of them already gone from the storage.
     */
    public function testARemovalTakesEveryEpisode(): void
    {
        $show = $this->world->podcast();
        $now = $this->world->clock->now();

        for ($number = 1; $number <= 101; ++$number) {
            $this->world->entityManager->persist(new Episode(\sprintf('01a2afb6-1e0b-7b55-88f5-%012d', $number), $show->id, 'episode-'.$number, new EpisodeDetails('One'), $now));
        }

        $this->world->entityManager->flush();
        $this->world->reserved();
        $this->world->token();
        $this->world->published('kept', show: 'other');
        $this->world->token('bob', 'other');

        self::assertTrue($this->world->podcasts->remove(strtoupper($show->id)));
        self::assertSame([1, 1, 1], array_map($this->world->rows(...), [Podcast::TABLE, Episode::TABLE, PrivateFeed::TABLE]));
        self::assertSame([], $this->world->kept());
        self::assertFalse($this->world->podcasts->remove($show->id));
        self::assertTrue($this->world->podcasts->remove($this->world->podcast('empty')->id));
    }
}
