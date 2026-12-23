<?php

declare(strict_types=1);

namespace Phil\ConversationBundle\Infrastructure\UserBlocks;

use Override;
use Phil\ConversationBundle\Application\Contract\BlockList;
use Phil\ConversationBundle\Application\Contract\ParticipantInteractions;
use Phil\ConversationBundle\Domain\Exception\InvalidParticipant;
use Phil\ConversationBundle\Domain\ValueObject\ParticipantId;
use Phil\UserBlocks\Content;
use Phil\UserBlocks\Exception\RestrictionLimitReached;
use Phil\UserBlocks\Exception\SelfRestrictionRefused;
use Phil\UserBlocks\Interaction;
use Phil\UserBlocks\Restriction;
use Phil\UserBlocks\RestrictionLevel;
use Phil\UserBlocks\Target;
use Phil\UserBlocks\TargetKind;
use Phil\UserBlocks\UserBlocks;

/**
 * The measures of phil/user-blocks, a participant being the member of the same identifier: a block refuses messages
 * both ways, an ignore those of the ignored member, and a mute or a keyword filter silences the notification alone.
 */
final readonly class UserBlocksInteractions implements ParticipantInteractions, BlockList
{
    public function __construct(
        private UserBlocks $userBlocks,
    ) {
    }

    #[Override]
    public function mayWrite(ParticipantId $author, ParticipantId $recipient): bool
    {
        return $this->userBlocks->canInteract($author->value, $recipient->value, Interaction::Message);
    }

    #[Override]
    public function toNotify(ParticipantId $author, array $recipients, string $body): array
    {
        // `limits.body_length` counts characters and may let through more bytes than the filters read; they replace one cut.
        $content = new Content($author->value, substr($body, 0, Content::MAX_TEXT_BYTES));

        return array_map(
            ParticipantId::fromString(...),
            $this->userBlocks->recipientsToNotify($content, array_map(static fn (ParticipantId $recipient): string => $recipient->value, $recipients)),
        );
    }

    #[Override]
    public function block(ParticipantId $participant, ParticipantId $other): void
    {
        try {
            $this->userBlocks->block($participant->value, $other->value);
        } catch (SelfRestrictionRefused $selfRestrictionRefused) {
            throw new InvalidParticipant('A participant does not block themselves.', previous: $selfRestrictionRefused);
        } catch (RestrictionLimitReached $restrictionLimitReached) {
            throw new InvalidParticipant(\sprintf('A participant holds %d measures at most.', UserBlocks::MAX_RESTRICTIONS), previous: $restrictionLimitReached);
        }
    }

    #[Override]
    public function unblock(ParticipantId $participant, ParticipantId $other): void
    {
        $this->userBlocks->lift($participant->value, Target::member($other->value));
    }

    #[Override]
    public function blockedBy(ParticipantId $participant): array
    {
        $blocks = array_filter(
            $this->userBlocks->restrictionsOf($participant->value, TargetKind::Member),
            static fn (Restriction $restriction): bool => RestrictionLevel::Block === $restriction->level,
        );

        return array_values(array_map(static fn (Restriction $restriction): ParticipantId => ParticipantId::fromString($restriction->target->value), $blocks));
    }
}
