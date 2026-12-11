<?php

declare(strict_types=1);

namespace Phil\DigitalSignage\Screen;

/**
 * Composes each screen and tells it only when what it shows changed since this broadcaster last told it: called every
 * minute by a scheduler, and after the application changes a post or an announcement.
 *
 * The versions told are kept in the object: a long-running worker keeps them between calls, a new process tells every
 * screen once.
 */
final class ScreenBroadcaster
{
    /** @var array<string, string> the version last told, by screen */
    private array $told = [];

    public function __construct(
        private readonly ScreenComposer $composer,
        private readonly ScreenUpdates $updates,
    ) {
    }

    /**
     * @param iterable<Screen> $screens
     *
     * @return list<string> the identifiers of the screens told
     */
    public function broadcast(iterable $screens): array
    {
        $told = [];

        foreach ($screens as $screen) {
            $snapshot = $this->composer->compose($screen);

            if (($this->told[$screen->id] ?? null) !== $snapshot->version) {
                $this->updates->publish($snapshot);
                $this->told[$screen->id] = $snapshot->version;
                $told[] = $screen->id;
            }
        }

        return $told;
    }
}
