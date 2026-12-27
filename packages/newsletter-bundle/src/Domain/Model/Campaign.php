<?php

declare(strict_types=1);

namespace Phil\NewsletterBundle\Domain\Model;

use DateTimeImmutable;
use Phil\NewsletterBundle\Domain\Enum\CampaignStatus;
use Phil\NewsletterBundle\Domain\Enum\ClickTracking;
use Phil\NewsletterBundle\Domain\Exception\InvalidNewsletterValue;
use Phil\NewsletterBundle\Domain\ValueObject\CampaignApproval;
use Phil\NewsletterBundle\Domain\ValueObject\Layout;
use Phil\NewsletterBundle\Domain\ValueObject\Site;

/**
 * One message sent to a list, or to a segment of it: its subject, its preheader, its body in Markdown, the template
 * that lays it out, the sender profile it goes out with, and how its clicks are counted.
 *
 * It is edited while it is a draft, approved, scheduled, then sent once; a draft or a scheduled campaign may be
 * cancelled. An edit withdraws its approval, and so in effect does a change of the template it names: what goes out is
 * what was approved.
 */
final class Campaign
{
    /**
     * The most a body holds, in bytes: it is laid out again for each recipient.
     */
    public const int MAX_BODY_BYTES = 262_144;

    public private(set) CampaignStatus $status = CampaignStatus::Draft;

    public private(set) ?DateTimeImmutable $scheduledAt = null;

    public private(set) ?DateTimeImmutable $sentAt = null;

    public private(set) ?CampaignApproval $approval = null;

    /** @var list<string> the user identifiers of who edited it, each once, which the four-eyes rule compares to the approver's */
    public private(set) array $editors = [];

    /**
     * @param string|null $author the user identifier of who wrote it, which the four-eyes rule compares to the approver's
     */
    public function __construct(
        public readonly string $id,
        public readonly Site $site,
        public readonly string $listId,
        public private(set) string $subject,
        public private(set) string $body,
        public private(set) string $preheader = '',
        public private(set) ?string $segment = null,
        public private(set) ?string $template = null,
        public private(set) ?string $senderProfile = null,
        public private(set) ClickTracking $clickTracking = ClickTracking::Aggregate,
        public readonly ?string $author = null,
    ) {
        $this->checkSubject($subject);
        $this->checkBody($body);

        $this->checkWriter('author', $author);
    }

    /**
     * Restores a campaign as a store keeps it.
     *
     * @param list<string> $editors
     */
    public static function restore(self $campaign, CampaignStatus $status, ?DateTimeImmutable $scheduledAt, ?DateTimeImmutable $sentAt, ?CampaignApproval $approval = null, array $editors = []): self
    {
        $campaign->status = $status;
        $campaign->scheduledAt = $scheduledAt;
        $campaign->sentAt = $sentAt;
        $campaign->approval = $approval;
        $campaign->editors = $editors;

        return $campaign;
    }

    /**
     * @param string|null $editor the user identifier of who edits it: under the four-eyes rule, they no longer approve it;
     *                            without one, nothing says who did
     *
     * @throws InvalidNewsletterValue when the campaign is not a draft, or a value is refused
     */
    public function edit(string $subject, string $body, string $preheader, ?string $segment, ?string $template, ?string $senderProfile, ClickTracking $clickTracking, ?string $editor = null): void
    {
        if (CampaignStatus::Draft !== $this->status) {
            throw InvalidNewsletterValue::because('Only a draft campaign is edited.');
        }

        $this->checkSubject($subject);
        $this->checkWriter('editor', $editor);
        $this->checkBody($body);
        $this->subject = $subject;
        $this->body = $body;
        $this->preheader = $preheader;
        $this->segment = $segment;
        $this->template = $template;
        $this->senderProfile = $senderProfile;
        $this->clickTracking = $clickTracking;
        $this->approval = null;

        if (null !== $editor && !\in_array($editor, $this->editors, true)) {
            $this->editors[] = $editor;
        }
    }

