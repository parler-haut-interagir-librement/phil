<?php

declare(strict_types=1);

namespace Phil\PodcastBundle\Tests\Unit\Application\Import;

use DateTimeImmutable;
use Phil\Audio\AudioFormat;
use Phil\PodcastBundle\Application\Import\ImportedEpisode;
use Phil\PodcastBundle\Application\Import\PodcastImport;
use Phil\PodcastBundle\Application\Import\RemoteFeed;
use Phil\PodcastBundle\Application\Import\RemoteItem;
use Phil\PodcastBundle\Application\Import\RemoteText;
use Phil\PodcastBundle\Application\Podcasts;
use Phil\PodcastBundle\Domain\Enum\Refusal;
use Phil\PodcastBundle\Domain\Exception\NotFound;
use Phil\PodcastBundle\Domain\Model\Episode;
use Phil\PodcastBundle\Domain\Model\Podcast;
use Phil\PodcastBundle\Domain\Model\Transcript;
use Phil\PodcastBundle\Domain\ValueObject\EpisodeDetails;
use Phil\PodcastBundle\Infrastructure\Console\ImportCommand;
use Phil\PodcastBundle\Tests\Unit\Fixture\Audio;
use Phil\PodcastBundle\Tests\Unit\Fixture\World;
use Phil\PodcastBundle\Tests\Unit\Fixture\WorldTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

#[CoversClass(ImportCommand::class)]
#[CoversClass(ImportedEpisode::class)]
#[CoversClass(PodcastImport::class)]
final class PodcastImportTest extends WorldTestCase
{
    private const string FEED = 'https://old.example/feed';

    private const string UNKNOWN = '01a2afb6-1e0b-7b55-88f5-c554316961c1';

    private const string VTT = "WEBVTT\n\n00:00.000 --> 00:01.000\nHello\n";

    public function testTheFeedIsReadPageByPage(): void
    {
        $this->pages(3);
        $feed = $this->world->import->read(' https://OLD.example/feed ');
        self::assertSame([self::FEED, ['1', '2', '3']], [$feed->address, array_map(static fn (RemoteItem $item): string => $item->guid, $feed->items)]);
        self::assertSame([self::FEED, self::FEED.'?page=2', self::FEED.'?page=3'], $this->world->files->asked);

        // The last page that leads back to the first ends the feed.
        $this->world->files->contents[self::FEED.'?page=3'] = $this->xml(self::item('3').'<item/>', self::FEED);
        $feed = $this->world->import->read(self::FEED);
        self::assertCount(3, $feed->items);
        self::assertCount(1, $feed->skipped);
        $this->world->files->contents[self::FEED.'?page=3'] = $this->xml(self::item('3'), 'nowhere');
        self::assertRefused(Refusal::Link, fn (): RemoteFeed => $this->world->import->read(self::FEED));
        unset($this->world->files->contents[self::FEED.'?page=2']);
        self::assertRefused(Refusal::Remote, fn (): RemoteFeed => $this->world->import->read(self::FEED));
        self::assertRefused(Refusal::Link, fn (): RemoteFeed => $this->world->import->read('nowhere'));
    }

    public function testAFeedOfFiftyPagesIsTheLongest(): void
    {
        $this->pages(50);
        self::assertCount(50, $this->world->import->read(self::FEED)->items);
        $this->pages(51);
        self::assertRefused(Refusal::TooMany, fn (): RemoteFeed => $this->world->import->read(self::FEED), ['%max%' => 5000]);
    }

