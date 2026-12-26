<?php

declare(strict_types=1);

namespace Phil\PodcastBundle\Tests\Unit\Application;

use DateTimeImmutable;
use Phil\PodcastBundle\Application\Episodes;
use Phil\PodcastBundle\Domain\Enum\Audience;
use Phil\PodcastBundle\Domain\Enum\EpisodeType;
use Phil\PodcastBundle\Domain\Enum\Refusal;
use Phil\PodcastBundle\Domain\Event\EpisodePublished;
use Phil\PodcastBundle\Domain\Event\EpisodeRemoved;
use Phil\PodcastBundle\Domain\Event\EpisodeUnpublished;
use Phil\PodcastBundle\Domain\Exception\InputRefused;
use Phil\PodcastBundle\Domain\Exception\NotFound;
use Phil\PodcastBundle\Domain\Model\Chapters;
use Phil\PodcastBundle\Domain\Model\CountedListener;
use Phil\PodcastBundle\Domain\Model\DailyDownloads;
use Phil\PodcastBundle\Domain\Model\Episode;
use Phil\PodcastBundle\Domain\Model\Transcript;
use Phil\PodcastBundle\Domain\ValueObject\EpisodeDetails;
use Phil\PodcastBundle\Infrastructure\Doctrine\DoctrineEpisodeRepository;
use Phil\PodcastBundle\Infrastructure\Doctrine\LockedRow;
use Phil\PodcastBundle\Tests\Unit\Fixture\World;
use Phil\PodcastBundle\Tests\Unit\Fixture\WorldTestCase;
use Phil\TimedText\ChapterFormat;
use Phil\TimedText\TranscriptFormat;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(DoctrineEpisodeRepository::class)]
#[CoversClass(EpisodePublished::class)]
#[CoversClass(EpisodeRemoved::class)]
#[CoversClass(Episodes::class)]
#[CoversClass(EpisodeUnpublished::class)]
#[CoversClass(LockedRow::class)]
#[CoversClass(NotFound::class)]
final class EpisodesTest extends WorldTestCase
{
    private const string UNKNOWN = '01a2afb6-1e0b-7b55-88f5-c554316961c1';

    public function testADraftIsAddedOnceUnderItsSlug(): void
    {
        $show = $this->world->podcast();
        $episode = $this->world->episodes->add(strtoupper($show->id), 'one', new EpisodeDetails('One'));

        self::assertSame([$show->id, 'one', null], [$episode->podcast, $episode->slug, $episode->publishedAt()]);
        self::assertEquals(new DateTimeImmutable(World::NOW), $episode->updatedAt());
        self::assertSame('One', $this->world->afresh(fn (): ?Episode => $this->world->episodes->get(strtoupper($episode->id)))?->details()->title);
        self::assertRefused(Refusal::SlugTaken, fn (): Episode => $this->world->episodes->add($show->id, 'one', new EpisodeDetails('Two')));
        self::assertRefused(Refusal::Slug, fn (): Episode => $this->world->episodes->add($show->id, 'One', new EpisodeDetails('Two')), ['%max%' => 100]);
        self::assertSame('one', $this->world->episodes->add($this->world->podcast('other')->id, 'one', new EpisodeDetails('One'))->slug);
        self::assertSame([], $this->world->dispatcher->flush());
        $this->expectExceptionObject(NotFound::of('podcast'));
        $this->world->episodes->add(self::UNKNOWN, 'two', new EpisodeDetails('Two'));
    }

    public function testASlugTakenAtTheSameInstantIsRefusedToo(): void
    {
        $show = $this->world->podcast();
        $now = $this->world->clock->now();
        $this->world->episodeRows->add(new Episode(self::UNKNOWN, $show->id, 'one', new EpisodeDetails('One'), $now));
        $refused = self::assertRefused(Refusal::SlugTaken, fn () => $this->world->episodeRows->add(new Episode('01a2afb6-1e0b-7b55-88f5-c554316961c2', $show->id, 'one', new EpisodeDetails('Two'), $now)));
        self::assertNotNull($refused->getPrevious());
    }

    public function testTheListOfTheAuthorBeginsWithTheDrafts(): void
    {
        $this->world->published('old', at: '2027-01-01');
        $this->world->published('new', at: '2027-03-01');
        $this->world->draft('draft');
        $this->world->clock->modify('+1 second');

        $show = $this->world->podcast();
        $this->world->draft('later');
        $this->world->published('elsewhere', show: 'other');

        $slugs = static fn (array $episodes): array => array_map(static fn (Episode $one): string => $one->slug, $episodes);

        $listed = $slugs($this->world->episodes->ofPodcast(strtoupper($show->id)));
        self::assertSame(['draft', 'later'], array_values(array_intersect(['draft', 'later'], \array_slice($listed, 0, 2))));
        self::assertSame(['new', 'old'], \array_slice($listed, 2));
        self::assertSame(['new'], $slugs($this->world->episodes->ofPodcast($show->id, 1, 2)));
        self::assertNull($this->world->episodes->get(self::UNKNOWN));
    }

