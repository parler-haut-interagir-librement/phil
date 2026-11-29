<?php

declare(strict_types=1);

namespace Phil\FieldLayout;

use Phil\FieldLayout\Attribute\LayoutTab;
use Phil\FieldLayout\Attribute\Place;
use Phil\FieldLayout\Exception\InvalidLayout;
use ReflectionClass;

/**
 * Reads the layout a class declares by attributes: its tabs by #[LayoutTab] on the class, in order, and its placements
 * by #[Place] on its properties, in the order of the properties within each tab. The layout is then built by
 * ArrayLayoutReader, which checks it as it checks any definition.
 */
final readonly class AttributeLayoutReader
{
    public function __construct(private ArrayLayoutReader $reader = new ArrayLayoutReader())
    {
    }

    /**
     * @param class-string $class
     * @param list<string> $context the context variables the conditions may read
     */
    public function read(string $class, array $context = []): FieldLayout
    {
        $reflection = new ReflectionClass($class);
        $fields = [];
        $tabs = [];

        foreach ($reflection->getAttributes(LayoutTab::class) as $attribute) {
            $tab = $attribute->newInstance();

            if (isset($tabs[$tab->name])) {
                throw InvalidLayout::because(\sprintf('%s declares the tab "%s" twice.', $class, $tab->name));
            }

            $tabs[$tab->name] = ['name' => $tab->name, 'label' => $tab->label];
            $fields[$tab->name] = [];
        }

        foreach ($reflection->getProperties() as $property) {
            foreach ($property->getAttributes(Place::class) as $attribute) {
                $place = $attribute->newInstance();

                if (!isset($fields[$place->tab])) {
                    throw InvalidLayout::because(\sprintf('The property "%s" of %s is placed in the tab "%s", which the class does not declare.', $property->getName(), $class, $place->tab));
                }

                $fields[$place->tab][] = array_filter([
                    'field' => $property->getName(),
                    'handle' => $place->handle,
                    'width' => $place->width->value,
                    'label' => $place->label,
                    'instructions' => $place->instructions,
                    'tip' => $place->tip,
                    'warning' => $place->warning,
                    'visible_when' => $place->visibleWhen,
                    'editable_when' => $place->editableWhen,
                    'always_save' => $place->alwaysSave,
                ], static fn (mixed $value): bool => null !== $value);
            }
        }

        return $this->reader->read([
            'context' => $context,
            'tabs' => array_map(static fn (array $tab): array => [...$tab, 'fields' => $fields[$tab['name']]], array_values($tabs)),
        ]);
    }
}