    public function testAFeedOfFiveThousandEpisodesIsTheLargest(): void
    {
        $items = static fn (int $count): string => implode('', array_map(static fn (int $number): string => self::item((string) $number), range(1, $count)));
        $this->world->files->contents = [self::FEED => $this->xml($items(5000))];
        self::assertCount(5000, $this->world->import->read(self::FEED)->items);
        $this->world->files->contents = [self::FEED => $this->xml($items(5001))];
        self::assertRefused(Refusal::TooMany, fn (): RemoteFeed => $this->world->import->read(self::FEED), ['%max%' => 5000]);
        $this->world->files->contents = [self::FEED => $this->xml($items(5000), self::FEED.'?2'), self::FEED.'?2' => $this->xml('')];
        self::assertCount(5000, $this->world->import->read(self::FEED)->items);
        $this->world->files->contents = [self::FEED => $this->xml($items(5001), self::FEED.'?2')];
        self::assertRefused(Refusal::TooMany, fn (): RemoteFeed => $this->world->import->read(self::FEED), ['%max%' => 5000]);
        self::assertSame(self::FEED, array_last($this->world->files->asked), 'the next page is not asked for');
    }

    public function testThePodcastIsCreatedOnce(): void
    {
        $feed = $this->remote('917393e3-1b1e-5cef-ace4-edaa54e1f810');
        $show = $this->world->import->create('show', $feed);
        self::assertSame(['show', '917393e3-1b1e-5cef-ace4-edaa54e1f810', self::FEED, 'The Show'], [$show->slug, $show->guid, $show->movedFrom, $show->details()->title]);
        self::assertEquals(new DateTimeImmutable(World::NOW), $show->updatedAt());
        self::assertSame($show->id, $this->world->afresh(fn (): Podcast => $this->world->import->create('show', $this->remote(locked: true)))->id);
        self::assertSame(1, $this->world->rows(Podcast::TABLE));

        self::assertRefused(Refusal::Slug, fn (): Podcast => $this->world->import->create('The show', $feed), ['%max%' => 100]);
        self::assertRefused(Refusal::FeedLocked, fn (): Podcast => $this->world->import->create('other', $this->remote(locked: true)));
        self::assertRefused(Refusal::FeedIncomplete, fn (): Podcast => $this->world->import->create('other', new RemoteFeed(self::FEED, null, null, false, [], [])));
        $other = $this->world->import->create('other', new RemoteFeed(self::FEED, null, null, false, [], []), World::show('Mine'));
        self::assertSame(['Mine', Podcasts::guidOf(self::FEED)], [$other->details()->title, $other->guid]);
        self::assertSame('Mine', $this->world->import->create('third', $this->remote(), World::show('Mine'))->details()->title);
        $this->world->podcast('native');
        self::assertRefused(Refusal::SlugTaken, fn (): Podcast => $this->world->import->create('native', $feed));
    }

    public function testAnEpisodeKeepsItsGuidAndItsDate(): void
    {
        $show = $this->world->import->create('show', $this->remote());
        $item = $this->remoteItem('A b', 'Été & hiver');
        $added = $this->world->import->add(strtoupper($show->id), $item);
        self::assertTrue($added->added);
        $episode = $this->world->afresh(fn (): ?Episode => $this->world->episodes->get($added->episode->id));
        self::assertSame(['A b', 'ete-hiver', 'https://cdn.example/a.mp3', 1000, 60_000, 4], [$episode?->guid(), $episode?->slug, $episode?->audio()?->url, $episode?->audio()?->bytes, $episode?->audio()?->duration, $episode?->details()->number]);
        self::assertEquals([new DateTimeImmutable('2026-03-01 UTC'), new DateTimeImmutable(World::NOW)], [$episode?->publishedAt(), $episode?->updatedAt()]);
        self::assertSame([], $this->world->dispatcher->flush(), 'the episodes are not new');

        $again = $this->world->import->add($show->id, $item);
        self::assertSame([false, $added->episode->id], [$again->added, $again->episode->id]);
        self::assertTrue($this->world->import->add($show->id, $this->remoteItem('a b', 'Été & hiver'))->added, 'a guid that differs by its case is another episode');
        self::assertSame(2, $this->world->rows(Episode::TABLE));
        $this->expectExceptionObject(NotFound::of('podcast'));
        $this->world->import->add(self::UNKNOWN, $item);
    }

