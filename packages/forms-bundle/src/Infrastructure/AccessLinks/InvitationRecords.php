<?php

declare(strict_types=1);

namespace Phil\FormsBundle\Infrastructure\AccessLinks;

use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use Override;
use Phil\AccessLinks\Contract\ErasableInvitations;
use Phil\AccessLinks\Invitation;
use Phil\FormsBundle\Application\Contract\LinkRecords;
use Phil\FormsBundle\Domain\Model\Entry;
use Psr\Clock\ClockInterface;

/**
 * The invitations `phil/access-links` keeps for the forms, and only those: other packages share its tables.
 */
final readonly class InvitationRecords implements LinkRecords
{
    public function __construct(
        private ErasableInvitations $invitations,
        private ClockInterface $clock,
    ) {
    }

    #[Override]
    public function about(string $recipient): array
    {
        return array_map($this->exported(...), $this->invitations->ofRecipient($recipient, AccessLinksPersonalLinks::CAMPAIGN_PREFIX));
    }

    /**
     * @return array<string, string|int|null>
     */
    private function exported(Invitation $invitation): array
    {
        return [
            'form' => substr($invitation->campaign, \strlen(AccessLinksPersonalLinks::CAMPAIGN_PREFIX)),
            'recipient' => $invitation->recipient,
            'invited_at' => $this->moment($invitation->createdAt),
            'opens_at' => $this->moment($invitation->validFrom),
            'closes_at' => $this->moment($invitation->closesAt),
            'expires_at' => $this->moment($invitation->expiresAt),
            'reminders_sent' => $invitation->remindersSent,
            'answered_at' => $this->moment($invitation->respondedAt),
            'answer' => $invitation->answer,
            'revoked_at' => $this->moment($invitation->revokedAt),
        ];
    }

    private function moment(?DateTimeImmutable $moment): ?string
    {
        return $moment?->setTimezone(new DateTimeZone('UTC'))->format(DateTimeInterface::ATOM);
    }

    #[Override]
    public function erase(string $recipient): void
    {
        $this->invitations->removeRecipient($recipient, AccessLinksPersonalLinks::CAMPAIGN_PREFIX);
    }

    #[Override]
    public function eraseAnsweredBy(Entry ...$entries): void
    {
        $ids = [];

        foreach ($entries as $entry) {
            $ids[] = $entry->id;
        }

        $this->invitations->removeAnswered($ids, AccessLinksPersonalLinks::CAMPAIGN_PREFIX);
    }

    #[Override]
    public function purge(int $limit): int
    {
        return $this->invitations->removeExpired($this->clock->now(), $limit, AccessLinksPersonalLinks::CAMPAIGN_PREFIX);
    }
}
