<?php

declare(strict_types=1);

namespace Phil\FieldLayoutBundle\Tests\Fixtures;

use Override;
use Phil\FieldLayout\Exception\InvalidLayout;
use Phil\FieldLayout\FieldLayout;
use Phil\FieldLayoutBundle\Application\Contract\LayoutSourceInterface;

/**
 * A source of the tests: its layouts by name, the names it lists, and how many times each layout was asked for. A
 * layout given as a text is refused by the library with that text.
 */
final class CountingSource implements LayoutSourceInterface
{
    /** @var array<string, int> */
    public array $asked = [];

    /**
     * @param array<string, FieldLayout|string> $layouts
     * @param list<string>|null                 $names
     */
    public function __construct(private readonly array $layouts, private readonly ?array $names = null)
    {
    }

    #[Override]
    public function names(): array
    {
        return $this->names ?? array_keys($this->layouts);
    }

    #[Override]
    public function layout(string $name): ?FieldLayout
    {
        $this->asked[$name] = ($this->asked[$name] ?? 0) + 1;
        $layout = $this->layouts[$name] ?? null;

        return \is_string($layout) ? throw InvalidLayout::because($layout) : $layout;
    }
}