    public function testTheSlugComesFromTheTitle(): void
    {
        $show = $this->world->import->create('show', $this->remote());
        $slugs = [];

        foreach (['One', 'One', '🎲', str_repeat('a', 200), str_repeat('a', 200)] as $number => $title) {
            $episode = $this->world->import->add($show->id, $this->remoteItem((string) $number, $title))->episode;
            $slugs[] = str_replace(substr($episode->id, 0, 8), 'ID', $episode->slug);
        }

        self::assertSame(['one', 'one-ID', 'episode-ID', str_repeat('a', 91), str_repeat('a', 91).'-ID'], $slugs);
    }

    public function testTheSizeIsAskedToTheHostWhenTheFeedDoesNotSayIt(): void
    {
        $show = $this->world->import->create('show', $this->remote());
        $this->world->files->contents = ['https://cdn.example/a.mp3' => 'abc'];
        self::assertSame(3, $this->world->import->add($show->id, $this->remoteItem('1', bytes: null))->episode->audio()?->bytes);
        $this->world->files->contents = ['https://cdn.example/a.mp3' => ''];
        self::assertRefused(Refusal::AudioSize, fn (): ImportedEpisode => $this->world->import->add($show->id, $this->remoteItem('2', bytes: null)));
        self::assertRefused(Refusal::AudioDuration, fn (): ImportedEpisode => $this->world->import->add($show->id, $this->remoteItem('2', duration: null)));
        self::assertSame(1, $this->world->rows(Episode::TABLE));
    }

    public function testTheFilesAreCopiedOnce(): void
    {
        $show = $this->world->import->create('show', $this->remote());
        $item = $this->remoteItem('1', transcripts: [new RemoteText('https://old.example/a.vtt', 'text/vtt', 'FR'), new RemoteText('https://old.example/a.txt', 'text/plain', 'es')], chapters: new RemoteText('https://old.example/a.json', 'application/json'));
        $id = $this->world->import->add($show->id, $item)->episode->id;
        self::assertRefused(Refusal::Remote, fn (): array => $this->world->import->copy($id, $item));
        self::assertNotNull($this->world->episodes->get($id)?->audio()?->url);

        $this->world->files->contents = ['https://cdn.example/a.mp3' => Audio::mp3(), 'https://old.example/a.vtt' => self::VTT, 'https://old.example/a.json' => '{"version":"1.2.0","chapters":[{"startTime":0,"title":"One"}]}'];
        self::assertSame([], $this->world->import->copy(strtoupper($id), $item));
        $audio = $this->world->episodes->get($id)?->audio();
        self::assertSame([null, 60_000, \strlen(Audio::mp3())], [$audio?->url, $audio?->duration, $audio?->bytes]);
        self::assertSame([(string) $audio?->key], $this->world->kept());
        self::assertSame([$id => ['fr']], $this->world->episodeRows->transcriptLanguages([$id]));
        self::assertStringContainsString('One', (string) $this->world->episodeRows->chapters($id)?->json());
        self::assertSame([], array_filter($this->world->files->paths, file_exists(...)), 'no temporary file stays');

        $this->world->files->asked = [];
        self::assertSame([], $this->world->import->copy($id, $item));
        self::assertSame([], $this->world->files->asked, 'what is here is not asked for again');
        $this->world->audio->link($id, 'https://mine.example/b.mp3', AudioFormat::Mp3, 1, 1);
        $this->world->import->copy($id, $item);
        self::assertSame('https://mine.example/b.mp3', $this->world->episodes->get($id)?->audio()?->url);
        $this->expectExceptionObject(NotFound::of('episode'));
        $this->world->import->copy(self::UNKNOWN, $item);
    }

