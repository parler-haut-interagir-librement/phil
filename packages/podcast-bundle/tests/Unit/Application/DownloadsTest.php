<?php

declare(strict_types=1);

namespace Phil\PodcastBundle\Tests\Unit\Application;

use DateTimeImmutable;
use Phil\Audio\AudioFormat;
use Phil\IpAnonymizer\Contract\IpAnonymizer;
use Phil\IpAnonymizer\ForgottenSalt;
use Phil\IpAnonymizer\KeyedHash;
use Phil\PodcastBundle\Application\Downloads;
use Phil\PodcastBundle\Domain\Contract\DownloadLog;
use Phil\PodcastBundle\Domain\Enum\Refusal;
use Phil\PodcastBundle\Domain\Model\CountedListener;
use Phil\PodcastBundle\Domain\Model\DailyDownloads;
use Phil\PodcastBundle\Domain\Model\Episode;
use Phil\PodcastBundle\Domain\ValueObject\AudioFile;
use Phil\PodcastBundle\Domain\ValueObject\EpisodeDetails;
use Phil\PodcastBundle\Infrastructure\Cache\CachedSalts;
use Phil\PodcastBundle\Infrastructure\Doctrine\DbalDownloadLog;
use Phil\PodcastBundle\Infrastructure\Http\UserAgentCrawlers;
use Phil\PodcastBundle\Tests\Unit\Fixture\WorldTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Symfony\Component\Cache\Adapter\ArrayAdapter;

#[CoversClass(CountedListener::class)]
#[CoversClass(DailyDownloads::class)]
#[CoversClass(DbalDownloadLog::class)]
#[CoversClass(Downloads::class)]
#[CoversClass(UserAgentCrawlers::class)]
final class DownloadsTest extends WorldTestCase
{
    private const string PLAYER = 'Overcast/3.0 (+http://overcast.fm/; iOS podcast app)';

    public function testAMinuteOfTheAudioCounts(): void
    {
        $downloads = $this->downloads();
        // Two minutes in 1 200 000 bytes: a minute is 600 000.
        $episode = $this->episode(1_200_000, 120_000);
        self::assertFalse($downloads->record($episode, 599_999, '203.0.113.7', self::PLAYER));
        self::assertTrue($downloads->record($episode, 600_000, '203.0.113.7', self::PLAYER));
        self::assertFalse($downloads->record($episode, 600_000, '203.0.113.7', self::PLAYER), 'the same listener counts once a day');

        $short = $this->episode(1000, 30_000);
        self::assertFalse($downloads->record($short, 999, '203.0.113.7', self::PLAYER));
        self::assertTrue($downloads->record($short, 1000, '203.0.113.7', self::PLAYER));
    }

    public function testAListenerIsAnAddressAndAnApplication(): void
    {
        $downloads = $this->downloads();
        $episode = $this->episode();
        $agent = str_repeat('a', 512);

        foreach ([['203.0.113.7', self::PLAYER, true], ['203.0.113.7', 'AntennaPod/3.5', true], ['203.0.113.8', self::PLAYER, true], ['2001:db8::1', self::PLAYER, true], ['203.0.113.7', $agent, true], ['203.0.113.7', $agent.'b', false], ['203.0.113.7', substr($agent, 1), true], [null, self::PLAYER, false], ['nowhere', self::PLAYER, false]] as [$address, $from, $counted]) {
            self::assertSame($counted, $downloads->record($episode, 1000, $address, $from), $address.' '.$from);
        }

        self::assertSame([$episode->id => 6], $downloads->totals([$episode->id]));
        $digests = $this->world->entityManager->getConnection()->fetchFirstColumn('SELECT digest FROM '.CountedListener::TABLE);
        self::assertCount(6, array_filter($digests, static fn (mixed $digest): bool => \is_string($digest) && 1 === preg_match('/^[0-9a-f]{64}$/', $digest)));
    }