    /**
     * Approves the campaign for sending, as it stands.
     *
     * @param bool        $fourEyes whether the approver must be someone who neither wrote nor edited it; a campaign
     *                              without an author is then never approved
     * @param Layout|null $layout   the layout it names, `null` when it names none
     *
     * @throws InvalidNewsletterValue when the campaign is neither a draft nor scheduled, or the four-eyes rule refuses the approver
     */
    public function approve(string $approver, DateTimeImmutable $at, bool $fourEyes, ?Layout $layout = null): void
    {
        $this->expect([CampaignStatus::Draft, CampaignStatus::Scheduled], 'approved');

        if ($fourEyes && (null === $this->author || $this->wasWrittenBy($approver))) {
            throw InvalidNewsletterValue::because('Under the four-eyes rule, a campaign is approved by someone who neither wrote nor edited it.');
        }

        $this->approval = new CampaignApproval($approver, $at, $layout?->fingerprint());
    }

    /**
     * Whether a user wrote the campaign or edited it since. The spaces that end an identifier are left out, since
     * MySQL's `utf8mb4_bin` keeps one of two editors that differ by them only.
     */
    public function wasWrittenBy(string $user): bool
    {
        $user = rtrim($user, ' ');

        return array_any([$this->author, ...$this->editors], static fn (?string $writer): bool => null !== $writer && $user === rtrim($writer, ' '));
    }

    public function withdrawApproval(): void
    {
        $this->expect([CampaignStatus::Draft, CampaignStatus::Scheduled], 'withdrawn from approval');
        $this->approval = null;
    }

    public function isApproved(): bool
    {
        return $this->approval instanceof CampaignApproval;
    }

    /**
     * Whether it is approved with this layout, `null` when it names none: a template changed, added or removed since the
     * approval asks for another.
     */
    public function isApprovedWith(?Layout $layout): bool
    {
        return $this->approval instanceof CampaignApproval && $this->approval->layout === $layout?->fingerprint();
    }

    public function schedule(DateTimeImmutable $at): void
    {
        $this->expect([CampaignStatus::Draft, CampaignStatus::Scheduled], 'scheduled');
        $this->status = CampaignStatus::Scheduled;
        $this->scheduledAt = $at;
    }

    /**
     * @param bool        $approvalRequired whether the campaign is sent only once approved
     * @param Layout|null $layout           the layout it goes out with, `null` when it names none
     *
     * @throws InvalidNewsletterValue when the campaign is neither a draft nor scheduled, awaits its approval, or was
     *                                approved with another layout
     */
    public function start(bool $approvalRequired = true, ?Layout $layout = null): void
    {
        $this->expect([CampaignStatus::Draft, CampaignStatus::Scheduled], 'sent');

        if ($approvalRequired && !$this->isApproved()) {
            throw InvalidNewsletterValue::because('A campaign is sent once it is approved.');
        }

        if ($approvalRequired && !$this->isApprovedWith($layout)) {
            throw InvalidNewsletterValue::because('The template of the campaign changed since its approval: it is sent once it is approved again.');
        }

        $this->status = CampaignStatus::Sending;
    }

    public function finish(DateTimeImmutable $now): void
    {
        $this->expect([CampaignStatus::Sending], 'finished');
        $this->status = CampaignStatus::Sent;
        $this->sentAt = $now;
    }

    public function cancel(): void
    {
        $this->expect([CampaignStatus::Draft, CampaignStatus::Scheduled], 'cancelled');
        $this->status = CampaignStatus::Cancelled;
    }

    /**
     * @param list<CampaignStatus> $allowed
     */
    private function expect(array $allowed, string $what): void
    {
        if (!\in_array($this->status, $allowed, true)) {
            throw InvalidNewsletterValue::because(\sprintf('A campaign that is %s cannot be %s.', $this->status->value, $what));
        }
    }

    private function checkWriter(string $who, ?string $user): void
    {
        if (null !== $user && ('' === trim($user) || mb_strlen($user) > 191)) {
            throw InvalidNewsletterValue::because(\sprintf('The %s of a campaign is not blank and holds at most 191 characters.', $who));
        }
    }

    private function checkBody(string $body): void
    {
        if (\strlen($body) > self::MAX_BODY_BYTES) {
            throw InvalidNewsletterValue::because(\sprintf('The body of a campaign holds at most %d bytes.', self::MAX_BODY_BYTES));
        }
    }

    private function checkSubject(string $subject): void
    {
        if ('' === trim($subject) || mb_strlen($subject) > 200 || 1 === preg_match('/[\x00-\x1F\x7F]/', $subject)) {
            throw InvalidNewsletterValue::because('The subject of a campaign is not blank, holds at most 200 characters and no control character.');
        }
    }
}
