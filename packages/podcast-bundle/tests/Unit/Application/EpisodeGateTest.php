<?php

declare(strict_types=1);

namespace Phil\PodcastBundle\Tests\Unit\Application;

use Phil\PodcastBundle\Application\Contract\SubscriberAccess;
use Phil\PodcastBundle\Application\EpisodeGate;
use Phil\PodcastBundle\Application\OpenEpisode;
use Phil\PodcastBundle\Domain\Model\Episode;
use Phil\PodcastBundle\Infrastructure\Doctrine\DoctrineEpisodeRepository;
use Phil\PodcastBundle\Infrastructure\Security\VotersAccess;
use Phil\PodcastBundle\Tests\Unit\Fixture\WorldTestCase;
use Phil\TimedText\ChapterFormat;
use Phil\TimedText\TranscriptFormat;
use PHPUnit\Framework\Attributes\CoversClass;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;

#[CoversClass(DoctrineEpisodeRepository::class)]
#[CoversClass(EpisodeGate::class)]
#[CoversClass(OpenEpisode::class)]
#[CoversClass(VotersAccess::class)]
final class EpisodeGateTest extends WorldTestCase
{
    public function testAVisitorOpensWhatIsOutForEveryone(): void
    {
        $this->world->published('open');
        $this->world->draft('draft');
        $this->world->published('soon', at: '2027-03-20 12:00:01 UTC');
        $this->world->reserved();
        $this->world->episodes->unpublish($this->world->published('withdrawn')->id);

        $open = $this->world->gate->open('show', 'open');
        self::assertSame(['open', 'show', false, null], [$open?->episode->slug, $open?->podcast->slug, $open?->isPrivate(), $open?->token]);

        foreach (['draft', 'soon', 'secret', 'withdrawn', 'none'] as $closed) {
            self::assertNull($this->world->gate->open('show', $closed), $closed);
        }

        self::assertNull($this->world->gate->open('other', 'open'));
        $this->world->clock->modify('+1 second');
        self::assertNotNull($this->world->gate->open('show', 'soon'));
    }

    public function testASubscriberOpensTheReservedOnesToo(): void
    {
        $this->world->reserved();
        $this->world->draft('draft');
        $this->world->subscriber = true;
        self::assertTrue($this->world->gate->isSubscriber($this->world->podcast()));
        self::assertTrue($this->world->gate->open('show', 'secret')?->isPrivate());
        self::assertNull($this->world->gate->open('show', 'draft'));
    }

    /**
     * A voter that reads the session marks the answer: it is asked about every address that does not open, and never
     * about an episode for everyone, which a shared cache may keep.
     */
    public function testTheVoterIsAskedOfWhatDoesNotOpenAlike(): void
    {
        $this->world->published('open');
        $this->world->reserved();
        $this->world->draft('draft');

        $token = $this->world->token();
        $asked = [];

        foreach (['open', 'secret', 'draft', 'none'] as $slug) {
            $access = $this->createMock(SubscriberAccess::class);
            $access->expects(self::exactly('open' === $slug ? 0 : 1))->method('isSubscriber')->willReturn(false);
            $gate = new EpisodeGate($this->world->podcastRows, $this->world->episodeRows, $this->world->clock, $access, $this->world->feeds);
            $asked[$slug] = [$gate->open('show', $slug) instanceof OpenEpisode, $gate->open('show', $slug, $token) instanceof OpenEpisode];
        }

        self::assertSame(['open' => [true, true], 'secret' => [false, true], 'draft' => [false, false], 'none' => [false, false]], $asked);
    }

    public function testATokenOpensTheReservedOnesOfItsPodcast(): void
    {
        $this->world->reserved();
        $this->world->published('open');
        $this->world->draft('draft');
        $this->world->published('elsewhere', show: 'other');

        $token = $this->world->token();

        foreach (['secret', 'open'] as $slug) {
            $open = $this->world->gate->open('show', $slug, $token);
            self::assertSame([$slug, $token, true], [$open?->episode->slug, $open?->token, $open?->isPrivate()]);
        }

        self::assertSame(['show', null, null], [$this->world->gate->podcastOf('show', $token)?->slug, $this->world->gate->podcastOf('other', $token), $this->world->gate->podcastOf('none', $token)]);
        self::assertNull($this->world->gate->open('show', 'draft', $token));
        self::assertNull($this->world->gate->open('other', 'elsewhere', $token));
        self::assertNull($this->world->gate->open('show', 'open', strrev($token)), 'a wrong token opens not even what is for everyone');
        $withoutFeeds = new EpisodeGate($this->world->podcastRows, $this->world->episodeRows, $this->world->clock);
        self::assertNull($withoutFeeds->podcastOf('show', $token));
        self::assertFalse($withoutFeeds->isSubscriber($this->world->podcast()));
    }

    public function testTheListsHoldWhatIsOut(): void
    {
        $show = $this->world->podcast();
        $this->world->published('old', at: '2027-01-01');
        $this->world->published('new', at: '2027-03-01');
        $this->world->published('soon', at: '2027-04-01');
        $this->world->draft('draft');
        $this->world->reserved();
        $this->world->published('elsewhere', show: 'other');

        $list = fn (bool $all, int $limit = 9, int $offset = 0, bool $oldest = false): array => array_map(static fn (Episode $one): string => $one->slug, $this->world->gate->episodes($show, $all, $limit, $offset, $oldest));

        self::assertSame([['new', 'old'], ['secret', 'new', 'old'], ['new'], ['old', 'new', 'secret'], ['new']], [$list(false), $list(true), $list(true, 1, 1), $list(true, oldest: true), $list(true, 1, 1, true)]);
        self::assertCount(3, $this->world->gate->episodes($show, true, 9));
        self::assertSame('secret', $this->world->gate->episodes($show, true, 9)[0]->slug);
        self::assertSame(['show', null], [$this->world->gate->podcast('show')?->slug, $this->world->gate->podcast('none')]);
        self::assertSame([2, 3], [$this->world->gate->count($show, false), $this->world->gate->count($show, true)]);
    }

    public function testTheTextsAreReadThroughTheEpisode(): void
    {
        $id = $this->world->published()->id;
        $open = $this->world->gate->open('show', 'one');
        self::assertNotNull($open);
        self::assertSame([null, null, []], [$this->world->gate->chapters($open), $this->world->gate->transcript($open, 'en'), $this->world->gate->transcriptLanguages($open)]);

        $this->world->texts->saveChapters($id, '{"version":"1.2.0","chapters":[{"startTime":0,"title":"One"}]}', ChapterFormat::Json);
        $this->world->texts->saveTranscript($id, 'fr-CA', "WEBVTT\n\n00:00.000 --> 00:01.000\nAllo\n", TranscriptFormat::WebVtt);
        self::assertSame(['One', 'Allo', ['fr-ca']], [$this->world->gate->chapters($open)?->chapters[0]->title, $this->world->gate->transcript($open, 'FR-ca')?->cues[0]->text, $this->world->gate->transcriptLanguages($open)]);
    }

    public function testTheVotersOfTheApplicationAnswer(): void
    {
        $show = $this->world->podcast();
        self::assertFalse(new VotersAccess()->isSubscriber($show));

        foreach ([true, false] as $granted) {
            $checker = $this->createMock(AuthorizationCheckerInterface::class);
            $checker->expects(self::once())->method('isGranted')->with('PHIL_PODCAST_LISTEN', $show)->willReturn($granted);
            self::assertSame($granted, new VotersAccess($checker)->isSubscriber($show));
        }
    }
}
