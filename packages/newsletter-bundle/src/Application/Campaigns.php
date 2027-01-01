<?php

declare(strict_types=1);

namespace Phil\NewsletterBundle\Application;

use DateTimeImmutable;
use Phil\NewsletterBundle\Application\Event\CampaignApproved;
use Phil\NewsletterBundle\Application\Exception\ApprovalRefused;
use Phil\NewsletterBundle\Application\Exception\NotFound;
use Phil\NewsletterBundle\Application\Exception\SiteWithoutBaseUrl;
use Phil\NewsletterBundle\Application\Message\SendCampaign;
use Phil\NewsletterBundle\Domain\Contract\CampaignRepository;
use Phil\NewsletterBundle\Domain\Contract\DeliveryRepository;
use Phil\NewsletterBundle\Domain\Contract\EngagementRepository;
use Phil\NewsletterBundle\Domain\Exception\InvalidNewsletterValue;
use Phil\NewsletterBundle\Domain\Model\Campaign;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

/**
 * Approving a campaign, sending it now or later under a send run, cancelling it, and what it gave: its deliveries by
 * state and its clicks by link.
 *
 * Under the approval policy, a campaign is sent once a user of the approving role approved it; with the four-eyes rule,
 * that user neither wrote nor edited it. The approval holds for the template as it stood: one changed since asks for
 * another. A scheduled campaign whose time has come waits for its approval.
 */
final readonly class Campaigns
{
    public function __construct(
        private CampaignRepository $campaigns,
        private DeliveryRepository $deliveries,
        private EngagementRepository $engagement,
        private MessageBusInterface $bus,
        private ClockInterface $clock,
        private SendRuns $runs,
        private ApprovalPolicy $approval = new ApprovalPolicy(),
        private ?AuthorizationCheckerInterface $authorization = null,
        private ?TokenStorageInterface $tokens = null,
        private ?EventDispatcherInterface $events = null,
        private ?NewsletterUrls $urls = null,
        private ?LoggerInterface $logger = null,
    ) {
    }

    public function get(string $id): Campaign
    {
        return $this->campaigns->get($id) ?? throw NotFound::of('campaign', $id);
    }

    /**
     * The signed-in user approves the campaign, as it stands, for sending.
     *
     * @throws ApprovalRefused        when the user lacks the approving role, is not signed in, or wrote or edited it under the four-eyes rule
     * @throws InvalidNewsletterValue when the campaign is neither a draft nor scheduled
     */
    public function approve(Campaign $campaign): void
    {
        if (true !== $this->authorization?->isGranted($this->approval->role)) {
            throw ApprovalRefused::notGranted($this->approval->role);
        }

        $approver = $this->tokens?->getToken()?->getUserIdentifier() ?? '';

        if ('' === $approver) {
            throw ApprovalRefused::anonymous();
        }

        if ($this->approval->fourEyes && (null === $campaign->author || $campaign->wasWrittenBy($approver))) {
            throw ApprovalRefused::fourEyes();
        }

        $now = $this->clock->now();
        $campaign->approve($approver, $now, $this->approval->fourEyes, $this->runs->layoutOf($campaign));
        $this->campaigns->save($campaign);
        $this->events?->dispatch(new CampaignApproved($campaign->id, $now));
    }

    public function withdrawApproval(Campaign $campaign): void
    {
        $campaign->withdrawApproval();
        $this->campaigns->save($campaign);
    }

    /**
     * Starts a send run of the campaign and asks a worker to queue its messages.
     *
     * @throws InvalidNewsletterValue when the campaign is neither a draft nor scheduled, awaits its approval, or its
     *                                template changed since
     * @throws SiteWithoutBaseUrl     when the site of the campaign has no base address
     */
    public function sendNow(Campaign $campaign): void
    {
        $this->urls?->baseUrl($campaign->site);
        $layout = $this->runs->layoutOf($campaign);
        $campaign->start($this->approval->required, $layout);
        // Before the campaign is kept as being sent, which only a run can finish.
        $run = $this->runs->start($campaign, $layout);
        $this->campaigns->save($campaign);
        $this->bus->dispatch(new SendCampaign($campaign->id, $run->id));
    }

    /**
     * @throws SiteWithoutBaseUrl when the site of the campaign has no base address
     */
    public function schedule(Campaign $campaign, DateTimeImmutable $at): void
    {
        $this->urls?->baseUrl($campaign->site);
        $campaign->schedule($at);
        $this->campaigns->save($campaign);
    }

    public function cancel(Campaign $campaign): void
    {
        $campaign->cancel();
        $this->campaigns->save($campaign);
    }

    /**
     * Starts the scheduled campaigns whose time has come, once approved. One of a site without a base address, or whose
     * template changed since its approval, stays scheduled and is logged: thrown, it would hold back the campaigns due
     * after it.
     *
     * @return int how many were started
     */
    public function startDue(): int
    {
        $started = 0;

        foreach ($this->campaigns->due($this->clock->now()) as $campaign) {
            if ($this->approval->required && !$campaign->isApproved()) {
                continue;
            }

            try {
                $this->sendNow($campaign);
                ++$started;
            } catch (SiteWithoutBaseUrl|InvalidNewsletterValue $refusal) {
                $this->logger?->error('The scheduled campaign {campaign} is not started: {reason}', ['campaign' => $campaign->id, 'reason' => $refusal->getMessage()]);
            }
        }

        return $started;
    }

    /**
     * Asks again for the campaigns whose messages nobody queues, as `SendRuns::askForStalled()` says.
     *
     * @return int how many were asked for again
     */
    public function askForStalled(): int
    {
        return $this->runs->askForStalled();
    }

    /**
     * Closes the messages whose worker stopped while sending them, as `SendRuns::closeInterrupted()` says.
     *
     * @return int how many were closed
     */
    public function closeInterrupted(): int
    {
        return $this->runs->closeInterrupted();
    }

    /**
     * @return array{deliveries: array<string, int>, clicks: array<int, int>}
     */
    public function results(string $campaignId): array
    {
        return ['deliveries' => $this->deliveries->countByStatus($campaignId), 'clicks' => $this->engagement->clicks($campaignId)];
    }
}