    public function testAnEpisodeWithoutAudioOnlyReceivesItsTexts(): void
    {
        $show = $this->world->import->create('show', $this->remote());
        $id = $this->world->episodes->add($show->id, 'one', new EpisodeDetails('One'))->id;
        self::assertSame([], $this->world->import->copy($id, $this->remoteItem('1')));
        self::assertSame([], $this->world->files->asked);
        $this->world->entityManager->getConnection()->delete(Podcast::TABLE, ['id' => $show->id]);
        $this->world->entityManager->clear();
        $this->expectExceptionObject(NotFound::of('podcast'));
        $this->world->import->copy($id, $this->remoteItem('1'));
    }

    public function testEachLanguageIsCopiedOnItsOwn(): void
    {
        $show = $this->world->import->create('show', $this->remote());
        $this->world->files->contents = ['https://cdn.example/a.mp3' => Audio::mp3(), 'https://old.example/en' => self::VTT, 'https://old.example/es' => ''];
        $texts = array_map(static fn (string $language): RemoteText => new RemoteText('https://old.example/'.$language, 'fr' === $language ? 'application/x-subrip' : 'text/vtt', $language), ['en', 'es', 'fr']);
        $id = $this->world->import->add($show->id, $this->remoteItem('1'))->episode->id;
        self::assertSame([Refusal::TimedText, Refusal::Remote], $this->world->import->copy($id, $this->remoteItem('1', transcripts: $texts)));
        $this->world->files->contents['https://old.example/fr'] = "1\n00:00:00,000 --> 00:00:01,000\nAllo\n";
        self::assertSame([Refusal::TimedText], $this->world->import->copy($id, $this->remoteItem('1', transcripts: $texts)));
        self::assertSame([$id => ['en', 'fr']], $this->world->episodeRows->transcriptLanguages([$id]));
    }

    public function testTheLargestAudio(): void
    {
        $this->enter(new World(maxBytes: 1_048_576));
        $show = $this->world->import->create('show', $this->remote());
        $id = $this->world->import->add($show->id, $this->remoteItem('1'))->episode->id;
        $this->world->files->contents = ['https://cdn.example/a.mp3' => str_pad(Audio::mp3(), 1_048_577, "\0")];
        self::assertRefused(Refusal::Remote, fn (): array => $this->world->import->copy($id, $this->remoteItem('1')));
        self::assertSame([], array_filter($this->world->files->paths, file_exists(...)));
    }

    /**
     * WebVTT keeps the most, then JSON, SRT and HTML; one that cannot be read gives way to the next.
     */
    public function testTheBestTranscriptThatCanBeReadIsKept(): void
    {
        $show = $this->world->import->create('show', $this->remote());
        $offered = ['html' => 'text/html', 'srt' => 'application/x-subrip', 'json' => 'application/json', 'vtt' => 'text/vtt'];
        $item = $this->remoteItem('1', transcripts: [...array_map(static fn (string $name, string $type): RemoteText => new RemoteText('https://old.example/a.'.$name, $type), array_keys($offered), $offered), new RemoteText('https://old.example/b.vtt', 'text/vtt')]);
        $id = $this->world->import->add($show->id, $item)->episode->id;
        $audio = ['https://cdn.example/a.mp3' => Audio::mp3()];
        $files = [
            'https://old.example/a.vtt' => self::VTT,
            'https://old.example/a.json' => '{"version":"1.0.0","segments":[{"startTime":0,"endTime":1,"body":"json"}]}',
            'https://old.example/a.srt' => "1\n00:00:00,000 --> 00:00:01,000\nsrt\n",
            'https://old.example/a.html' => '<time>0:00</time><p>html</p>',
        ];

        foreach (['Hello', 'json', 'srt', 'html'] as $skipped => $expected) {
            $this->world->files->contents = [...$audio, ...\array_slice($files, $skipped)];
            self::assertSame([], $this->world->import->copy($id, $item));
            self::assertStringContainsString($expected, (string) $this->world->episodeRows->transcript($id, 'en')?->webVtt());
            $this->world->texts->removeTranscript($id, 'en');
        }

        $this->world->files->contents = [...$audio, 'https://old.example/a.html' => ''];
        self::assertSame([Refusal::TimedTextEmpty], $this->world->import->copy($id, $item));
        $this->world->files->contents = $audio;
        self::assertSame([Refusal::Remote], $this->world->import->copy($id, $item));
        self::assertSame(0, $this->world->rows(Transcript::TABLE));
    }