    public function testAListHoldsAHundredEpisodesAtMost(): void
    {
        $show = $this->world->podcast();

        for ($number = 1; $number <= 101; ++$number) {
            $this->world->entityManager->persist(new Episode(\sprintf('01a2afb6-1e0b-7b55-88f5-%012d', $number), $show->id, 'episode-'.$number, new EpisodeDetails('One'), $this->world->clock->now()));
        }

        $this->world->entityManager->flush();
        self::assertCount(100, $this->world->episodes->ofPodcast($show->id));
    }

    public function testAnUpdate(): void
    {
        $id = $this->world->draft()->id;
        $this->world->clock->modify('+1 hour');
        $this->world->episodes->update(strtoupper($id), new EpisodeDetails('Changed'));

        $episode = $this->world->afresh(fn (): ?Episode => $this->world->episodes->get($id));
        self::assertSame('Changed', $episode?->details()->title);
        self::assertEquals(new DateTimeImmutable('2027-03-20 13:00 UTC'), $episode->updatedAt());

        self::assertRefused(Refusal::AudioElsewhere, fn (): Episode => $this->world->episodes->update($id, new EpisodeDetails('Refused', audience: Audience::Subscribers)));
        self::assertFalse($this->world->entityManager->contains($episode), 'let go of, so that nothing refused is written later');
        self::assertSame('Changed', $this->world->episodes->get($id)?->details()->title);
        $this->expectExceptionObject(NotFound::of('episode'));
        $this->world->episodes->update(self::UNKNOWN, new EpisodeDetails('None'));
    }

    /**
     * An episode loaded here, then removed by another request, is not found when it changes, although it is still held.
     */
    public function testAnEpisodeRemovedMeanwhileIsNotChanged(): void
    {
        $id = $this->world->draft()->id;
        $this->world->entityManager->getConnection()->delete(Episode::TABLE, ['id' => $id]);
        self::assertNotNull($this->world->episodes->get($id));
        self::assertFalse($this->world->episodes->remove($id));
        $this->expectExceptionObject(NotFound::of('episode'));
        $this->world->episodes->update($id, new EpisodeDetails('Changed'));
    }

    public function testAPublicationIsToldOnce(): void
    {
        $id = $this->world->draft()->id;
        $show = $this->world->podcast()->id;
        $now = new DateTimeImmutable(World::NOW);

        $episode = $this->world->episodes->publish($id);
        self::assertEquals([$now, null], [$episode->publishedAt(), $episode->details()->number]);
        self::assertEquals([new EpisodePublished($show, $id, $now)], $this->world->dispatcher->flush());

        $at = new DateTimeImmutable('2027-04-01 08:00 -04:00');
        self::assertSame(7, $this->world->episodes->publish($id, $at, 7)->details()->number);
        $told = $this->world->dispatcher->flush()[0] ?? null;
        self::assertInstanceOf(EpisodePublished::class, $told);
        self::assertSame('2027-04-01T12:00:00+00:00', $told->at->format(\DATE_ATOM));

        self::assertRefused(Refusal::Number, fn (): Episode => $this->world->episodes->publish($id, $at, 0), ['%max%' => 99_999]);
        self::assertNull($this->world->episodes->unpublish($id)->publishedAt());
        self::assertEquals([new EpisodeUnpublished($show, $id)], $this->world->dispatcher->flush());
    }

    public function testAnEpisodeWithoutAudioIsNotPublished(): void
    {
        $id = $this->world->episodes->add($this->world->podcast()->id, 'one', new EpisodeDetails('One'))->id;
        self::assertRefused(Refusal::AudioMissing, fn (): Episode => $this->world->episodes->publish($id));
        self::assertSame([], $this->world->dispatcher->flush());
        self::assertNull($this->world->afresh(fn (): ?Episode => $this->world->episodes->get($id))?->publishedAt());
    }

    public function testWithoutADispatcherNothingIsTold(): void
    {
        $this->enter(new World(told: false));
        $id = $this->world->published()->id;
        $this->world->episodes->unpublish($id);
        self::assertTrue($this->world->episodes->remove($id));
        self::assertSame([], $this->world->dispatcher->flush());
    }

