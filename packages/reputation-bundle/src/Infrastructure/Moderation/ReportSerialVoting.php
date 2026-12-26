<?php

declare(strict_types=1);

namespace Phil\ReputationBundle\Infrastructure\Moderation;

use Phil\ModerationBundle\Application\Reports;
use Phil\ModerationBundle\Domain\Status\ReportSource;
use Phil\ModerationBundle\Domain\ValueObject\TargetReference;
use Phil\Reputation\Event\SerialVotingDetected;
use Psr\Log\LoggerInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use Throwable;

/**
 * Puts a peer who voted in series in the queue of phil/moderation-bundle, for a person to decide: nothing is sanctioned
 * here. The report names the peer, not the member they recognized.
 *
 * Its source is the one of the watched words, the only one a statement of reasons describes as an automated detection.
 */
final readonly class ReportSerialVoting
{
    /**
     * @param string $type   the target type under which the application registered its members in the moderation
     * @param string $reason a reason of the moderation's catalogue
     * @param string $locale the language the moderators read
     */
    public function __construct(
        private Reports $reports,
        private TranslatorInterface $translator,
        private string $type,
        private string $reason,
        private string $locale,
        private ?LoggerInterface $logger = null,
    ) {
    }

    public function __invoke(SerialVotingDetected $event): void
    {
        $comment = $this->translator->trans('moderation.serial_votes', ['%count%' => $event->recognitions, '%day%' => $event->day], 'phil_reputation', $this->locale);

        try {
            $this->reports->flag(TargetReference::of($this->type, $event->by), ReportSource::WatchedWords, $this->reason, null, $comment);
        } catch (Throwable $throwable) {
            // The votes are annulled already, and stay on the page of the serial votes.
            $this->logger?->error('Serial voting was not reported to the moderation.', ['exception' => $throwable]);
        }
    }
}
