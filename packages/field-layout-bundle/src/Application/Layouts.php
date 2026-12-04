<?php

declare(strict_types=1);

namespace Phil\FieldLayoutBundle\Application;

use Override;
use Phil\FieldLayout\Exception\FieldLayoutExceptionInterface;
use Phil\FieldLayout\FieldLayout;
use Phil\FieldLayoutBundle\Application\Contract\LayoutSourceInterface;
use Phil\FieldLayoutBundle\Application\Exception\ConflictingLayout;
use Phil\FieldLayoutBundle\Application\Exception\UnknownLayout;
use Phil\FieldLayoutBundle\Application\Exception\UnreadableLayout;
use Symfony\Contracts\Service\ResetInterface;

/**
 * Every layout of the application, asked of each source and kept for the length of a request: a page that builds a
 * form twice reads its layout once. The kernel forgets them between requests, so that a layout changed in a settings
 * table is read again by the next request of a worker.
 */
final class Layouts implements ResetInterface
{
    /** @var array<string, FieldLayout> */
    private array $loaded = [];

    /**
     * @param iterable<LayoutSourceInterface> $sources
     */
    public function __construct(
        private readonly iterable $sources,
    ) {
    }

    /**
     * @throws UnknownLayout     when no source gives this name
     * @throws ConflictingLayout when two sources give it
     * @throws UnreadableLayout  when its source cannot read it, or builds a definition the library refuses
     */
    public function get(string $name): FieldLayout
    {
        if (isset($this->loaded[$name])) {
            return $this->loaded[$name];
        }

        $found = null;

        foreach ($this->sources as $source) {
            try {
                $layout = $source->layout($name);
            } catch (FieldLayoutExceptionInterface $exception) {
                throw UnreadableLayout::because($name, $exception->getMessage(), $exception);
            }

            if (!$layout instanceof FieldLayout) {
                continue;
            }

            if ($found instanceof FieldLayout) {
                throw ConflictingLayout::givenTwice($name);
            }

            $found = $layout;
        }

        return $this->loaded[$name] = $found ?? throw UnknownLayout::named($name);
    }

    /**
     * The names every source gives, sorted.
     *
     * @return list<string>
     *
     * @throws ConflictingLayout when two sources give the same name
     */
    public function names(): array
    {
        $names = [];

        foreach ($this->sources as $source) {
            foreach ($source->names() as $name) {
                if (isset($names[$name])) {
                    throw ConflictingLayout::givenTwice($name);
                }

                $names[$name] = $name;
            }
        }

        sort($names, \SORT_STRING);

        return $names;
    }

    #[Override]
    public function reset(): void
    {
        $this->loaded = [];
    }
}