    /**
     * @return iterable<string, array{string, bool}>
     */
    public static function agents(): iterable
    {
        foreach (['AppleCoreMedia/1.0.0.21A329 (iPhone; U; CPU OS 17_0)', self::PLAYER, 'PocketCasts/1.0 (Pocket Casts Feed Parser; +http://pocketcasts.com/)', 'AntennaPod/3.5.0', 'okhttp/4.12.0', 'Mozilla/5.0 (Macintosh) Safari/605.1.15', 'CUBOT_X30 Player'] as $agent) {
            yield $agent => [$agent, false];
        }

        foreach (['Mozilla/5.0 (compatible; Googlebot/2.1)', 'curl/8.5.0', 'python-requests/2.31', 'Wget/1.21', 'Baiduspider', 'Uptime Monitor', 'HeadlessChrome/120', 'Go-http-client/1.1', 'facebookexternalhit/1.1', '', '  '] as $agent) {
            yield 'robot "'.$agent.'"' => [$agent, true];
        }
    }

    #[DataProvider('agents')]
    public function testARobotThatSaysSoDoesNotCount(string $agent, bool $robot): void
    {
        self::assertSame($robot, new UserAgentCrawlers()->isCrawler($agent));
        self::assertSame(!$robot, $this->downloads()->record($this->episode(), 1000, '203.0.113.7', $agent));
        self::assertTrue(new Downloads($this->world->log, $this->world->clock, $this->anonymizer())->record($this->episode(), 1000, '203.0.113.7', $agent), 'without a detector, all count');
    }

    public function testWithoutAnAnonymizerOrAnAudioNothingCounts(): void
    {
        self::assertFalse(new Downloads($this->world->log, $this->world->clock)->record($this->episode(), 1000, '203.0.113.7', self::PLAYER));
        $silent = $this->world->episodes->add($this->world->podcast()->id, 'silent', new EpisodeDetails('Silent'));
        self::assertFalse($this->downloads()->record($silent, 1000, '203.0.113.7', self::PLAYER));
    }

    public function testTheDigestSaysNeitherTheAddressNorTheApplication(): void
    {
        $anonymizer = self::createStub(IpAnonymizer::class);
        $anonymizer->method('anonymize')->willReturn('hidden');
        $log = $this->createMock(DownloadLog::class);
        $log->expects(self::once())->method('count')->with(self::anything(), '2027-03-20', hash('sha256', "hidden\0Player"))->willReturn(true);
        self::assertTrue(new Downloads($log, $this->world->clock, $anonymizer)->record($this->episode(), 1000, '203.0.113.7', 'Player'));
    }

    public function testAFailureIsLoggedAndNeverThrown(): void
    {
        $failure = new RuntimeException('down');
        $log = self::createStub(DownloadLog::class);
        $log->method('count')->willThrowException($failure);
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::once())->method('error')->with('A podcast download could not be counted.', ['exception' => $failure]);

