<?php

declare(strict_types=1);

namespace Phil\Rector;

use InvalidArgumentException;
use Override;
use PhpParser\Node;
use PhpParser\Node\Attribute;
use PhpParser\Node\AttributeGroup;
use PhpParser\Node\Name\FullyQualified;
use PhpParser\Node\Stmt\Class_;
use PhpParser\Node\Stmt\ClassMethod;
use Rector\Contract\Rector\ConfigurableRectorInterface;
use Rector\Rector\AbstractRector;

/**
 * A class that implements a marker interface carries the attribute that replaced it.
 *
 * Classes inherit an interface, and not an attribute: an abstract class stays as it is, for a person to mark each of its
 * children.
 */
final class MarkerInterfaceToAttributeRector extends AbstractRector implements ConfigurableRectorInterface
{
    /**
     * @var list<MarkerInterface>
     */
    private array $markers = [];

    /**
     * @param array<array-key, mixed> $configuration a list of `MarkerInterface`
     */
    #[Override]
    public function configure(array $configuration): void
    {
        $this->markers = [];

        foreach ($configuration as $marker) {
            $this->markers[] = $marker instanceof MarkerInterface ? $marker : throw new InvalidArgumentException(\sprintf('The rule takes a list of "%s".', MarkerInterface::class));
        }
    }

    /**
     * @return list<class-string<Node>>
     */
    #[Override]
    public function getNodeTypes(): array
    {
        return [Class_::class];
    }

    #[Override]
    public function refactor(Node $node): ?Node
    {
        if (!$node instanceof Class_ || $node->isAbstract()) {
            return null;
        }

        $changed = false;

        foreach ($this->markers as $marker) {
            $others = [];

            foreach ($node->implements as $name) {
                if (!$this->isName($name, $marker->interface)) {
                    $others[] = $name;
                }
            }

            if ($others === $node->implements || $this->carries([$node, ...$node->getMethods()], $marker->unless)) {
                continue;
            }

            $node->implements = $others;

            if (!$this->carries([$node], [$marker->attribute])) {
                $node->attrGroups[] = new AttributeGroup([new Attribute(new FullyQualified($marker->attribute))]);
            }

            $changed = true;
        }

        return $changed ? $node : null;
    }

    /**
     * @param list<Class_|ClassMethod> $nodes
     * @param list<string>             $attributes
     */
    private function carries(array $nodes, array $attributes): bool
    {
        foreach ($nodes as $node) {
            foreach ($node->attrGroups as $group) {
                foreach ($group->attrs as $attribute) {
                    if ($this->isNames($attribute->name, $attributes)) {
                        return true;
                    }
                }
            }
        }

        return false;
    }
}
