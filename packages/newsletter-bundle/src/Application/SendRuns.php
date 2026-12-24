<?php

declare(strict_types=1);

namespace Phil\NewsletterBundle\Application;

use DateTimeImmutable;
use Phil\NewsletterBundle\Application\Event\SendRunCompleted;
use Phil\NewsletterBundle\Application\Event\SendRunPaused;
use Phil\NewsletterBundle\Application\Event\SendRunResumed;
use Phil\NewsletterBundle\Application\Exception\NotFound;
use Phil\NewsletterBundle\Application\Exception\SendingBlocked;
use Phil\NewsletterBundle\Application\Message\SendDelivery;
use Phil\NewsletterBundle\Application\Sending\SenderProfiles;
use Phil\NewsletterBundle\Application\Sending\SendingCheck;
use Phil\NewsletterBundle\Domain\Contract\DeliveryRepository;
use Phil\NewsletterBundle\Domain\Contract\MailingListRepository;
use Phil\NewsletterBundle\Domain\Contract\SendRunRepository;
use Phil\NewsletterBundle\Domain\Enum\PauseReason;
use Phil\NewsletterBundle\Domain\Enum\SendRunCounter;
use Phil\NewsletterBundle\Domain\Enum\SendRunStatus;
use Phil\NewsletterBundle\Domain\Exception\InvalidNewsletterValue;
use Phil\NewsletterBundle\Domain\Model\Campaign;
use Phil\NewsletterBundle\Domain\Model\SendRun;
use Phil\NewsletterBundle\Domain\ValueObject\BreakerPolicy;
use Psr\Clock\ClockInterface;
use Symfony\Component\Messenger\BatchDispatcher;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

/**
 * The send runs of campaigns: one per attempt at sending, its counts as its messages go out, and its circuit breaker.
 *
 * Each count a worker adds is read back with the run: past a threshold of the breaker, the run is paused and
 * `SendRunPaused` dispatched; once every message it queued was sent or skipped, it is completed. A paused run sends
 * nothing until an operator resumes it, which queues again what it holds; there is no automatic resumption. A run whose
 * sender profile fails the check before sending is paused before its first message.
 */
