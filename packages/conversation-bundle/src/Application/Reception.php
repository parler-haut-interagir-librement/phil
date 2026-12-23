<?php

declare(strict_types=1);

namespace Phil\ConversationBundle\Application;

use Phil\ConversationBundle\Application\Contract\ContactRelation;
use Phil\ConversationBundle\Application\Contract\ParticipantInteractions;
use Phil\ConversationBundle\Domain\Model\ReceptionSettings;
use Phil\ConversationBundle\Domain\Reception\WhoCanWrite;
use Phil\ConversationBundle\Domain\Repository\ReceptionRepository;
use Phil\ConversationBundle\Domain\ValueObject\ParticipantId;

/**
 * The reception settings of the participants, and what they allow: a block, either way, stops a conversation from
 * starting and a direct one from going on; otherwise whom the recipient lets start a conversation with them decides.
 */
final readonly class Reception
{
    public function __construct(
        private ReceptionRepository $settings,
        private ContactRelation $contacts = new NoContacts(),
        private ParticipantInteractions $interactions = new AllInteractions(),
    ) {
    }

    public function settings(ParticipantId $participant): ReceptionSettings
    {
        return $this->settings->of($participant);
    }

    public function allow(ParticipantId $participant, WhoCanWrite $whoCanWrite): void
    {
        $settings = $this->settings->of($participant);
        $settings->allow($whoCanWrite);

        $this->settings->save($settings);
    }

    /**
     * Whether `$from` may write to `$to` in a conversation the two already share: the settings of whom one lets start a
     * conversation no longer apply there, a block does.
     */
    public function mayWrite(ParticipantId $from, ParticipantId $to): bool
    {
        return $this->interactions->mayWrite($from, $to);
    }

    /**
     * The recipients to notify of the author's message, in the order given.
     *
     * @param list<ParticipantId> $recipients
     *
     * @return list<ParticipantId>
     */
    public function toNotify(ParticipantId $author, array $recipients, string $body): array
    {
        return $this->interactions->toNotify($author, $recipients, $body);
    }

    /**
     * Whether `$from` may start a conversation with `$to`, or bring them into a group.
     */
    public function mayStart(ParticipantId $from, ParticipantId $to): bool
    {
        if (!$this->interactions->mayWrite($from, $to)) {
            return false;
        }

        return match ($this->settings->of($to)->whoCanWrite()) {
            WhoCanWrite::Everyone => true,
            WhoCanWrite::Contacts => $this->contacts->areContacts($to, $from),
            WhoCanWrite::Nobody => false,
        };
    }
}
