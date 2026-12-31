<?php

declare(strict_types=1);

namespace Phil\PodcastBundle\Tests\Unit\Domain;

use DateTimeImmutable;
use Doctrine\ORM\Mapping\Column;
use Phil\Audio\AudioFormat;
use Phil\PodcastBundle\Domain\Enum\Audience;
use Phil\PodcastBundle\Domain\Enum\EpisodeType;
use Phil\PodcastBundle\Domain\Enum\Refusal;
use Phil\PodcastBundle\Domain\Enum\ShowType;
use Phil\PodcastBundle\Domain\Model\Chapters;
use Phil\PodcastBundle\Domain\Model\CountedListener;
use Phil\PodcastBundle\Domain\Model\DailyDownloads;
use Phil\PodcastBundle\Domain\Model\Episode;
use Phil\PodcastBundle\Domain\Model\PersonRecord;
use Phil\PodcastBundle\Domain\Model\Podcast;
use Phil\PodcastBundle\Domain\Model\PrivateFeed;
use Phil\PodcastBundle\Domain\Model\Transcript;
use Phil\PodcastBundle\Domain\ValueObject\AudioFile;
use Phil\PodcastBundle\Domain\ValueObject\Category;
use Phil\PodcastBundle\Domain\ValueObject\EpisodeDetails;
use Phil\PodcastBundle\Domain\ValueObject\Funding;
use Phil\PodcastBundle\Domain\ValueObject\Person;
use Phil\PodcastBundle\Domain\ValueObject\ShowDetails;
use Phil\PodcastBundle\Tests\Unit\Fixture\AssertsRefusal;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;

/**
 * The rules of the entities, without a database.
 */
#[CoversClass(Chapters::class)]
#[CoversClass(CountedListener::class)]
#[CoversClass(DailyDownloads::class)]
#[CoversClass(Episode::class)]
#[CoversClass(PersonRecord::class)]
#[CoversClass(Podcast::class)]
#[CoversClass(PrivateFeed::class)]
#[CoversClass(Transcript::class)]
final class EpisodeTest extends TestCase
{
    use AssertsRefusal;

    private const string ID = '01A2AFB6-1E0B-7B55-88F5-C554316961C1';

    public function testAnEpisodeGivesBackWhatItWasTold(): void
    {
        $details = new EpisodeDetails('One', "a\nb", EpisodeType::Bonus, 2, 3, true, 'https://site.example/i.png', [new Person('Ada', 'guest', 'cast', 'https://ada.example/', 'https://ada.example/a.png'), new Person('Bob')], Audience::Subscribers);
        $episode = new Episode(self::ID, self::ID, 'one', $details, self::at('12:00:00.5'), 'A b');

        self::assertEquals($details, $episode->details());
        self::assertSame([strtolower(self::ID), strtolower(self::ID), 'one', 'A b', Audience::Subscribers, null, null], [$episode->id, $episode->podcast, $episode->slug, $episode->guid(), $episode->audience(), $episode->audio(), $episode->publishedAt()]);
        self::assertEquals(self::at('12:00:00'), $episode->updatedAt());
        self::assertSame($episode->id, $this->episode()->guid());
        self::assertRefused(Refusal::Identifier, static fn (): Episode => new Episode('1', self::ID, 'one', $details, self::at('12:00')));
        self::assertRefused(Refusal::Identifier, static fn (): Episode => new Episode(self::ID, '1', 'one', $details, self::at('12:00')));
        self::assertRefused(Refusal::Identifier, static fn (): Episode => new Episode(self::ID, self::ID, 'one', $details, self::at('12:00'), ' '));
        self::assertRefused(Refusal::Slug, static fn (): Episode => new Episode(self::ID, self::ID, 'One', $details, self::at('12:00')), ['%max%' => 100]);
    }

    public function testAnAudioElsewhereIsNeverForTheSubscribers(): void
    {
        $linked = AudioFile::elsewhere('https://cdn.example/a.mp3', AudioFormat::Mp3, 5, 6);
        $reserved = new EpisodeDetails('Two', audience: Audience::Subscribers);

        $episode = $this->episode();
        $episode->record($linked, self::at('13:00:00.7'));
        self::assertEquals([$linked, self::at('13:00')], [$episode->audio(), $episode->updatedAt()]);
        self::assertRefused(Refusal::AudioElsewhere, static fn () => $episode->describe($reserved, self::at('14:00')));
        self::assertSame(['One', Audience::Everyone], [$episode->details()->title, $episode->audience()]);
        self::assertEquals(self::at('13:00'), $episode->updatedAt());

        $kept = AudioFile::kept('key', AudioFormat::Aac, 7, 8);
        $episode->record($kept, self::at('14:00'));
        self::assertEquals($kept, $episode->audio());
        $episode->describe($reserved, self::at('15:00:00.3'));
        self::assertEquals(self::at('15:00'), $episode->updatedAt());
        self::assertRefused(Refusal::AudioElsewhere, static fn () => $episode->record($linked, self::at('16:00')));
        self::assertEquals([$kept, self::at('15:00')], [$episode->audio(), $episode->updatedAt()]);
    }