    /**
     * @return iterable<string, array{list<RemoteText>, array<string, string>, list<Refusal>}>
     */
    public static function offered(): iterable
    {
        $text = static fn (string $name, ?string $language, string $type = 'text/vtt'): RemoteText => new RemoteText('https://old.example/'.$name, $type, $language);
        yield 'a private language, then the one of the podcast' => [[$text('a', 'fr-CA-x-local'), $text('b', 'en')], ['en' => 'text b', 'fr-ca-x-local' => 'text a'], []];
        yield 'a language that is not one, first' => [[$text('a', 'fr_CA'), $text('b', 'en')], ['en' => 'text b'], [Refusal::Language]];
        yield 'a language that is not one, last' => [[$text('b', 'en'), $text('a', 'fr_CA')], ['en' => 'text b'], [Refusal::Language]];
        yield 'no language, then the one of the podcast' => [[$text('a', null), $text('b', 'en')], ['en' => 'text b'], []];
        yield 'no language alone' => [[$text('a', null)], ['en' => 'text a'], []];
        yield 'a richer format without a language' => [[$text('srt', 'en', 'application/x-subrip'), $text('a', null)], ['en' => 'text a'], []];
        yield 'a second WebVTT when the first is missing' => [[$text('none', 'en'), $text('b', 'en'), $text('srt', 'en', 'application/x-subrip')], ['en' => 'text b'], []];
        yield 'SRT when every WebVTT is missing' => [[$text('none', 'en'), $text('gone', 'en'), $text('srt', 'en', 'application/x-subrip')], ['en' => 'text srt'], []];
        yield 'a format that is not read, first' => [[$text('a', 'en', 'application/pdf'), $text('b', 'en')], ['en' => 'text b'], []];
        yield 'none that can be read' => [[$text('none', 'en'), $text('gone', 'en')], [], [Refusal::Remote]];
    }

    /**
     * @param list<RemoteText>      $offered
     * @param array<string, string> $expected what is kept, by language
     * @param list<Refusal>         $missing
     */
    #[DataProvider('offered')]
    public function testNoTranscriptTakesThePlaceOfAnother(array $offered, array $expected, array $missing): void
    {
        $show = $this->world->import->create('show', $this->remote());
        $id = $this->world->import->add($show->id, $this->remoteItem('1'))->episode->id;
        $this->world->files->contents = ['https://cdn.example/a.mp3' => Audio::mp3(), 'https://old.example/srt' => "1\n00:00:00,000 --> 00:00:01,000\ntext srt\n"];

        foreach (['a', 'b'] as $name) {
            $this->world->files->contents['https://old.example/'.$name] = "WEBVTT\n\n00:00.000 --> 00:01.000\ntext ".$name."\n";
        }

        self::assertSame($missing, $this->world->import->copy($id, $this->remoteItem('1', transcripts: $offered)));
        self::assertSame(array_keys($expected), $this->world->episodeRows->transcriptLanguages([$id])[$id] ?? []);

        foreach ($expected as $language => $said) {
            self::assertStringContainsString($said, (string) $this->world->episodeRows->transcript($id, $language)?->webVtt());
        }
    }

