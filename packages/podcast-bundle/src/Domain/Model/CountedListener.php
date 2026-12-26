<?php

declare(strict_types=1);

namespace Phil\PodcastBundle\Domain\Model;

use Doctrine\ORM\Mapping as ORM;

/**
 * That a listener already counts for an episode that UTC day, by a digest whose salt is forgotten when the day ends. The
 * rows are written by the download log, never through the entity manager, and purged after their day.
 *
 * @internal
 */
#[ORM\Entity(readOnly: true)]
#[ORM\Table(name: self::TABLE)]
#[ORM\Index(name: 'phil_podcast_listener_day', columns: ['counted_on'])]
final class CountedListener
{
    public const string TABLE = 'phil_podcast_listener';

    public function __construct(
        #[ORM\Id]
        #[ORM\Column(name: 'episode_id', length: 36, options: ['fixed' => true])]
        public readonly string $episode,
        /** `2027-04-10` */
        #[ORM\Id]
        #[ORM\Column(name: 'counted_on', length: 10, options: ['fixed' => true])]
        public readonly string $day,
        #[ORM\Id]
        #[ORM\Column(name: 'digest', length: 64, options: ['fixed' => true])]
        public readonly string $digest,
    ) {
    }
}
