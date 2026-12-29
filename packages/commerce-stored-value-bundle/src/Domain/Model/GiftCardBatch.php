<?php

declare(strict_types=1);

namespace Phil\CommerceStoredValueBundle\Domain\Model;

use DateTimeImmutable;
use Doctrine\ORM\Mapping as ORM;
use Phil\Ddd\Exception\InvalidValue;
use Symfony\Component\Uid\Uuid;

/**
 * Gift cards issued together under a label: when, and how many. Each of its cards keeps the batch's identifier.
 *
 * The label is unique in the store: two batches issued under it, in one unit of work or by two requests at once, are
 * refused rather than mixed up.
 */
#[ORM\Entity]
#[ORM\Table(name: 'phil_commerce_stored_value_batch')]
#[ORM\UniqueConstraint(name: 'phil_commerce_stored_value_batch_label', columns: ['label'])]
final class GiftCardBatch
{
    public const int LABEL_LENGTH = 64;

    public const int MAX_CARDS = 1_000;

    private function __construct(
        #[ORM\Id]
        #[ORM\Column(name: 'id', length: 36, options: ['fixed' => true])]
        public readonly string $id,
        #[ORM\Column(name: 'label', length: self::LABEL_LENGTH)]
        public readonly string $label,
        #[ORM\Column(name: 'issued_at', type: 'datetime_utc_immutable')]
        public readonly DateTimeImmutable $issuedAt,
        #[ORM\Column(name: 'card_count')]
        public readonly int $cardCount,
    ) {
    }

    /**
     * @throws InvalidValue when the label is not 1 to 64 characters without surrounding spaces, or the count not 1 to
     *                      1,000
     */
    public static function issue(string $label, int $cardCount, DateTimeImmutable $at): self
    {
        if ('' === $label || trim($label) !== $label || mb_strlen($label) > self::LABEL_LENGTH) {
            throw InvalidValue::because(\sprintf('A batch of gift cards is labelled by 1 to %d characters, without surrounding spaces.', self::LABEL_LENGTH));
        }

        if ($cardCount < 1 || $cardCount > self::MAX_CARDS) {
            throw InvalidValue::because(\sprintf('A batch issues 1 to %d gift cards; %d does not.', self::MAX_CARDS, $cardCount));
        }

        return new self(Uuid::v7()->toRfc4122(), $label, $at, $cardCount);
    }
}
