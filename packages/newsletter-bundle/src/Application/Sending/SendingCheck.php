<?php

declare(strict_types=1);

namespace Phil\NewsletterBundle\Application\Sending;

use DateInterval;
use Phil\MailAuthCheck\MailAuthCheck;
use Phil\MailAuthCheck\Report;
use Phil\MailAuthCheck\SenderProfile as MailAuthProfile;
use Phil\NewsletterBundle\Application\Exception\NotFound;
use Phil\NewsletterBundle\Domain\Contract\CampaignRepository;
use Phil\NewsletterBundle\Domain\Contract\MailingListRepository;
use Phil\NewsletterBundle\Domain\Contract\SendRunRepository;
use Phil\NewsletterBundle\Domain\Enum\PauseReason;
use Phil\NewsletterBundle\Domain\Enum\SendRunCounter;
use Phil\NewsletterBundle\Domain\Model\Campaign;
use Phil\NewsletterBundle\Domain\Model\SendRun;
use Phil\NewsletterBundle\Domain\ValueObject\ComplaintLimit;
use Phil\NewsletterBundle\Domain\ValueObject\SenderIdentity;
use Psr\Clock\ClockInterface;

/**
 * Whether a sender profile may start a campaign: it says who sends, the SPF, DKIM and DMARC of its domain pass and
 * align, and the share of its recent messages reported as spam is under the limit. A DNS lookup that fails blocks the
 * profile as a missing
 * record does: mail sent unchecked costs a reputation, mail held costs a resumption.
 *
 * Each check asks the DNS again, so that a record just fixed is seen at once.
 */
final readonly class SendingCheck
{
    /**
     * @param ?MailAuthCheck  $authentication `null` not to read the DNS
     * @param ?ComplaintLimit $complaints     `null` for no limit
     */
    public function __construct(
        private CampaignRepository $campaigns,
        private MailingListRepository $lists,
        private SenderProfiles $profiles,
        private SendRunRepository $runs,
        private ClockInterface $clock,
        private ?MailAuthCheck $authentication = new MailAuthCheck(),
        private ?ComplaintLimit $complaints = new ComplaintLimit(),
    ) {
    }

    /**
     * The verdict on the profile a campaign goes out with.
     *
     * @throws NotFound when there is no campaign of that id, or its profile is not configured
     */
    public function campaign(string $campaignId): SendingVerdict
    {
        $campaign = $this->campaigns->get($campaignId);

        if (!$campaign instanceof Campaign) {
            throw NotFound::of('campaign', $campaignId);
        }

        return $this->profile($campaign->senderProfile ?? $this->lists->get($campaign->listId)?->senderProfile);
    }

    /**
     * The verdict on the profile a send run keeps; that of its campaign for a run that keeps none.
     *
     * @throws NotFound when the profile is not configured, or there is no campaign of a run that keeps no profile
     */
    public function run(SendRun $run): SendingVerdict
    {
        return null === $run->senderProfile ? $this->campaign($run->campaignId) : $this->profile($run->senderProfile);
    }

    /**
     * The verdict on a profile, by its name; the default one for `null`.
     *
     * @throws NotFound when the profile is not configured
     */
    public function profile(?string $name): SendingVerdict
    {
        $profile = $this->profiles->get($name);
        $report = $this->authentication?->check(new MailAuthProfile(
            $profile->domain(),
            $profile->returnPathDomain,
            $profile->dkimSelectors,
            $profile->spfIncludes,
            bulk: true,
        ));
        $sent = 0;
        $complained = 0;

        if ($this->complaints instanceof ComplaintLimit) {
            $since = $this->clock->now()->sub(new DateInterval('P'.$this->complaints->days.'D'));
            $sent = $this->runs->totalOfProfile($profile->name, SendRunCounter::Sent, $since);
            $complained = $this->runs->totalOfProfile($profile->name, SendRunCounter::Complained, $since);
        }

        return new SendingVerdict($profile->name, match (true) {
            !$profile->identity instanceof SenderIdentity => PauseReason::Identification,
            $report instanceof Report && !$report->canSend() => PauseReason::Authentication,
            true === $this->complaints?->isExceeded($sent, $complained) => PauseReason::Complaints,
            default => null,
        }, $report->findings ?? [], $sent, $complained);
    }
}
