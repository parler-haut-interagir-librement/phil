<?php

declare(strict_types=1);

namespace Phil\Spaces;

/**
 * Everything a space chose, as its store keeps it: its modules, its order of tabs and the roles it gave permissions,
 * with a version that grows at each save so that two administrators never overwrite each other.
 *
 * It may hold a module the application no longer installs: the state keeps it, and the reads ignore it.
 */
final readonly class SpaceState
{
    /**
     * @param array<string, ModuleState>  $modules  by module name
     * @param list<string>                $tabOrder the modules whose tabs come first, in this order
     * @param array<string, list<string>> $roles    the roles holding a permission, by permission, where the space
     *                                              replaced the default roles
     */
    public function __construct(
        public SpaceRef $space,
        public int $version = 0,
        public array $modules = [],
        public array $tabOrder = [],
        public array $roles = [],
    ) {
    }

    public static function empty(SpaceRef $space): self
    {
        return new self($space);
    }

    public function module(string $name): ?ModuleState
    {
        return $this->modules[$name] ?? null;
    }

    public function isEnabled(string $module): bool
    {
        return $this->modules[$module]->enabled ?? false;
    }

    public function withModule(string $name, ModuleState $state): self
    {
        $modules = $this->modules;
        $modules[$name] = $state;

        return new self($this->space, $this->version, $modules, $this->tabOrder, $this->roles);
    }

    /**
     * @param list<string> $tabOrder
     */
    public function withTabOrder(array $tabOrder): self
    {
        return new self($this->space, $this->version, $this->modules, $tabOrder, $this->roles);
    }

    /**
     * @param list<string>|null $roles null gives the permission back its default roles
     */
    public function withRoles(string $permission, ?array $roles): self
    {
        $all = $this->roles;

        if (null === $roles) {
            unset($all[$permission]);
        } else {
            $all[$permission] = $roles;
        }

        return new self($this->space, $this->version, $this->modules, $this->tabOrder, $all);
    }

    public function withVersion(int $version): self
    {
        return new self($this->space, $version, $this->modules, $this->tabOrder, $this->roles);
    }
}
