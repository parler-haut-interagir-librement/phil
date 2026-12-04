<?php

declare(strict_types=1);

namespace Phil\FieldLayoutBundle\Infrastructure\Layout;

use Override;
use Phil\FieldLayout\AttributeLayoutReader;
use Phil\FieldLayout\FieldLayout;
use Phil\FieldLayoutBundle\Application\Contract\LayoutSourceInterface;
use Phil\FieldLayoutBundle\Application\Exception\UnreadableLayout;

/**
 * The layouts of the configuration declared by attributes on a class: its tabs by `#[LayoutTab]`, its placements by
 * `#[Place]`, and the context variables the configuration gives, read by AttributeLayoutReader.
 */
final readonly class ClassLayoutSource implements LayoutSourceInterface
{
    /**
     * @param array<string, array{class: string, context: list<string>}> $classes the class of each layout and its context
     *                                                                            variables, by name
     */
    public function __construct(
        private array $classes,
        private AttributeLayoutReader $reader = new AttributeLayoutReader(),
    ) {
    }

    #[Override]
    public function names(): array
    {
        return array_keys($this->classes);
    }

    #[Override]
    public function layout(string $name): ?FieldLayout
    {
        if (!isset($this->classes[$name])) {
            return null;
        }

        $class = $this->classes[$name]['class'];

        if (!class_exists($class)) {
            throw UnreadableLayout::because($name, \sprintf('the class "%s" does not exist.', $class));
        }

        return $this->reader->read($class, $this->classes[$name]['context']);
    }
}