    public function testCaptionsStayCaptions(): void
    {
        $show = $this->world->import->create('show', $this->remote());
        $id = $this->world->import->add($show->id, $this->remoteItem('1'))->episode->id;
        $this->world->files->contents = ['https://cdn.example/a.mp3' => Audio::mp3(), 'https://old.example/en' => self::VTT, 'https://old.example/fr' => self::VTT];
        $this->world->import->copy($id, $this->remoteItem('1', transcripts: [new RemoteText('https://old.example/none', 'text/vtt', 'en', true), new RemoteText('https://old.example/en', 'text/vtt', 'en'), new RemoteText('https://old.example/fr', 'text/vtt', 'fr', true)]));
        self::assertSame([$id => ['en' => false, 'fr' => true]], $this->world->episodeRows->captionsByLanguage([$id]), 'as the file read says, not the one that is missing');
    }

    public function testTheChaptersThatCannotBeReadAreTold(): void
    {
        $show = $this->world->import->create('show', $this->remote());
        $this->world->files->contents = ['https://cdn.example/a.mp3' => Audio::mp3(), 'https://old.example/c' => "WEBVTT\n\n00:00.000 --> 01:00.000\nOne\n"];
        $id = $this->world->import->add($show->id, $this->remoteItem('1'))->episode->id;
        self::assertSame([Refusal::TimedText], $this->world->import->copy($id, $this->remoteItem('1', chapters: new RemoteText('https://old.example/c', ''))));
        self::assertSame([Refusal::Remote], $this->world->import->copy($id, $this->remoteItem('1', chapters: new RemoteText('https://old.example/none', ''))));
        self::assertSame([], $this->world->import->copy($id, $this->remoteItem('1', chapters: new RemoteText('https://old.example/c', 'text/vtt'))));
        self::assertNotNull($this->world->episodeRows->chapters($id));
    }

    public function testTheCommandImportsThenGoesOn(): void
    {
        $silent = str_replace('<itunes:duration>60</itunes:duration>', '', self::item('2', '<info>Two</info>'));
        $this->world->files->contents = [self::FEED => $this->xml(self::item('1', 'One').$silent.'<item><title>&lt;error&gt;x</title></item><item/>'), 'https://cdn.example/a.mp3' => Audio::mp3()];

        [$code, $output] = $this->import(['--dry-run' => true]);
        self::assertSame([0, 0], [$code, $this->world->rows(Podcast::TABLE)]);
        self::assertSame(['2 episodes read, 2 that cannot be imported.', '- <error>x: audio_missing', '- (untitled): audio_missing', '- <info>Two</info>: audio_duration', 'The feed can be imported.'], $output);

        [$code, $output] = $this->import([]);
        self::assertSame([1, 1, 1], [$code, $this->world->rows(Podcast::TABLE), $this->world->rows(Episode::TABLE)]);
        self::assertSame(['2 episodes read, 2 that cannot be imported.', '- <error>x: audio_missing', '- (untitled): audio_missing', '- <info>Two</info>: audio_duration', '1 episodes added, 1 already here or incomplete.', '[WARNING] 3 episodes are missing or incomplete: correct them, then run the command again.'], $output);
        self::assertCount(1, $this->world->kept());

        $this->world->files->contents[self::FEED] = $this->xml(self::item('1', 'One').self::item('2', 'Two'));
        [$code, $output] = $this->import([]);
        self::assertSame([0, ['2 episodes read, 0 that cannot be imported.', '1 episodes added, 1 already here or incomplete.', '[OK] The podcast is imported. Ask its old host for a permanent redirection to the feed here.']], [$code, $output]);
        self::assertCount(2, $this->world->kept());
    }

    public function testTheCommandMayLeaveTheFilesThere(): void
    {
        $this->world->files->contents = [self::FEED => $this->xml(self::item('1'))];
        self::assertSame(0, $this->import(['--link-only' => true])[0]);
        self::assertSame([self::FEED], $this->world->files->asked);
        self::assertSame([1, '- A: remote'], [$this->import([])[0], $this->import([])[1][1]]);
        $this->world->files->contents = [self::FEED => $this->xml(self::item('1').self::item('2').self::item('3'))];
        self::assertSame('2 episodes added, 1 already here or incomplete.', $this->import(['--link-only' => true])[1][1]);
    }

