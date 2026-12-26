<?php

declare(strict_types=1);

namespace Phil\PodcastBundle\Domain\Model;

use Doctrine\ORM\Mapping as ORM;
use Phil\PodcastBundle\Domain\Exception\InputRefused;
use Phil\PodcastBundle\Domain\Text;

/**
 * The transcript of an episode in one language, kept as WebVTT whatever the format it came in. It has no access rule of
 * its own: it is read through its episode.
 */
#[ORM\Entity]
#[ORM\Table(name: self::TABLE)]
final class Transcript
{
    public const string TABLE = 'phil_podcast_transcript';

    #[ORM\Id]
    #[ORM\Column(name: 'episode_id', length: 36, options: ['fixed' => true])]
    public readonly string $episode;

    /** In lowercase, so that a tag names one transcript whatever its case. */
    #[ORM\Id]
    #[ORM\Column(name: 'language', length: Text::MAX_LANGUAGE)]
    public readonly string $language;

    /**
     * @throws InputRefused
     */
    public function __construct(string $episode, string $language, #[ORM\Column(name: 'webvtt', type: 'text', length: 16_777_215)]
        private string $webVtt)
    {
        $this->episode = Text::uuid($episode);
        $this->language = strtolower(Text::language($language));
    }

    public function rewrite(string $webVtt): void
    {
        $this->webVtt = $webVtt;
    }

    public function webVtt(): string
    {
        return $this->webVtt;
    }
}