        self::assertFalse(new Downloads($log, $this->world->clock, $this->anonymizer(), logger: $logger)->record($this->episode(), 1000, '203.0.113.7', self::PLAYER));
        self::assertFalse(new Downloads($log, $this->world->clock, $this->anonymizer())->record($this->episode(), 1000, '203.0.113.7', self::PLAYER));
    }

    public function testTheDaysAreThoseOfUtc(): void
    {
        $downloads = $this->downloads();
        $episode = $this->episode();
        $never = $this->episode();
        $this->world->clock->modify('2027-03-20 23:59:59 UTC');
        $downloads->record($episode, 1000, '203.0.113.7', self::PLAYER);
        $this->world->clock->modify('+1 second');
        self::assertTrue($downloads->record($episode, 1000, '203.0.113.7', self::PLAYER), 'a new day, the same listener');
        $downloads->record($episode, 1000, '203.0.113.8', self::PLAYER);
        $this->world->entityManager->getConnection()->insert(DailyDownloads::TABLE, ['episode_id' => $episode->id, 'counted_on' => '2027-03-22', 'total' => 0]);

        $from = new DateTimeImmutable('2027-03-20 19:59:59 -04:00');
        self::assertSame(['2027-03-20' => 1, '2027-03-21' => 2], $downloads->daily($episode->id, $from, new DateTimeImmutable('2027-03-22 UTC')));
        self::assertSame(['2027-03-20' => 1], $downloads->daily($episode->id, $from, $from));
        self::assertSame(['2027-03-21' => 2], $downloads->daily($episode->id, $from->modify('+1 second'), $from->modify('+1 day')));
        self::assertSame([$episode->id => 3, $never->id => 0], $downloads->totals([$episode->id, $never->id]));
        self::assertSame([], $downloads->totals([]));

        self::assertSame(1, $downloads->purge());
        self::assertSame(0, $downloads->purge());
        self::assertSame(2, $this->world->rows(CountedListener::TABLE));
        self::assertSame(3, $downloads->totals([$episode->id])[$episode->id]);

        $other = $this->episode();
        $downloads->record($other, 1000, '203.0.113.7', self::PLAYER);
        self::assertSame([$other->id => 1], $this->world->log->totals([$other->id]));
        $this->world->log->forget($episode->id);
        self::assertSame([1, 1], [$this->world->rows(CountedListener::TABLE), $this->world->rows(DailyDownloads::TABLE)]);
        self::assertSame([$other->id => 1], $this->world->log->totals([$episode->id, $other->id]));
    }

    public function testWhatTheFormerHostCountedIsTakenOverOnce(): void
    {
        $downloads = $this->downloads();
        $episode = $this->episode();
        $other = $this->episode();
        $day = new DateTimeImmutable('2027-03-19 22:00 -04:00');
        $downloads->record($episode, 1000, '203.0.113.7', self::PLAYER);

        foreach ([1200, 1200, 1204] as $total) {
            $downloads->carryOver($episode, $day, $total);
            self::assertSame([$episode->id => $total + 1, $other->id => 0], $downloads->totals([$episode->id, $other->id]));
        }

        self::assertTrue($downloads->record($episode, 1000, '203.0.113.8', self::PLAYER), 'the count goes on');
        self::assertSame(['2027-03-20' => 1206], $downloads->daily($episode->id, $day, $day));
        $downloads->carryOver($episode, $day->modify('-1 day'), 10);
        self::assertSame(['2027-03-19' => 10, '2027-03-20' => 1206], $downloads->daily($episode->id, $day->modify('-1 day'), $day));
        $downloads->carryOver($episode, $day->modify('-1 day'), 0);
        $downloads->carryOver($episode, $day, 0);
        self::assertSame([['2027-03-20' => 2], [$episode->id => 2]], [$downloads->daily($episode->id, $day->modify('-1 day'), $day), $downloads->totals([$episode->id])]);
        $downloads->carryOver($episode, $day, 1_000_000_000);

        foreach ([-1, 1_000_000_001] as $refused) {
            self::assertRefused(Refusal::DownloadCount, static fn () => $downloads->carryOver($episode, $day, $refused), ['%max%' => 1_000_000_000]);
        }

        $downloads->carryOver($other, $day, 3);
        self::assertSame([$episode->id => 1_000_000_002, $other->id => 3], $downloads->totals([$episode->id, $other->id]));
        $this->world->log->forget($episode->id);
        self::assertSame([$episode->id => 0], $downloads->totals([$episode->id]));
    }

    /**
     * Two requests of one listener at the same instant: both read that he does not count yet.
     */
    public function testALostRaceCountsNothing(): void
    {
        $connection = $this->world->entityManager->getConnection();
        $connection->executeStatement("CREATE TRIGGER race AFTER INSERT ON phil_podcast_downloads BEGIN INSERT INTO phil_podcast_listener VALUES (NEW.episode_id, NEW.counted_on, 'digest'); UPDATE phil_podcast_downloads SET total = 1; END");
        self::assertFalse($this->world->log->count('episode', '2027-03-20', 'digest'));
        self::assertSame(['episode' => 1], $this->world->log->totals(['episode']));
        self::assertSame(0, $connection->getTransactionNestingLevel());
    }

    private function downloads(): Downloads
    {
        return new Downloads($this->world->log, $this->world->clock, $this->anonymizer(), new UserAgentCrawlers());
    }

    private function anonymizer(): IpAnonymizer
    {
        return new KeyedHash(new ForgottenSalt(new CachedSalts(new ArrayAdapter()), $this->world->clock));
    }

    private function episode(int $bytes = 1000, int $duration = 60_000): Episode
    {
        $id = $this->world->draft('e'.bin2hex(random_bytes(4)))->id;

        return $this->world->episodeRows->change($id, fn (Episode $episode) => $episode->record(AudioFile::elsewhere('https://cdn.example/a.mp3', AudioFormat::Mp3, $bytes, $duration), $this->world->clock->now()));
    }
}
