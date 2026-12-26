<?php

declare(strict_types=1);

namespace Phil\EditorialCalendarBundle\Domain\Model;

use DateTimeImmutable;
use Doctrine\ORM\Mapping as ORM;
use Phil\EditorialCalendarBundle\Domain\Enum\Refusal;
use Phil\EditorialCalendarBundle\Domain\Exception\InputRefused;
use Phil\EditorialCalendarBundle\Domain\Text;
use Symfony\Component\Uid\Uuid;

/**
 * The secret address of the calendar given to one account, kept as its SHA-256 digest: the secret itself is shown once
 * and cannot be read back from the table.
 */
#[ORM\Entity(readOnly: true)]
#[ORM\Table(name: self::TABLE)]
#[ORM\UniqueConstraint(name: 'phil_editorial_feed_person', columns: ['person_hash'])]
#[ORM\UniqueConstraint(name: 'phil_editorial_feed_digest', columns: ['digest'])]
final class FeedToken
{
    public const string TABLE = 'phil_editorial_feed_token';

    private const int MAX_PERSON = 255;

    #[ORM\Id]
    #[ORM\Column(name: 'id', length: 36, options: ['fixed' => true])]
    public readonly string $id;

    /** Tells two accounts apart by their case, which the collation of a database may not. */
    #[ORM\Column(name: 'person_hash', length: 64, options: ['fixed' => true])]
    public readonly string $personHash;

    #[ORM\Column(name: 'issued_at', type: 'datetime_utc_immutable')]
    public readonly DateTimeImmutable $issuedAt;

    /**
     * @throws InputRefused when the identifier of the account is empty or past 255 bytes
     */
    public function __construct(
        #[ORM\Column(name: 'person', length: self::MAX_PERSON)]
        public readonly string $person,
        #[ORM\Column(name: 'digest', length: 64, options: ['fixed' => true])]
        public readonly string $digest,
        DateTimeImmutable $issuedAt,
    ) {
        if ('' === $person || \strlen($person) > self::MAX_PERSON) {
            throw InputRefused::because(Refusal::Identifier);
        }

        $this->id = Uuid::v7()->toRfc4122();
        $this->personHash = self::hash($person);
        $this->issuedAt = Text::utc($issuedAt);
    }

    public static function hash(string $person): string
    {
        return hash('sha256', $person);
    }
}