    public function testAnEpisodeIsOutFromItsDateOn(): void
    {
        $episode = $this->episode();
        self::assertRefused(Refusal::AudioMissing, static fn () => $episode->publish(self::at('12:00'), self::at('12:00'), 4));
        self::assertNull($episode->details()->number);
        $episode->record(AudioFile::kept('key', AudioFormat::Mp3, 1, 1), self::at('12:00'));
        self::assertFalse($episode->isOut(self::at('12:00')));
        $episode->publish(self::at('14:00:00.9'), self::at('12:30:00.9'), 4);

        self::assertEquals([self::at('14:00'), self::at('12:30'), 4], [$episode->publishedAt(), $episode->updatedAt(), $episode->details()->number]);
        self::assertSame([false, true], [$episode->isOut(self::at('13:59:59.999999')), $episode->isOut(self::at('14:00'))]);
        self::assertSame([false, true], [$episode->wasOut(self::at('13:59:59')), $episode->wasOut(self::at('14:00'))]);

        foreach ([0, 100_000] as $number) {
            self::assertRefused(Refusal::Number, static fn () => $episode->publish(self::at('15:00'), self::at('13:00'), $number), ['%max%' => 99_999]);
        }

        self::assertEquals([self::at('14:00'), self::at('12:30')], [$episode->publishedAt(), $episode->updatedAt()]);
        $episode->publish(self::at('15:00'), self::at('13:00'));
        self::assertSame(4, $episode->details()->number);
        self::assertFalse($episode->wasOut(self::at('14:30')), 'put off before its date, it was never out');
    }

    public function testAWithdrawnEpisodeRemembersThatItWasOut(): void
    {
        $episode = $this->episode();
        $episode->record(AudioFile::kept('key', AudioFormat::Mp3, 1, 1), self::at('12:00'));
        $episode->publish(self::at('14:00'), self::at('12:00'));
        $episode->unpublish(self::at('13:00:00.5'));
        self::assertEquals([null, self::at('13:00')], [$episode->publishedAt(), $episode->updatedAt()]);
        self::assertSame([false, false], [$episode->wasOut(self::at('15:00')), $episode->isOut(self::at('15:00'))]);

        $episode->publish(self::at('14:00'), self::at('13:00'));
        $episode->unpublish(self::at('14:00'));
        self::assertSame([true, false], [$episode->wasOut(self::at('14:00')), $episode->isOut(self::at('14:00'))]);
        $episode->publish(self::at('16:00'), self::at('15:00'));
        self::assertTrue($episode->wasOut(self::at('15:00')), 'published again later, it was out already');
    }

    public function testAPodcastGivesBackWhatItWasTold(): void
    {
        $details = new ShowDetails('The Show', "a\nb", 'fr-CA', 'Ada', 'https://site.example/c.png', [new Category('Leisure', 'Games'), new Category('Arts')], true, ShowType::Serial, 'https://site.example/', '© Ada', [new Funding('https://give.example/', 'Give')], [new Person('Ada')], false);
        $podcast = new Podcast(self::ID, 'show', '917393E3-1b1e-5cef-ace4-edaa54e1f810', $details, self::at('12:00:00.5'), 'https://OLD.example/feed');

        self::assertEquals($details, $podcast->details());
        self::assertSame([strtolower(self::ID), 'show', '917393e3-1b1e-5cef-ace4-edaa54e1f810', 'https://old.example/feed', null], [$podcast->id, $podcast->slug, $podcast->guid, $podcast->movedFrom, $podcast->movedTo()]);
        self::assertEquals(self::at('12:00'), $podcast->updatedAt());

        $podcast->moveTo('https://NEW.example/feed', self::at('13:00:00.5'));
        self::assertSame('https://new.example/feed', $podcast->movedTo());
        self::assertEquals(self::at('13:00'), $podcast->updatedAt());
        self::assertRefused(Refusal::Link, static fn () => $podcast->moveTo('javascript:alert(1)', self::at('14:00')));
        $podcast->moveTo(null, self::at('14:00'));
        self::assertNull($podcast->movedTo());

        $podcast->describe($changed = new ShowDetails('Another', 'c', 'en', 'Bob', 'https://site.example/d.png', [new Category('History')]), self::at('15:00:00.5'));
        self::assertEquals([$changed, self::at('15:00')], [$podcast->details(), $podcast->updatedAt()]);

        self::assertRefused(Refusal::Identifier, static fn (): Podcast => new Podcast('1', 'show', self::ID, $details, self::at('12:00')));
        self::assertRefused(Refusal::Identifier, static fn (): Podcast => new Podcast(self::ID, 'show', '1', $details, self::at('12:00')));
        self::assertRefused(Refusal::Slug, static fn (): Podcast => new Podcast(self::ID, 'a b', self::ID, $details, self::at('12:00')), ['%max%' => 100]);
    }

