<?php

declare(strict_types=1);

namespace Phil\PodcastBundle\Tests\Unit\Application;

use Phil\PodcastBundle\Application\PodcastPages;
use Phil\PodcastBundle\Application\View\EpisodePage;
use Phil\PodcastBundle\Application\View\PodcastPage;
use Phil\PodcastBundle\Application\View\ShownChapter;
use Phil\PodcastBundle\Application\View\ShownEpisode;
use Phil\PodcastBundle\Application\View\ShownTranscript;
use Phil\PodcastBundle\Application\View\TranscriptPart;
use Phil\PodcastBundle\Domain\Enum\ShowType;
use Phil\PodcastBundle\Domain\ValueObject\Category;
use Phil\PodcastBundle\Domain\ValueObject\EpisodeDetails;
use Phil\PodcastBundle\Domain\ValueObject\Person;
use Phil\PodcastBundle\Domain\ValueObject\ShowDetails;
use Phil\PodcastBundle\Tests\Unit\Fixture\World;
use Phil\PodcastBundle\Tests\Unit\Fixture\WorldTestCase;
use Phil\TimedText\ChapterFormat;
use Phil\TimedText\TranscriptFormat;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(EpisodePage::class)]
#[CoversClass(PodcastPage::class)]
#[CoversClass(PodcastPages::class)]
#[CoversClass(ShownChapter::class)]
#[CoversClass(ShownEpisode::class)]
#[CoversClass(ShownTranscript::class)]
#[CoversClass(TranscriptPart::class)]
final class PodcastPagesTest extends WorldTestCase
{
    private const string BASE = 'https://site.example/podcasts/show';

    public function testThePagesOfAPodcast(): void
    {
        $this->enter(new World(perPage: 2));
        self::assertNull($this->world->pages->podcast('none'));
        $show = $this->world->podcast();
        $empty = $this->world->pages->podcast('show');
        self::assertInstanceOf(PodcastPage::class, $empty);
        self::assertSame(['show', 'The Show', self::BASE.'/feed.xml', [], 1, 1, false], [$empty->slug, $empty->details->title, $empty->feedUrl, $empty->episodes, $empty->page, $empty->pages, $empty->private]);

        foreach (range(1, 4) as $month) {
            $this->world->published('e'.$month, at: '2026-0'.$month.'-01');
        }

        self::assertSame([['e4', 'e3'], ['e2', 'e1'], null], [$this->listed(1), $this->listed(2), $this->listed(3)]);
        self::assertNull($this->listed(0));
        $this->world->reserved();
        self::assertSame(['e4', 'e3'], $this->listed(1));
        $this->world->subscriber = true;
        self::assertSame([['secret', 'e4'], ['e1']], [$this->listed(1), $this->listed(3)]);
        self::assertSame([3, true], [$this->world->pages->podcast('show', 3)?->pages, $this->world->pages->podcast('show')?->private]);

        $this->world->podcasts->update($show->id, World::show(type: ShowType::Serial));
        self::assertSame(['e1', 'e2'], $this->listed(1));
        $this->world->podcasts->moveTo($show->id, 'https://new.example/feed');
        self::assertSame('https://new.example/feed', $this->world->pages->podcast('show')?->feedUrl);
    }

    public function testThePartlyFilledPageCounts(): void
    {
        $this->enter(new World(perPage: 3));

        foreach (['a', 'b', 'c', 'd'] as $slug) {
            $this->world->published($slug);
        }

        self::assertSame(2, $this->world->pages->podcast('show')?->pages);
        self::assertCount(1, $this->listed(2) ?? []);
    }

    /**
     * No service leaves one; a row changed by hand may.
     */
    public function testAnEpisodeWithoutAudioIsNotShown(): void
    {
        $this->world->published();
        $this->world->entityManager->getConnection()->executeStatement('UPDATE phil_podcast_episode SET audio_format = NULL');
        $this->world->entityManager->clear();
        self::assertNull($this->world->pages->episode('show', 'one'));
        self::assertSame([], $this->listed(1));
    }

