<?php

declare(strict_types=1);

namespace Phil\PodcastBundle\Domain\Model;

use DateTimeImmutable;
use Doctrine\ORM\Mapping as ORM;
use Phil\PodcastBundle\Domain\Enum\Refusal;
use Phil\PodcastBundle\Domain\Exception\InputRefused;
use Phil\PodcastBundle\Domain\Text;

/**
 * The private feed of one subscriber of a podcast. Its token is kept as a keyed hash: it is shown once, when the feed is
 * issued, and cannot be read back from the table.
 */
#[ORM\Entity(readOnly: true)]
#[ORM\Table(name: self::TABLE)]
#[ORM\UniqueConstraint(name: 'phil_podcast_private_feed_subscriber', columns: ['podcast_id', 'subscriber_key'])]
#[ORM\UniqueConstraint(name: 'phil_podcast_private_feed_token', columns: ['token_hash'])]
#[ORM\Index(name: 'phil_podcast_private_feed_person', columns: ['subscriber_key'])]
final class PrivateFeed
{
    public const string TABLE = 'phil_podcast_private_feed';

    public const int MAX_SUBSCRIBER = 255;

    #[ORM\Id]
    #[ORM\Column(name: 'id', length: 36, options: ['fixed' => true])]
    public readonly string $id;

    #[ORM\Column(name: 'podcast_id', length: 36, options: ['fixed' => true])]
    public readonly string $podcast;

    #[ORM\Column(name: 'subscriber', length: self::MAX_SUBSCRIBER)]
    public readonly string $subscriber;

    #[ORM\Column(name: 'subscriber_key', length: 64, options: ['fixed' => true])]
    public readonly string $subscriberKey;

    /**
     * @throws InputRefused
     */
    public function __construct(
        string $id,
        string $podcast,
        string $subscriber,
        #[ORM\Column(name: 'token_hash', length: 81)]
        public readonly string $tokenHash,
        #[ORM\Column(name: 'issued_at', type: 'datetime_utc_immutable')]
        public readonly DateTimeImmutable $issuedAt,
    ) {
        $this->id = Text::uuid($id);
        $this->podcast = Text::uuid($podcast);
        $this->subscriberKey = self::keyOf($subscriber);
        $this->subscriber = $subscriber;
    }

    /**
     * What a subscriber is looked up by: two identifiers that differ only by their case stay two people, whatever the
     * collation of the database.
     *
     * @throws InputRefused when it is empty, too long or holds a control character
     */
    public static function keyOf(string $subscriber): string
    {
        if ('' === $subscriber || \strlen($subscriber) > self::MAX_SUBSCRIBER || 1 !== preg_match('/^[^\p{C}]+$/Du', $subscriber)) {
            throw InputRefused::because(Refusal::Subscriber);
        }

        return hash('sha256', $subscriber);
    }
}
