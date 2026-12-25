<?php

declare(strict_types=1);

namespace Phil\ClassifiedsBundle\Tests\Unit\Fixture;

use Closure;
use Override;
use Phil\ClassifiedsBundle\Application\Contract\PhotoStore;
use Phil\ClassifiedsBundle\Application\PhotoImage;
use RuntimeException;

final class PhotosInMemory implements PhotoStore
{
    /** @var array<string, string> the path received, by identifier */
    public array $kept = [];

    public bool $down = false;

    /** How many times the store was read. */
    public int $reads = 0;

    /** @var (Closure(): mixed)|null what happens elsewhere once a photo is kept */
    public ?Closure $meanwhile = null;

    private int $last = 0;

    #[Override]
    public function add(string $path): string
    {
        $id = 'photo-'.++$this->last;
        $this->kept[$id] = $path;

        if ($this->meanwhile instanceof Closure) {
            ($this->meanwhile)();
        }

        return $id;
    }

    #[Override]
    public function remove(string ...$ids): void
    {
        if ($this->down && [] !== $ids) {
            throw new RuntimeException('The store of photos is down.');
        }

        foreach ($ids as $id) {
            unset($this->kept[$id]);
        }
    }

    #[Override]
    public function images(string ...$ids): array
    {
        ++$this->reads;
        $images = [];

        foreach ($ids as $id) {
            if (isset($this->kept[$id])) {
                $images[$id] = new PhotoImage('/photos/'.$id.'.webp', 640, 480);
            }
        }

        return $images;
    }

    /**
     * @phpstan-impure
     *
     * @return list<string>
     */
    public function ids(): array
    {
        return array_keys($this->kept);
    }
}
