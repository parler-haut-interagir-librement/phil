<?php

declare(strict_types=1);

namespace Phil\TermsBundle\Application\Handler;

use DateInterval;
use DateTimeZone;
use Phil\TermsBundle\Application\Contract\TermsNotifier;
use Phil\TermsBundle\Application\Outstanding;
use Phil\TermsBundle\Application\Policies;
use Phil\TermsBundle\Application\VersionCatalog;
use Phil\TermsBundle\Domain\Contract\ReminderLog;
use Phil\TermsBundle\Domain\ValueObject\PolicyVersion;
use Psr\Clock\ClockInterface;
use Throwable;

/**
 * Reminds, for each required policy, the members who will not be in order some days from now — they have not accepted
 * the version required then, a version taking effect by then, or their acceptance lapses by then — of the version to
 * accept, 500 members at a time.
 *
 * With a reminder log, a member is reminded of a version once a day of the site's time zone, however many times the
 * run is delivered: each batch is claimed before it is sent, and released when the notifier fails, so that the retry
 * sends it. The run then forgets the days before.
 */
final readonly class SendTermsRemindersHandler
{
    public function __construct(
        private Policies $policies,
        private VersionCatalog $catalog,
        private Outstanding $outstanding,
        private TermsNotifier $notifier,
        private ClockInterface $clock,
        private int $daysAhead = 14,
        private ?ReminderLog $log = null,
        private string $timezone = 'UTC',
    ) {
    }

    public function __invoke(): void
    {
        $now = $this->clock->now();
        $today = $now->setTimezone(new DateTimeZone($this->timezone))->format('Y-m-d');
        $then = $now->add(new DateInterval('P'.$this->daysAhead.'D'));

        foreach ($this->policies->required() as $policy) {
            $version = $this->catalog->inForce($policy->key, $then);

            if (!$version instanceof PolicyVersion) {
                continue;
            }

            $batch = [];

            foreach ($this->outstanding->at($policy->key, $then) as $member) {
                $batch[] = $member;

                if (Outstanding::BATCH === \count($batch)) {
                    $this->remind($policy->key, $version->number, $batch, $today);
                    $batch = [];
                }
            }

            if ([] !== $batch) {
                $this->remind($policy->key, $version->number, $batch, $today);
            }
        }

        $this->log?->forgetBefore($today);
    }

    /**
     * @param non-empty-list<string> $batch
     */
    private function remind(string $policy, int $version, array $batch, string $today): void
    {
        $members = $this->log?->claim($policy, $version, $batch, $today) ?? $batch;

        if ([] === $members) {
            return;
        }

        try {
            $this->notifier->remind($policy, $version, $members);
        } catch (Throwable $throwable) {
            $this->log?->release($policy, $version, $members, $today);

            throw $throwable;
        }
    }
}