    public function testThePageOfAnEpisode(): void
    {
        $host = new Person('Ada');
        $guest = new Person('Bob', 'guest');
        $show = $this->world->podcast(details: new ShowDetails('The Show', 'a', 'fr-CA', 'Ada', 'https://site.example/c.png', [new Category('History')], persons: [$host]));
        $id = $this->world->published('one', new EpisodeDetails('One', persons: [$guest]))->id;
        $this->world->published('two');
        $page = $this->world->pages->episode('show', 'one');
        self::assertNotNull($page);
        self::assertSame(['show', 'The Show', self::BASE, self::BASE.'/feed.xml', false, [], []], [$page->podcastSlug, $page->podcast->title, $page->podcastUrl, $page->feedUrl, $page->private, $page->chapters, $page->transcripts]);
        self::assertSame([$id, 'One', '1:30', 'PT90S', self::BASE.'/episodes/one', self::BASE.'/episodes/one/audio.mp3', 'audio/mpeg'], [$page->episode->id, $page->episode->details->title, $page->episode->duration, $page->episode->isoDuration, $page->episode->url, $page->episode->audioUrl, $page->episode->audioType]);
        self::assertEquals($this->world->clock->now(), $page->episode->publishedAt);
        self::assertEquals([[$guest], [$host]], [$page->persons, $this->world->pages->episode('show', 'two')?->persons]);

        $this->world->reserved();
        self::assertNull($this->world->pages->episode('show', 'secret'));
        self::assertNull($this->world->pages->episode('none', 'one'));
        $this->world->subscriber = true;
        self::assertTrue($this->world->pages->episode('show', 'secret')?->private);
        $this->world->podcasts->moveTo($show->id, 'https://new.example/feed');
        self::assertSame('https://new.example/feed', $this->world->pages->episode('show', 'one')?->feedUrl);
    }

    public function testTheChaptersLeadIntoTheAudio(): void
    {
        $id = $this->world->published()->id;
        $this->world->texts->saveChapters($id, '{"version":"1.2.0","chapters":[{"startTime":0,"title":"One"},{"startTime":30,"title":"Hidden","toc":false},{"startTime":61.5,"title":"Two","url":"https://ada.example/"}]}', ChapterFormat::Json);
        $chapters = $this->world->pages->episode('show', 'one')->chapters ?? [];
        self::assertEquals([
            new ShownChapter('One', '0:00', 'PT0S', self::BASE.'/episodes/one/audio.mp3#t=0', null),
            new ShownChapter('Two', '1:01', 'PT61.5S', self::BASE.'/episodes/one/audio.mp3#t=61.5', 'https://ada.example/'),
        ], $chapters);
    }

    public function testATranscriptIsReadByVoiceAndByMinute(): void
    {
        $id = $this->world->published()->id;
        $cues = [['0:00:01.000', '0:00:02.000', "<v Ada> One\ntwo "], ['0:00:02.000', '0:00:03.000', 'three'], ['0:00:03.000', '0:00:04.000', '<v Bob>four'], ['0:00:04.000', '0:00:05.000', '<v Bob>five'], ['0:01:02.999', '0:01:03.000', '<v Bob>six'], ['0:01:03.000', '0:01:04.000', '<v Bob>seven']];
        $vtt = "WEBVTT\n\n".implode('', array_map(static fn (array $cue): string => '0'.$cue[0].' --> 0'.$cue[1]."\n".$cue[2]."\n\n", $cues));
        $this->world->texts->saveTranscript($id, 'fr', $vtt, TranscriptFormat::WebVtt);
        self::assertEquals([new ShownTranscript('fr', [
            'vtt' => self::BASE.'/episodes/one/transcript.fr.vtt',
            'srt' => self::BASE.'/episodes/one/transcript.fr.srt',
            'json' => self::BASE.'/episodes/one/transcript.fr.json',
        ], [
            new TranscriptPart('Ada', '0:01', 'PT1S', 'One two'),
            new TranscriptPart(null, '0:02', 'PT2S', 'three'),
            new TranscriptPart('Bob', '0:03', 'PT3S', 'four five six'),
            new TranscriptPart('Bob', '1:03', 'PT63S', 'seven'),
        ])], $this->world->pages->episode('show', 'one')?->transcripts);
    }

    public function testTheTranscriptShownIsInTheLanguageOfThePodcast(): void
    {
        $this->world->podcast(details: World::show(language: 'fr-CA'));
        $id = $this->world->published()->id;
        $shown = fn (): array => array_map(static fn (ShownTranscript $one): string => $one->language.':'.\count($one->parts), $this->world->pages->episode('show', 'one')->transcripts ?? []);

        foreach (['en', 'es'] as $language) {
            $this->world->texts->saveTranscript($id, $language, "WEBVTT\n\n00:00.000 --> 00:01.000\nHi\n", TranscriptFormat::WebVtt);
        }

        self::assertSame(['en:1', 'es:0'], $shown());
        $this->world->texts->saveTranscript($id, 'fr-ca', "WEBVTT\n\n00:00.000 --> 00:01.000\nAllo\n", TranscriptFormat::WebVtt);
        self::assertSame(['en:0', 'es:0', 'fr-ca:1'], $shown());
    }

    /**
     * @return list<string>|null
     *
     * @phpstan-impure
     */
    private function listed(int $page): ?array
    {
        $shown = $this->world->pages->podcast('show', $page);
        self::assertSame($shown instanceof PodcastPage ? $page : null, $shown?->page);

        return $shown instanceof PodcastPage ? array_map(static fn (ShownEpisode $one): string => basename($one->url), $shown->episodes) : null;
    }
}
