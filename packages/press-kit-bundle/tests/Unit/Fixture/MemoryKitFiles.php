<?php

declare(strict_types=1);

namespace Phil\PressKitBundle\Tests\Unit\Fixture;

use Override;
use Phil\PressKitBundle\Application\Contract\KitFiles;
use Phil\PressKitBundle\Application\KitFile;
use Phil\PressKitBundle\Application\KitMedium;

/**
 * Files of media held in memory, counting the media asked for.
 */
final class MemoryKitFiles implements KitFiles
{
    /** @var list<string> */
    public array $asked = [];

    /**
     * @param array<string, KitFile>   $files by medium
     * @param array<string, KitMedium> $known what is said of a medium, its size without credit by default
     */
    public function __construct(
        private readonly array $files = [],
        private readonly array $known = [],
    ) {
    }

    #[Override]
    public function file(string $medium): ?KitFile
    {
        $this->asked[] = $medium;

        return $this->files[$medium] ?? null;
    }

    #[Override]
    public function describe(string $medium): ?KitMedium
    {
        $file = $this->files[$medium] ?? null;

        return $this->known[$medium] ?? ($file instanceof KitFile ? new KitMedium(\strlen($file->contents)) : null);
    }
}
