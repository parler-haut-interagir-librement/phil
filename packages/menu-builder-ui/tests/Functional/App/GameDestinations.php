<?php

declare(strict_types=1);

namespace Phil\MenuBuilderUi\Tests\Functional\App;

use Override;
use Phil\MenuBuilderUi\Application\Contract\DestinationProvider;
use Phil\MenuBuilderUi\Domain\ValueObject\Destination;
use RuntimeException;

/**
 * The games of the site, one with a hostile title; their storage can be told to stop answering.
 */
final class GameDestinations implements DestinationProvider
{
    public const string HOSTILE = '</script><img src=x onerror="document.title=1">"\'';

    public static bool $isDown = false;

    #[Override]
    public function offer(string $search, string $locale, int $limit): iterable
    {
        return array_filter($this->games(), static fn (Destination $game): bool => '' === $search || str_contains(strtolower($game->title), strtolower($search)));
    }

    #[Override]
    public function find(array $ids, ?string $locale): iterable
    {
        if (self::$isDown) {
            throw new RuntimeException('The games are not available.');
        }

        return array_filter($this->games(), static fn (Destination $game): bool => \in_array($game->id, $ids, true));
    }

    /**
     * @return list<Destination>
     */
    private function games(): array
    {
        return [
            Destination::route('game:1', 'Games', 'app_page', ['slug' => 'games'], 'Games'),
            Destination::route('game:2', self::HOSTILE, 'app_page', ['slug' => 'hostile'], 'Games'),
        ];
    }
}
