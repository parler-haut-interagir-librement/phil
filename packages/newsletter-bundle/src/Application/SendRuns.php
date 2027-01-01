<?php

declare(strict_types=1);

namespace Phil\NewsletterBundle\Application;

use DateInterval;
use DateTimeImmutable;
use Phil\NewsletterBundle\Application\Event\SendRunCompleted;
use Phil\NewsletterBundle\Application\Event\SendRunPaused;
use Phil\NewsletterBundle\Application\Event\SendRunResumed;
use Phil\NewsletterBundle\Application\Exception\NotFound;
use Phil\NewsletterBundle\Application\Exception\SendingBlocked;
use Phil\NewsletterBundle\Application\Message\SendCampaign;
use Phil\NewsletterBundle\Application\Message\SendDelivery;
use Phil\NewsletterBundle\Application\Sending\SenderProfiles;
use Phil\NewsletterBundle\Application\Sending\SendingCheck;
use Phil\NewsletterBundle\Domain\Contract\DeliveryRepository;
use Phil\NewsletterBundle\Domain\Contract\MailingListRepository;
use Phil\NewsletterBundle\Domain\Contract\SendRunRepository;
use Phil\NewsletterBundle\Domain\Contract\TemplateRepository;
use Phil\NewsletterBundle\Domain\Enum\PauseReason;
use Phil\NewsletterBundle\Domain\Enum\SendRunCounter;
use Phil\NewsletterBundle\Domain\Enum\SendRunStatus;
use Phil\NewsletterBundle\Domain\Exception\InvalidNewsletterValue;
use Phil\NewsletterBundle\Domain\Model\Campaign;
use Phil\NewsletterBundle\Domain\Model\Delivery;
use Phil\NewsletterBundle\Domain\Model\SendRun;
use Phil\NewsletterBundle\Domain\ValueObject\BreakerPolicy;
use Phil\NewsletterBundle\Domain\ValueObject\Layout;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;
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
     * @param BreakerPolicy|null      $breaker   `null` for no circuit breaker
     * @param SendingCheck|null       $check     `null` for no check before sending
     * @param TemplateRepository|null $templates `null` to keep no layout: each message then takes the template as it stands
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
        private ?TemplateRepository $templates = null,
        private ?LoggerInterface $logger = null,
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
     * The layout a campaign goes out with if it starts now, `null` when it names no template. Read once, then given to
     * the campaign to compare with its approval and to the run to keep: read again, it could be another.
     */
    public function layoutOf(Campaign $campaign): ?Layout
    {
        return null === $campaign->template || !$this->templates instanceof TemplateRepository ? null : Layout::of($this->templates->find($campaign->site, $campaign->template));
    }

    /**
     * Starts the next send run of a campaign, whose messages all take the layout given, whatever becomes of the template.
     *
     * @param Layout|null $layout what `layoutOf()` gave
     */
    public function start(Campaign $campaign, ?Layout $layout = null): SendRun
    {
        $number = \count($this->runs->ofCampaign($campaign->id)) + 1;
        $run = new SendRun(SendRun::idFor($campaign->id, $number), $campaign->id, $number, $this->clock->now(), $this->profileOf($campaign));
        $this->runs->create($run, $layout?->source);

        return $run;
    }

    /**
     * The send run that is still queuing the messages of a campaign; `null` when there is none, and one is to be started.
     */
    public function current(Campaign $campaign): ?SendRun
    {
        $last = array_last($this->runs->ofCampaign($campaign->id));

        return $last instanceof SendRun && !$last->queuedAt instanceof DateTimeImmutable && !$last->status->hasEnded() ? $last : null;
    }

    /**
     * The source of the layout the messages of a run take, empty for the house layout; `null` for a run that keeps none,
     * started before version 0.9.
     */
    public function layoutSource(string $runId): ?string
    {
        return $this->runs->layout($runId);
    }

    /**
     * Asks a worker again to queue the messages of the runs nobody seems to: the queue refused or lost the message that
     * asked for it. A run is asked for again every quarter of an hour at most, during the day it started: an older one is
     * left alone, since what it says may no longer be worth sending. A worker still at it is asked twice, and each
     * message still goes out once.
     *
     * @return int how many runs were asked for again
     */
    public function askForStalled(): int
    {
        $now = $this->clock->now();
        $before = $now->sub(new DateInterval('PT15M'));
        $asked = 0;

        foreach ($this->runs->stalled($now->sub(new DateInterval('PT24H')), $before) as $run) {
            if ($this->runs->askAgain($run->id, $before, $now)) {
                $this->bus->dispatch(new SendCampaign($run->campaignId, $run->id));
                ++$asked;
            }
        }

        return $asked;
    }

    /**
     * Closes as `interrupted` the messages a worker has been sending for more than an hour: it was stopped, and nobody
     * knows whether they left. They are not sent again, `sendInterrupted()` does it, but count as skipped, so that their
     * run ends. A worker that was only slow still writes what became of its message.
     *
     * @return int how many were closed, a page at most
     */
    public function closeInterrupted(): int
    {
        $now = $this->clock->now();
        $closed = $this->deliveries->interrupt($now->sub(new DateInterval('PT1H')), $now->sub(new DateInterval('PT24H')), self::PAGE);

        foreach (array_count_values(array_map(static fn (Delivery $delivery): string => $delivery->runId ?? '', $closed)) as $run => $count) {
            $runId = '' === $run ? null : $run;
            $this->logger?->warning('{count} messages of the send run {run} were left by a worker that stopped while sending them: they may have left, and are not sent again.', ['count' => $count, 'run' => $runId]);
            $this->record($runId, SendRunCounter::Skipped, $count);
        }

        return \count($closed);
    }

    /**
     * An operator sends the interrupted messages of a run again, with the same `Message-ID`: whoever received the first
     * may get a copy. Those of a paused run wait for it to resume. Called again, it asks again for what the queue lost.
     *
     * @return int how many were interrupted
     *
     * @throws NotFound               when there is no send run of that id
     * @throws InvalidNewsletterValue when the run is cancelled
     */
    public function sendInterrupted(string $runId): int
    {
        $run = $this->get($runId);

        if (SendRunStatus::Cancelled === $run->status) {
            throw InvalidNewsletterValue::because('The messages of a cancelled send run are not sent again.');
        }

        $requeued = $this->deliveries->requeueInterrupted($run->id);
        $this->runs->add($run->id, SendRunCounter::Skipped, -$requeued);

        if (SendRunStatus::Paused !== $run->status) {
            $this->queuePending($run->id);
        }

        return $requeued;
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
    public function record(?string $runId, SendRunCounter $counter, int $by = 1): void
    {
        if (null === $runId) {
            return;
        }

        $this->runs->add($runId, $counter, $by);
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

        if (!$run->queuedAt instanceof DateTimeImmutable) {
            // Nobody may be queuing the rest any more: too old, the run is not asked for by the schedule.
            $this->bus->dispatch(new SendCampaign($run->campaignId, $run->id));
        }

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
            $this->events->dispatch(new SendRunPaused(
                $run->id,
                $run->campaignId,
                $reason,
                $this->clock->now(),
                $run->sinceResume(SendRunCounter::Sent),
                $run->sinceResume(SendRunCounter::Failed),
                $run->sinceResume(SendRunCounter::Bounced),
                $run->sinceResume(SendRunCounter::Complained),
            ));
        }
    }
}
