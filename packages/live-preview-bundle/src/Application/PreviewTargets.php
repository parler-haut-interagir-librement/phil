<?php

declare(strict_types=1);

namespace Phil\LivePreviewBundle\Application;

use LogicException;
use Phil\LivePreviewBundle\Application\Contract\PreviewTarget;
use Phil\LivePreviewBundle\Application\Exception\PreviewNotFound;

/**
 * The targets of the application, by name.
 */
final class PreviewTargets
{
    /**
     * @var ?array<string, PreviewTarget>
     */
    private ?array $byName = null;

    /**
     * @param iterable<PreviewTarget> $targets
     */
    public function __construct(private readonly iterable $targets)
    {
    }

    /**
     * @throws PreviewNotFound when no target has this name
     * @throws LogicException  when two targets have one name, or a name is not accepted
     */
    public function get(string $name): PreviewTarget
    {
        return $this->all()[$name] ?? throw PreviewNotFound::create();
    }

    /**
     * @return array<string, PreviewTarget>
     *
     * @throws LogicException when two targets have one name, or a name is not accepted
     */
    public function all(): array
    {
        if (null !== $this->byName) {
            return $this->byName;
        }

        $byName = [];

        foreach ($this->targets as $target) {
            $name = $target->name();

            if (1 !== preg_match('/^[A-Za-z0-9_-]{1,64}$/D', $name)) {
                throw new LogicException('The name of a target is made of 1 to 64 letters, digits, "_" and "-".');
            }

            if (isset($byName[$name])) {
                throw new LogicException(\sprintf('Two preview targets are named "%s".', $name));
            }

            $byName[$name] = $target;
        }

        return $this->byName = $byName;
    }
}
