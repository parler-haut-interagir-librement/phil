<?php

declare(strict_types=1);

namespace Phil\PodcastBundle\Tests\Unit\Application;

use Phil\PodcastBundle\Application\FeedCheck;
use Phil\PodcastBundle\Application\FeedFinding;
use Phil\PodcastBundle\Domain\Enum\EpisodeType;
use Phil\PodcastBundle\Domain\Enum\FeedIssue;
use Phil\PodcastBundle\Domain\Enum\ShowType;
use Phil\PodcastBundle\Domain\Model\Podcast;
use Phil\PodcastBundle\Domain\ValueObject\Category;
use Phil\PodcastBundle\Domain\ValueObject\EpisodeDetails;
use Phil\PodcastBundle\Domain\ValueObject\ShowDetails;
use Phil\PodcastBundle\Infrastructure\Console\CheckCommand;
use Phil\PodcastBundle\Tests\Unit\Fixture\WorldTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

#[CoversClass(CheckCommand::class)]
#[CoversClass(FeedCheck::class)]
#[CoversClass(FeedFinding::class)]
#[CoversClass(FeedIssue::class)]
final class FeedCheckTest extends WorldTestCase
{
    public function testAFeedReadyForTheDirectories(): void
    {
        $show = $this->show(str_repeat('é', 2000));
        $this->world->published('one', new EpisodeDetails('One', str_repeat('a', 4000), image: 'https://site.example/i.JPEG?v=2'));
        self::assertSame([], $this->findings($show));
        self::assertSame([0, true], $this->check('show', 'The feed follows PSP-1.'));
    }

    public function testWithoutAnEpisodeForEveryoneThereIsNothingToList(): void
    {
        $show = $this->show();
        $this->world->reserved();
        self::assertEquals([new FeedFinding(FeedIssue::NoEpisode)], $this->findings($show));
        self::assertSame([1, true], $this->check('show', '- the podcast: no_episode'));
        self::assertSame([1, true], $this->check('other', 'No such podcast.'));
    }

    public function testWhatADirectoryMayRefuse(): void
    {
        $show = $this->show(str_repeat('é', 2000).'a', 'https://site.example/cover.png/webp', ShowType::Serial);
        $this->world->published('one', new EpisodeDetails('One <b>', str_repeat('&', 801), image: 'https://site.example/i.webp'), '2027-03-05');
        $this->world->published('two', new EpisodeDetails('Two', number: 2), '2027-03-04');
        $this->world->published('three', new EpisodeDetails('Three', type: EpisodeType::Trailer), '2027-03-03');
        $this->world->published('four', new EpisodeDetails('Four', image: 'https://site.example/i.webp?a.png'), '2027-03-02');
        self::assertEquals([
            new FeedFinding(FeedIssue::LongDescription),
            new FeedFinding(FeedIssue::CoverType),
            new FeedFinding(FeedIssue::LongDescription, 'One <b>'),
            new FeedFinding(FeedIssue::CoverType, 'One <b>'),
            new FeedFinding(FeedIssue::MissingNumber, 'One <b>'),
            new FeedFinding(FeedIssue::CoverType, 'Four'),
            new FeedFinding(FeedIssue::MissingNumber, 'Four'),
        ], $this->findings($show));
        self::assertSame([1, true], $this->check('show', '- One <b>: missing_number'));
        self::assertSame([1, true], $this->check('show', 'Correct the feed before you give it to a directory.'));
    }

    public function testEachIssueHasItsSentence(): void
    {
        foreach (['en', 'fr'] as $locale) {
            $catalog = require \dirname(__DIR__, 3).'/translations/phil_podcast.'.$locale.'.php';
            self::assertIsArray($catalog);
            self::assertSame([], array_diff(array_map(static fn (FeedIssue $issue): string => $issue->translationKey(), FeedIssue::cases()), array_keys($catalog)));
        }

        self::assertSame('feed_issue.cover_type', FeedIssue::CoverType->translationKey());
    }

    private function show(string $description = 'a', string $cover = 'https://site.example/cover.jpg', ShowType $type = ShowType::Episodic): Podcast
    {
        return $this->world->podcast(details: new ShowDetails('The Show', $description, 'en', 'Ada', $cover, [new Category('History')], type: $type));
    }

    /**
     * @return list<FeedFinding>
     */
    private function findings(Podcast $show): array
    {
        return new FeedCheck($this->world->feed)->findings($show);
    }

    /**
     * @return array{int, bool} the exit code, and whether the output holds the text
     */
    private function check(string $slug, string $text): array
    {
        $tester = new CommandTester(new Command(CheckCommand::NAME, new CheckCommand($this->world->podcastRows, new FeedCheck($this->world->feed))));

        return [$tester->execute(['slug' => $slug]), str_contains($tester->getDisplay(), $text)];
    }
}
