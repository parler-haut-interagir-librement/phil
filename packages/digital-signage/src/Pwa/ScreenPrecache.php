<?php

declare(strict_types=1);

namespace Phil\DigitalSignage\Pwa;

use Phil\DigitalSignage\Exception\InvalidSignage;
use Phil\DigitalSignage\Screen\Screen;
use Phil\PwaBundle\Application\Contract\PrecacheProvider;

/**
 * Adds the page of every screen to the service worker's precache list of phil/pwa-bundle, so that a screen started
 * without the network still opens its last page. Its paths are network-first under a cache rule of the application.
 */
final readonly class ScreenPrecache implements PrecacheProvider
{
    /**
     * @param iterable<Screen> $screens
     * @param string           $path    the path of a screen's page, `{id}` standing for its identifier
     *
     * @throws InvalidSignage
     */
    public function __construct(
        private iterable $screens,
        private string $path = '/screens/{id}',
    ) {
        if (!str_starts_with($path, '/') || !str_contains($path, '{id}')) {
            throw InvalidSignage::because('The path of a screen starts with / and holds {id}.');
        }
    }

    public function urls(): iterable
    {
        foreach ($this->screens as $screen) {
            yield str_replace('{id}', $screen->id, $this->path);
        }
    }
}
