<?php

declare(strict_types=1);

namespace Phil\PressAccreditation;

/**
 * Where the coverage of an outlet appears: planned when it asks, and published after the event.
 */
enum Medium: string
{
    case Print = 'print';
    case Online = 'online';
    case Radio = 'radio';
    case Television = 'television';
    case Podcast = 'podcast';
    case Video = 'video';

    /**
     * Each medium once, in the order of the cases.
     *
     * @param list<self> $media
     *
     * @return list<self>
     */
    public static function sorted(array $media): array
    {
        return array_values(array_filter(self::cases(), static fn (self $case): bool => \in_array($case, $media, true)));
    }
}
