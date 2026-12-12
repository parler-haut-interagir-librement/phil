<?php

declare(strict_types=1);

namespace Phil\LiveStreamBundle\Infrastructure\Html;

/**
 * The words of the stream's block, in English or French, or the application's own; `{title}` and `{platform}` are
 * replaced where they appear.
 */
final readonly class FacadeWording
{
    public function __construct(
        public string $locale,
        public string $startsAt,
        public string $play,
        public string $watchOn,
        public string $ended,
        public string $replay,
    ) {
    }

    public static function english(): self
    {
        return new self('en', '{title} starts', 'Play “{title}” here', 'Watch on {platform}', '{title} has ended; its replay is coming.', 'Watch the replay of “{title}”');
    }

    public static function french(): self
    {
        return new self('fr', '{title} commence', 'Lire « {title} » ici', 'Regarder sur {platform}', '{title} est terminé ; sa rediffusion s’en vient.', 'Voir la rediffusion de « {title} »');
    }
}