    public function testTheCommandSaysWhyNothingIsImported(): void
    {
        $this->world->files->contents = [self::FEED => str_replace('<channel>', '<channel><podcast:locked>yes</podcast:locked>', $this->xml(''))];
        self::assertSame([0, ['0 episodes read, 0 that cannot be imported.', 'The feed is locked: unlock it on its host first.']], $this->import(['--dry-run' => true]));
        self::assertSame([1, ['0 episodes read, 0 that cannot be imported.', '[ERROR] Refused: feed_locked.']], $this->import([]));
        $this->world->files->contents = [self::FEED => '<rss><channel/></rss>'];
        self::assertSame('The feed lacks a title, a description, a language, a cover or a category.', $this->import(['--dry-run' => true])[1][1]);
        $this->world->files->contents = [];
        self::assertSame([1, ['[ERROR] Refused: remote.']], $this->import(['--dry-run' => true]));
    }

    /**
     * @param array<string, bool> $options
     *
     * @return array{int, list<string>} the exit code, and the lines that are not blank
     */
    private function import(array $options): array
    {
        $tester = new CommandTester(new Command(ImportCommand::NAME, new ImportCommand($this->world->import)));
        $columns = getenv('COLUMNS');
        // Wide enough that no message is cut, whatever terminal runs the tests.
        putenv('COLUMNS=120');

        try {
            $code = $tester->execute(['feed' => self::FEED, 'slug' => 'show', ...$options]);
        } finally {
            putenv(false === $columns ? 'COLUMNS' : 'COLUMNS='.$columns);
        }

        return [$code, array_values(array_filter(array_map(trim(...), explode("\n", $tester->getDisplay())), static fn (string $line): bool => '' !== $line))];
    }

    private function pages(int $count): void
    {
        for ($page = 1; $page <= $count; ++$page) {
            $this->world->files->contents[self::FEED.(1 === $page ? '' : '?page='.$page)] = $this->xml(self::item((string) $page), $page < $count ? self::FEED.'?page='.($page + 1) : null);
        }
    }

    private function xml(string $items, ?string $next = null): string
    {
        return '<rss xmlns:atom="http://www.w3.org/2005/Atom" xmlns:itunes="http://www.itunes.com/dtds/podcast-1.0.dtd" xmlns:podcast="https://podcastindex.org/namespace/1.0"><channel><title>The Show</title><description>a</description><language>en</language><itunes:image href="https://old.example/c.png"/><itunes:category text="Arts"/>'.(null === $next ? '' : '<atom:link rel="next" href="'.$next.'"/>').$items.'</channel></rss>';
    }

    private static function item(string $guid, string $title = 'A'): string
    {
        return '<item><title>'.htmlspecialchars($title, \ENT_QUOTES | \ENT_XML1).'</title><guid>'.$guid.'</guid><pubDate>Mon, 01 Mar 2027 08:00:00 GMT</pubDate><enclosure url="https://cdn.example/a.mp3" length="1000" type="audio/mpeg"/><itunes:duration>60</itunes:duration></item>';
    }

    private function remote(?string $guid = null, bool $locked = false): RemoteFeed
    {
        return new RemoteFeed(self::FEED, $guid, World::show(), $locked, [], []);
    }

    /**
     * @param list<RemoteText> $transcripts
     */
    private function remoteItem(string $guid, string $title = 'One', ?int $bytes = 1000, ?int $duration = 60_000, array $transcripts = [], ?RemoteText $chapters = null): RemoteItem
    {
        return new RemoteItem($guid, new EpisodeDetails($title, number: 4), new DateTimeImmutable('2026-03-01 UTC'), 'https://cdn.example/a.mp3', AudioFormat::Mp3, $bytes, $duration, $transcripts, $chapters);
    }
}
