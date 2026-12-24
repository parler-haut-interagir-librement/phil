<?php

declare(strict_types=1);

namespace Phil\PressKitBundle\Application;

use Phil\PressKitBundle\Application\Contract\KitFiles;
use Phil\PressKitBundle\Domain\Contract\PressKitStore;
use Phil\PressKitBundle\Domain\PressKit;
use Phil\PressKitBundle\Domain\PressRelease;
use Psr\Clock\ClockInterface;

/**
 * The press kits as the public reads them: a kit only once published, a release only once out of embargo, a medium
 * only when a published kit names it; and the erasure of a person from every kit.
 */
final readonly class PressKits
{
    public function __construct(
        private PressKitStore $store,
        private ClockInterface $clock,
        private ?KitFiles $files = null,
    ) {
    }

    /**
     * The published kit of this key, with its releases out of embargo, the newest first; null when there is none.
     */
    public function shown(string $key): ?ShownPressKit
    {
        $kit = $this->store->find($key);

        if (!$kit instanceof PressKit || !$kit->published) {
            return null;
        }

        $now = $this->clock->now();
        $releases = array_filter($kit->releases, static fn (PressRelease $release): bool => $release->isOut($now));
        usort($releases, static fn (PressRelease $one, PressRelease $other): int => [$other->date, $one->key] <=> [$one->date, $other->key]);

        // The kit without the others, so that no template shows one by reading the kit.
        return new ShownPressKit($kit->withReleases($releases), $releases, $this->described($kit));
    }

    /**
     * The release of this key in the published kit, once out of embargo; null otherwise.
     */
    public function release(string $kit, string $release): ?PressRelease
    {
        foreach ($this->shown($kit)->releases ?? [] as $shown) {
            if ($shown->key === $release) {
                return $shown;
            }
        }

        return null;
    }

    /**
     * Whether the published kit of this key names this medium, as a logo, a photo or a portrait.
     */
    public function shows(string $kit, string $medium): bool
    {
        $found = $this->store->find($kit);

        return $found instanceof PressKit && $found->published && $found->holds($medium);
    }

    /**
     * Removes the biographies of this person, compared without case, from every kit; the number of kits changed.
     */
    public function erasePerson(string $name): int
    {
        $changed = 0;

        foreach ($this->store->all() as $kit) {
            $erased = $kit->withoutPerson($name);

            if (\count($erased->biographies) !== \count($kit->biographies)) {
                $this->store->save($erased);
                ++$changed;
            }
        }

        return $changed;
    }

    /**
     * @return array<string, KitMedium>
     */
    private function described(PressKit $kit): array
    {
        $described = [];

        foreach ($kit->media() as $medium) {
            $known = $this->files?->describe($medium);

            if ($known instanceof KitMedium) {
                $described[$medium] = $known;
            }
        }

        return $described;
    }
}