final readonly class SendRuns
{
    /** The deliveries queued at a time, in one batch of messages: when a campaign is sent and when a run is resumed. */
    public const int PAGE = 500;

    /**
     * @param BreakerPolicy|null $breaker `null` for no circuit breaker
     * @param SendingCheck|null  $check   `null` for no check before sending
     */
    public function __construct(
        private SendRunRepository $runs,
        private DeliveryRepository $deliveries,
        private MessageBusInterface $bus,
        private EventDispatcherInterface $events,
        private ClockInterface $clock,
        private ?BreakerPolicy $breaker = new BreakerPolicy(),
        private ?SendingCheck $check = null,
        private ?MailingListRepository $lists = null,
        private ?SenderProfiles $profiles = null,
    ) {
    }

    /**
     * @throws NotFound when there is no send run of that id
     */
    public function get(string $id): SendRun
    {
        return $this->runs->get($id) ?? throw NotFound::of('send run', $id);
    }

    public function find(string $id): ?SendRun
    {
        return $this->runs->get($id);
    }

    /**
     * @return list<SendRun> the send runs of a campaign, by number
     */
    public function ofCampaign(string $campaignId): array
    {
        return $this->runs->ofCampaign($campaignId);
    }

    /**
     * Starts the next send run of a campaign.
     */
    public function start(Campaign $campaign): SendRun
    {
        return $this->next($campaign, \count($this->runs->ofCampaign($campaign->id)) + 1);
    }

    /**
     * The send run that queues the messages of a campaign: its last one while it is still queuing them, else a new one.
     */
    public function current(Campaign $campaign): SendRun
    {
        $runs = $this->runs->ofCampaign($campaign->id);
        $last = array_last($runs);

        if ($last instanceof SendRun && !$last->queuedAt instanceof DateTimeImmutable && !$last->status->hasEnded()) {
            return $last;
        }

        return $this->next($campaign, \count($runs) + 1);
    }

    /**
     * Where the run of a delivery stands; `null` for a delivery of no run.
     */
    public function status(?string $runId): ?SendRunStatus
    {
        return null === $runId ? null : $this->runs->get($runId)?->status;
    }

    /**
     * Pauses a run about to queue its messages when its sender profile may not send: the messages queued after are
     * held, as those of any paused run.
     *
     * @throws NotFound when the sender profile of the campaign is not configured
     */
    public function holdUnlessSendable(SendRun $run): void
    {
        $reason = SendRunStatus::Running === $run->status ? $this->check?->run($run)->blockedBy : null;

        if ($reason instanceof PauseReason) {
            $this->pauseFor($run, $reason);
        }
    }

    /**
     * Every message of the run is queued: keeps how many, then completes the run if each was already sent or skipped.
     */
    public function queuedAll(string $runId): void
    {
        $run = $this->get($runId);
        $run->queuedAll($this->deliveries->countOfRun($runId), $this->clock->now());

        $this->runs->queuedAll($run);
        $this->settle($run);
    }

    /**
     * Counts what became of a message of the run, then reads the run back: past a threshold of the breaker it is
     * paused, and once each of its messages was sent or skipped it is completed. A message of no run is not counted.
     */
    public function record(?string $runId, SendRunCounter $counter): void
    {
        if (null === $runId) {
            return;
        }

        $this->runs->add($runId, $counter);
        $run = $this->runs->get($runId);

        if ($run instanceof SendRun) {
            $this->settle($run);
        }
    }

    /**
     * An operator pauses a running send run.
     *
     * @throws NotFound               when there is no send run of that id
     * @throws InvalidNewsletterValue when the run is not running
     */
    public function pause(string $runId): void
    {
        $run = $this->get($runId);
        $this->pauseFor($run, PauseReason::Operator);
    }

    /**
     * An operator resumes a paused send run: what it holds is queued again, and the circuit breaker counts from here.
     * The identity, SPF, DKIM and DMARC of its sender profile are checked again first; its complaints are not, the
     * operator who resumes the run having judged them.
     *
     * @throws NotFound               when there is no send run of that id
     * @throws SendingBlocked         when its sender profile does not say who sends, or its SPF, DKIM or DMARC fails
     * @throws InvalidNewsletterValue when the run is not paused
     */
    public function resume(string $runId): void
    {
        $run = $this->get($runId);
        $run->resume();

        $verdict = $this->check?->run($run);

        if (PauseReason::Identification === $verdict?->blockedBy) {
            throw SendingBlocked::unidentified($verdict);
        }

        if (PauseReason::Authentication === $verdict?->blockedBy) {
            throw SendingBlocked::unauthenticated($verdict);
        }

        if (!$this->runs->transition($run, SendRunStatus::Paused)) {
            return;
        }

        $this->events->dispatch(new SendRunResumed($run->id, $run->campaignId, $this->clock->now()));
        $this->queuePending($run->id);
        $this->settle($run);
    }

    /**
     * Queues again, by batches of a page, the messages of the deliveries of a run still to send, queued or failed: a
     * message queued twice is sent once, its delivery claimed by the first worker.
     */
    public function queuePending(string $runId): void
    {
        $batches = new BatchDispatcher($this->bus);
        $after = null;

        do {
            $ids = $this->deliveries->pendingOfRun($runId, $after, self::PAGE);
            $batches->dispatch(array_map(static fn (string $id): SendDelivery => new SendDelivery($id), $ids));
            $after = array_last($ids);
        } while (self::PAGE === \count($ids));
    }

    /**
     * An operator cancels a running or paused send run: what it had not sent is skipped.
     *
     * @throws NotFound               when there is no send run of that id
     * @throws InvalidNewsletterValue when the run has ended
     */
    public function cancel(string $runId): void
    {
        $run = $this->get($runId);
        $from = $run->status;
        $run->cancel($this->clock->now());

        if ($this->runs->transition($run, $from)) {
            $this->runs->add($run->id, SendRunCounter::Skipped, $this->deliveries->skipPendingOfRun($run->id));
        }
    }

    private function next(Campaign $campaign, int $number): SendRun
    {
        $run = new SendRun(SendRun::idFor($campaign->id, $number), $campaign->id, $number, $this->clock->now(), $this->profileOf($campaign));
        $this->runs->create($run);

        return $run;
    }

    /**
     * The default profile is kept by its name too: a list that names another one later would otherwise take the run
     * along.
     */
    private function profileOf(Campaign $campaign): ?string
    {
        if (null !== $campaign->senderProfile || !$this->lists instanceof MailingListRepository || !$this->profiles instanceof SenderProfiles) {
            return $campaign->senderProfile;
        }

        return $this->lists->get($campaign->listId)->senderProfile ?? $this->profiles->get(null)->name;
    }

    private function settle(SendRun $run): void
    {
        if (SendRunStatus::Running !== $run->status) {
            return;
        }

        $reason = $this->breaker?->tripped($run);

        if ($reason instanceof PauseReason) {
            $this->pauseFor($run, $reason);

            return;
        }

        if ($run->isDone()) {
            $run->complete($this->clock->now());

            if ($this->runs->transition($run, SendRunStatus::Running)) {
                $this->events->dispatch(new SendRunCompleted($run->id, $run->campaignId, $this->clock->now()));
            }
        }
    }

    private function pauseFor(SendRun $run, PauseReason $reason): void
    {
        $run->pause($reason, $this->clock->now());

        if ($this->runs->transition($run, SendRunStatus::Running)) {
            $this->events->dispatch(new SendRunPaused($run->id, $run->campaignId, $reason, $this->clock->now()));
        }
    }
}
