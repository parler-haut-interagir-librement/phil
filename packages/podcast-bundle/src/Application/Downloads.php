<?php

declare(strict_types=1);

namespace Phil\PodcastBundle\Application;

use DateTimeImmutable;
use DateTimeZone;
use Phil\IpAnonymizer\Contract\IpAnonymizer;
use Phil\IpAnonymizer\IpAddress;
use Phil\PodcastBundle\Application\Contract\CrawlerDetector;
use Phil\PodcastBundle\Domain\Contract\DownloadLog;
use Phil\PodcastBundle\Domain\Enum\Refusal;
use Phil\PodcastBundle\Domain\Exception\InputRefused;
use Phil\PodcastBundle\Domain\Model\Episode;
use Phil\PodcastBundle\Domain\ValueObject\AudioFile;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Counts the downloads in the manner of the guidelines of the IAB: a listener — an address and a user agent — counts
 * once per episode and day, a request for less than a minute of audio does not count, nor does a robot that says it is
 * one. The address is never kept: a digest stands for it, whose salt is forgotten when the day ends. A day is a UTC
 * day, where the guidelines take any 24 hours.
 */
final readonly class Downloads
{
    /** The most another host may have counted in a day. */
    public const int MAX_CARRIED_OVER = 1_000_000_000;

    private const int MINUTE = 60_000;

    private const int MAX_USER_AGENT = 512;

    public function __construct(
        private DownloadLog $log,
        private ClockInterface $clock,
        private ?IpAnonymizer $anonymizer = null,
        private ?CrawlerDetector $crawlers = null,
        private ?LoggerInterface $logger = null,
    ) {
    }

    /**
     * Counts a request for the audio of an episode, when it counts. A failure is logged and never stops the listener.
     *
     * @param int $bytes how much of the file is asked for
     */
    public function record(Episode $episode, int $bytes, ?string $address, string $userAgent): bool
    {
        $audio = $episode->audio();

        if (!$this->anonymizer instanceof IpAnonymizer || !$audio instanceof AudioFile || !$this->isAMinute($audio, $bytes)) {
            return false;
        }

        $agent = substr($userAgent, 0, self::MAX_USER_AGENT);
        $ip = IpAddress::tryParse((string) $address);

        if (!$ip instanceof IpAddress || true === $this->crawlers?->isCrawler($agent)) {
            return false;
        }

        try {
            return $this->log->count($episode->id, $this->day($this->clock->now()), hash('sha256', $this->anonymizer->anonymize($ip)."\0".$agent));
        } catch (Throwable $throwable) {
            $this->logger?->error('A podcast download could not be counted.', ['exception' => $throwable]);

            return false;
        }
    }

    /**
     * Takes over what the former host of the podcast counted: day by day, or its whole total on one day, such as that of
     * the publication. Given again for the same day, a number replaces the one before; two days add up. The downloads
     * counted here are never changed.
     *
     * @param DateTimeImmutable $day its UTC day counts
     *
     * @throws InputRefused when the number is negative or past `MAX_CARRIED_OVER`
     */
    public function carryOver(Episode $episode, DateTimeImmutable $day, int $total): void
    {
        if ($total < 0 || $total > self::MAX_CARRIED_OVER) {
            throw InputRefused::because(Refusal::DownloadCount, ['%max%' => self::MAX_CARRIED_OVER]);
        }

        $this->log->carryOver($episode->id, $this->day($day), $total);
    }

    /**
     * @param list<string> $episodes
     *
     * @return array<string, int> by episode, 0 for one never downloaded
     */
    public function totals(array $episodes): array
    {
        return $this->log->totals($episodes) + array_fill_keys($episodes, 0);
    }

    /**
     * The downloads of an episode by UTC day, both days included; a day without one is left out.
     *
     * @return array<string, int> by date, `2027-04-10`
     */
    public function daily(string $episode, DateTimeImmutable $from, DateTimeImmutable $to): array
    {
        return $this->log->daily($episode, $this->day($from), $this->day($to));
    }

    /**
     * Deletes the digests of the days that ended; the counts stay.
     *
     * @return int how many
     */
    public function purge(): int
    {
        return $this->log->purge($this->day($this->clock->now()));
    }

    /**
     * Whether so many bytes hold a minute of the audio, or all of a shorter one.
     */
    private function isAMinute(AudioFile $audio, int $bytes): bool
    {
        return $bytes >= $audio->bytes || $bytes / $audio->bytes * $audio->duration >= self::MINUTE;
    }

    private function day(DateTimeImmutable $moment): string
    {
        return $moment->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d');
    }
}
