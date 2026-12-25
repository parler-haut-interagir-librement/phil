<?php

declare(strict_types=1);

namespace Phil\NewsletterBundle\Application\Handler;

use Phil\NewsletterBundle\Application\Contract\SegmentResolver;
use Phil\NewsletterBundle\Application\Message\SendCampaign;
use Phil\NewsletterBundle\Application\Message\SendDelivery;
use Phil\NewsletterBundle\Application\SendRuns;
use Phil\NewsletterBundle\Domain\Contract\CampaignRepository;
use Phil\NewsletterBundle\Domain\Contract\DeliveryRepository;
use Phil\NewsletterBundle\Domain\Enum\CampaignStatus;
use Phil\NewsletterBundle\Domain\Enum\SendRunStatus;
use Phil\NewsletterBundle\Domain\Model\Campaign;
use Phil\NewsletterBundle\Domain\Model\Delivery;
use Phil\NewsletterBundle\Domain\Model\SendRun;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Symfony\Component\Messenger\BatchDispatcher;
use Symfony\Component\Messenger\MessageBusInterface;

/**
 * Queues the messages of a campaign under its send run: one delivery per recipient the segment resolver gives, created
 * once — its id is drawn from the campaign and the subscriber, so that no run sends twice to one recipient —, and a
 * `SendDelivery` for each new one. The messages leave by batches of `SendRuns::PAGE`, through Messenger's
 * `BatchDispatcher`: a transport that sends several messages at once (Doctrine, Redis, AMQP, SQS) needs one request per
 * batch instead of one per recipient. The campaign is sent once every delivery is queued, and the run knows how many it
 * holds; handling the message again once it is sent queues nothing. A new attempt at a run still queuing, after a batch
 * the transport refused, first queues again the deliveries of the run still to send: their messages may never have
 * left, and the claim of `SendDeliveryHandler` sends twice-queued ones once. A campaign that awaits its approval is not
 * started, and one whose sender profile fails the check before sending has its run paused first: its messages are queued
 * and held.
 */
#[AsMessageHandler]
final readonly class SendCampaignHandler
{
    public function __construct(
        private CampaignRepository $campaigns,
        private DeliveryRepository $deliveries,
        private SegmentResolver $recipients,
        private MessageBusInterface $bus,
        private ClockInterface $clock,
        private SendRuns $runs,
        private bool $approvalRequired = true,
        private ?LoggerInterface $logger = null,
    ) {
    }

    public function __invoke(SendCampaign $message): void
    {
        $campaign = $this->campaigns->get($message->campaignId);

        if (!$campaign instanceof Campaign) {
            return;
        }

        $run = $this->runOf($campaign, $message->runId);

        if (!$run instanceof SendRun) {
            return;
        }

        $now = $this->clock->now();

        if (SendRunStatus::Cancelled !== $run->status) {
            $this->runs->holdUnlessSendable($run);
            // A new attempt finds the deliveries an earlier one created, whose messages a refused batch may have lost.
            $this->runs->queuePending($run->id);
            $batches = new BatchDispatcher($this->bus);
            $messages = [];

            foreach ($this->recipients->recipients($campaign, $now) as $subscriberId) {
                $delivery = new Delivery(Delivery::idFor($campaign->id, $subscriberId), $subscriberId, $campaign->id, null, $now, $run->id);

                if ($this->deliveries->create($delivery)) {
                    $messages[] = new SendDelivery($delivery->id);
                }

                if (SendRuns::PAGE === \count($messages)) {
                    $batches->dispatch($messages);
                    $messages = [];
                }
            }

            if ([] !== $messages) {
                $batches->dispatch($messages);
            }

            $this->runs->queuedAll($run->id);
        }

        $campaign->finish($this->clock->now());
        $this->campaigns->save($campaign);
    }

    /**
     * The run that queues the messages of the campaign, started when there is none; `null` when the campaign is not to
     * be sent. A run already started keeps the layout that was approved: only a new one compares it.
     */
    private function runOf(Campaign $campaign, ?string $runId): ?SendRun
    {
        if (CampaignStatus::Sending === $campaign->status) {
            $run = (null === $runId ? null : $this->runs->find($runId)) ?? $this->runs->current($campaign);

            if ($run instanceof SendRun) {
                return $run;
            }
        } elseif (!\in_array($campaign->status, [CampaignStatus::Draft, CampaignStatus::Scheduled], true)) {
            return null;
        }

        $layout = $this->runs->layoutOf($campaign);

        if ($this->approvalRequired && !$campaign->isApprovedWith($layout)) {
            $this->logger?->error('The campaign {campaign} is not sent: it awaits its approval, or its template changed since.', ['campaign' => $campaign->id]);

            return null;
        }

        $run = $this->runs->start($campaign, $layout);

        if (CampaignStatus::Sending !== $campaign->status) {
            $campaign->start($this->approvalRequired, $layout);
            $this->campaigns->save($campaign);
        }

        return $run;
    }
}