    public function testASubscriberIsAnyIdentifierThatShows(): void
    {
        $feed = new PrivateFeed(self::ID, self::ID, 'Ada', 'hash', self::at('12:00'));
        self::assertSame([strtolower(self::ID), strtolower(self::ID), 'Ada', hash('sha256', 'Ada'), 'hash'], [$feed->id, $feed->podcast, $feed->subscriber, $feed->subscriberKey, $feed->tokenHash]);
        self::assertNotSame(PrivateFeed::keyOf('ada'), PrivateFeed::keyOf('Ada'));
        self::assertSame(hash('sha256', str_repeat('a', 255)), PrivateFeed::keyOf(str_repeat('a', 255)));

        foreach (['', str_repeat('a', 256), "a\u{200D}b", "a\n", "\xFF"] as $refused) {
            self::assertRefused(Refusal::Subscriber, static fn (): string => PrivateFeed::keyOf($refused));
        }

        self::assertRefused(Refusal::Identifier, static fn (): PrivateFeed => new PrivateFeed('1', self::ID, 'Ada', 'hash', self::at('12:00')));
        self::assertRefused(Refusal::Identifier, static fn (): PrivateFeed => new PrivateFeed(self::ID, '1', 'Ada', 'hash', self::at('12:00')));
    }

    public function testTheTextsOfAnEpisode(): void
    {
        $transcript = new Transcript(self::ID, 'fr-CA', 'a');
        $chapters = new Chapters(self::ID, 'b');
        $transcript->rewrite('c');
        $chapters->rewrite('d');
        self::assertSame([strtolower(self::ID), 'fr-ca', 'c'], [$transcript->episode, $transcript->language, $transcript->webVtt()]);
        self::assertSame([strtolower(self::ID), 'd'], [$chapters->episode, $chapters->json()]);
        self::assertRefused(Refusal::Identifier, static fn (): Transcript => new Transcript('1', 'fr', 'a'));
        self::assertRefused(Refusal::Language, static fn (): Transcript => new Transcript(self::ID, 'french', 'a'));
        self::assertRefused(Refusal::Identifier, static fn (): Chapters => new Chapters('1', 'a'));
    }

    public function testTheRowsOfTheCount(): void
    {
        $listener = new CountedListener('episode', '2027-04-10', 'digest');
        $day = new DailyDownloads('episode', '2027-04-10', 3);
        self::assertSame(['episode', '2027-04-10', 'digest'], [$listener->episode, $listener->day, $listener->digest]);
        self::assertSame(['episode', '2027-04-10', 3], [$day->episode, $day->day, $day->total]);
        self::assertSame([0, 7], [$day->carriedOver, new DailyDownloads('episode', '2027-04-10', 3, 7)->carriedOver]);
    }

    private function episode(): Episode
    {
        return new Episode(self::ID, self::ID, 'one', new EpisodeDetails('One'), self::at('12:00'));
    }

    /**
     * Wide enough for what the bundle writes, and of a fixed width where the length never varies.
     */
    public function testTheColumnsFitWhatTheyHold(): void
    {
        $columns = [
            [Chapters::class, 'json', 16_777_215, false], [Transcript::class, 'webVtt', 16_777_215, false], [PrivateFeed::class, 'tokenHash', 81, false],
            [CountedListener::class, 'episode', 36, true], [CountedListener::class, 'day', 10, true], [CountedListener::class, 'digest', 64, true],
            [DailyDownloads::class, 'episode', 36, true], [DailyDownloads::class, 'day', 10, true],
        ];

        foreach ($columns as [$class, $property, $length, $fixed]) {
            $column = new ReflectionProperty($class, $property)->getAttributes(Column::class)[0]->newInstance();
            self::assertSame([$length, $fixed], [$column->length, $column->options['fixed'] ?? false], $class.' '.$property);
        }
    }

    /**
     * The rows written before these columns were there take the default.
     */
    public function testTheNewColumnsHaveADefault(): void
    {
        foreach ([[DailyDownloads::class, 'carriedOver', 0], [Transcript::class, 'captions', false]] as [$class, $property, $default]) {
            self::assertSame(['default' => $default], new ReflectionProperty($class, $property)->getAttributes(Column::class)[0]->newInstance()->options);
        }
    }

    public function testATranscriptIsCaptionsWhenItIsSaid(): void
    {
        $transcript = new Transcript(self::ID, 'fr', 'a');
        self::assertFalse($transcript->isCaptions());
        $transcript->rewrite('b', true);
        self::assertTrue($transcript->isCaptions());
        $transcript->rewrite('c');
        self::assertFalse($transcript->isCaptions());
    }

    private static function at(string $time): DateTimeImmutable
    {
        return new DateTimeImmutable('2027-03-20 '.$time.' UTC');
    }
}
