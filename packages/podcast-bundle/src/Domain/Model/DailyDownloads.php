<?php

declare(strict_types=1);

namespace Phil\PodcastBundle\Domain\Model;

use Doctrine\ORM\Mapping as ORM;

/**
 * How many times an episode was downloaded in one UTC day: a number, with nothing of who downloaded it. The rows are
 * written by the download log, never through the entity manager; the entity is their mapping.
 *
 * @internal
 */
#[ORM\Entity(readOnly: true)]
#[ORM\Table(name: self::TABLE)]
final class DailyDownloads
{
    public const string TABLE = 'phil_podcast_downloads';

    public function __construct(
        #[ORM\Id]
        #[ORM\Column(name: 'episode_id', length: 36, options: ['fixed' => true])]
        public readonly string $episode,
        /** `2027-04-10` */
        #[ORM\Id]
        #[ORM\Column(name: 'counted_on', length: 10, options: ['fixed' => true])]
        public readonly string $day,
        #[ORM\Column(name: 'total', type: 'integer')]
        public readonly int $total,
        /** Those another host counted, apart: the count of the site stays right when they are given again. */
        #[ORM\Column(name: 'carried_over', type: 'integer', options: ['default' => 0])]
        public readonly int $carriedOver = 0,
    ) {
    }
}