    public function testARemovalTakesEverythingWithIt(): void
    {
        $kept = $this->world->reserved('kept')->id;
        $id = $this->world->reserved()->id;

        foreach ([$kept, $id] as $one) {
            $this->world->texts->saveTranscript($one, 'en', "WEBVTT\n\n00:00.000 --> 00:01.000\nHello\n", TranscriptFormat::WebVtt);
            $this->world->texts->saveTranscript($one, 'fr', "WEBVTT\n\n00:00.000 --> 00:01.000\nAllo\n", TranscriptFormat::WebVtt);
            $this->world->texts->saveChapters($one, '{"version":"1.2.0","chapters":[{"startTime":0,"title":"One"}]}', ChapterFormat::Json);
            $this->world->log->count($one, '2027-03-20', str_repeat('a', 64));
        }

        self::assertEquals([$kept => ['en', 'fr'], $id => ['en', 'fr']], $this->world->episodeRows->transcriptLanguages([$kept, $id]));
        $this->world->dispatcher->flush();
        self::assertCount(2, $this->world->kept());
        self::assertTrue($this->world->episodes->remove(strtoupper($id)));
        self::assertCount(1, $this->world->kept());
        self::assertSame([1, 2, 1, 1, 1], array_map($this->world->rows(...), [Episode::TABLE, Transcript::TABLE, Chapters::TABLE, DailyDownloads::TABLE, CountedListener::TABLE]));
        self::assertEquals([new EpisodeRemoved($this->world->podcast()->id, $id)], $this->world->dispatcher->flush());
        self::assertFalse($this->world->episodes->remove($id));
        self::assertSame([], $this->world->dispatcher->flush());
        self::assertTrue($this->world->episodes->remove($this->world->draft('linked')->id));
        self::assertTrue($this->world->episodes->remove($this->world->episodes->add($this->world->podcast()->id, 'silent', new EpisodeDetails('Silent'))->id));
    }

    public function testTheNumberProposedFollowsTheSeason(): void
    {
        $propose = fn (EpisodeDetails $details, string $slug): ?int => $this->world->episodes->proposedNumber($this->world->draft($slug, $details)->id);
        self::assertSame(1, $propose(new EpisodeDetails('a'), 'a'));

        $this->world->published('b', new EpisodeDetails('b', number: 4));
        $this->world->published('c', new EpisodeDetails('c', season: 2, number: 8));
        $this->world->published('trailer', new EpisodeDetails('t', EpisodeType::Trailer->value, EpisodeType::Trailer, number: 50));
        $this->world->draft('dropped', new EpisodeDetails('d', number: 60));
        $this->world->published('other', new EpisodeDetails('o', number: 70), show: 'other');

        self::assertSame([5, 9, 1], [$propose(new EpisodeDetails('e'), 'e'), $propose(new EpisodeDetails('f', season: 2), 'f'), $propose(new EpisodeDetails('g', season: 3), 'g')]);
        self::assertSame([12, null, null], [$propose(new EpisodeDetails('h', number: 12), 'h'), $propose(new EpisodeDetails('i', type: EpisodeType::Bonus), 'i'), $propose(new EpisodeDetails('j', type: EpisodeType::Trailer), 'j')]);

        self::assertSame(4, $this->world->episodeRows->lastNumber(strtoupper($this->world->podcast()->id), null));

        $withdrawn = $this->world->published('k', new EpisodeDetails('k', number: 20))->id;
        $this->world->episodes->unpublish($withdrawn);
        $this->world->published('soon', new EpisodeDetails('s', season: 2, number: 30), '2027-05-01');
        self::assertSame([21, 31], [$propose(new EpisodeDetails('l'), 'l'), $propose(new EpisodeDetails('m', season: 2), 'm')]);
    }

    public function testNoNumberIsProposedPastTheLastOrToAnEpisodeAlreadyOut(): void
    {
        $out = $this->world->published('one')->id;
        self::assertNull($this->world->episodes->proposedNumber($out));
        $this->world->published('almost', new EpisodeDetails('a', number: 99_998));
        self::assertSame(99_999, $this->world->episodes->proposedNumber($this->world->draft('two')->id));
        $this->world->published('last', new EpisodeDetails('l', number: 99_999));
        self::assertNull($this->world->episodes->proposedNumber($this->world->draft('three')->id));
        $this->expectExceptionObject(NotFound::of('episode'));
        $this->world->episodes->proposedNumber(self::UNKNOWN);
    }

    public function testAnotherFailureGoesThroughAsItIs(): void
    {
        $id = $this->world->draft()->id;
        $episode = $this->world->episodes->get($id);
        self::assertNotNull($episode);

        try {
            $this->world->episodeRows->change($id, static fn (): never => throw InputRefused::because(Refusal::Line));
            self::fail('Nothing was refused.');
        } catch (InputRefused) {
            self::assertFalse($this->world->entityManager->contains($episode));
            self::assertTrue($this->world->entityManager->isOpen());
        }
    }
}
