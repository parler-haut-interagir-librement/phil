<?php

declare(strict_types=1);

namespace Phil\PodcastBundle\Domain\Model;

use Doctrine\ORM\Mapping as ORM;
use Phil\PodcastBundle\Domain\Exception\InputRefused;
use Phil\PodcastBundle\Domain\Text;

/**
 * The chapters of an episode, kept as Podcasting 2.0 JSON whatever the format they came in. They have no access rule of
 * their own: they are read through their episode.
 */
#[ORM\Entity]
#[ORM\Table(name: self::TABLE)]
final class Chapters
{
    public const string TABLE = 'phil_podcast_chapters';

    #[ORM\Id]
    #[ORM\Column(name: 'episode_id', length: 36, options: ['fixed' => true])]
    public readonly string $episode;

    /**
     * @throws InputRefused
     */
    public function __construct(string $episode, #[ORM\Column(name: 'chapters', type: 'text', length: 16_777_215)]
        private string $json)
    {
        $this->episode = Text::uuid($episode);
    }

    public function rewrite(string $json): void
    {
        $this->json = $json;
    }

    public function json(): string
    {
        return $this->json;
    }
}
