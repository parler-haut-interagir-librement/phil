<?php

declare(strict_types=1);

namespace Phil\Spaces;

use Phil\Spaces\Exception\InvalidModuleRegistry;
use Phil\Spaces\Exception\UnknownModule;

/**
 * Every module the application installed, checked as a whole when it is built: each name once, each dependency known,
 * applying to every kind of space its dependent applies to, no cycle of dependencies, and a default order of the tabs
 * that honours every before and after.
 *
 * Immutable and shared by every request; built once when the container or the worker starts.
 */
final readonly class ModuleRegistry
{
    public const int MAX_MODULES = 256;

    /** @var array<string, ModuleDefinition> by name, in the order given */
    private array $modules;

    /** @var array<string, string> the module of each permission */
    private array $permissions;

    /** @var array<string, list<string>> the modules that require each module */
    private array $dependents;

    /** @var list<string> the modules with a tab, in their default order */
    private array $tabOrder;

    /** @var list<string> every module after the modules it requires */
    private array $dependencyOrder;

    /**
     * @param list<ModuleDefinition> $modules
     */
    public function __construct(array $modules)
    {
        if (\count($modules) > self::MAX_MODULES) {
            throw InvalidModuleRegistry::because(\sprintf('A registry holds at most %d modules.', self::MAX_MODULES));
        }

        $byName = [];
        $permissions = [];

        foreach ($modules as $module) {
            if (isset($byName[$module->name])) {
                throw InvalidModuleRegistry::because(\sprintf('The module "%s" is declared twice.', $module->name));
            }

            $byName[$module->name] = $module;

            foreach ($module->permissions as $permission) {
                $permissions[$permission->name] = $module->name;
            }
        }

        $this->modules = $byName;
        $this->permissions = $permissions;
        $this->dependents = $this->dependencyMap($byName);
        $this->dependencyOrder = $this->dependencyOrderOf($byName);
        $this->tabOrder = $this->defaultTabOrder($byName);
    }

    /**
     * Reads every module of a decoded configuration, a list of definitions as ModuleDefinition::fromArray() takes.
     *
     * @param list<array<mixed>> $definitions
     */
    public static function fromArray(array $definitions): self
    {
        return new self(array_map(ModuleDefinition::fromArray(...), $definitions));
    }

    public function has(string $module): bool
    {
        return isset($this->modules[$module]);
    }

    public function get(string $module): ModuleDefinition
    {
        return $this->modules[$module] ?? throw UnknownModule::because(\sprintf('No module "%s" is installed.', Identifier::excerpt($module)));
    }

    /**
     * @return array<string, ModuleDefinition> by name, in the order given
     */
    public function all(): array
    {
        return $this->modules;
    }

    /**
     * The modules a kind of space may enable, in the order given.
     *
     * @return array<string, ModuleDefinition>
     */
    public function availableFor(string $kind): array
    {
        return array_filter($this->modules, static fn (ModuleDefinition $module): bool => $module->appliesTo($kind));
    }

    /**
     * The module that declares a permission, or null when no installed module does.
     */
    public function moduleOf(string $permission): ?ModuleDefinition
    {
        $module = $this->permissions[$permission] ?? null;

        return null === $module ? null : $this->modules[$module];
    }

    /**
     * The installed modules that require this one.
     *
     * @return list<string>
     */
    public function dependentsOf(string $module): array
    {
        return $this->dependents[$module] ?? [];
    }

    /**
     * Every installed module after the modules it requires: the order in which to judge them one by one.
     *
     * @return list<string>
     */
    public function dependencyOrder(): array
    {
        return $this->dependencyOrder;
    }

    /**
     * The modules that have a tab, in the order their before and after give; when they leave a choice, the order the
     * modules were given.
     *
     * @return list<string>
     */
    public function tabOrder(): array
    {
        return $this->tabOrder;
    }

    /**
     * @param array<string, ModuleDefinition> $modules
     *
     * @return array<string, list<string>>
     */
    private function dependencyMap(array $modules): array
    {
        $dependents = [];

        foreach ($modules as $module) {
            foreach ($module->requires as $required) {
                $dependency = $modules[$required] ?? throw InvalidModuleRegistry::because(\sprintf('The module "%s" requires "%s", which is not installed.', $module->name, $required));

                if (!$this->covers($dependency, $module)) {
                    throw InvalidModuleRegistry::because(\sprintf('The module "%s" requires "%s", which does not apply to every kind of space "%s" applies to.', $module->name, $required, $module->name));
                }

                $dependents[$required][] = $module->name;
            }
        }

        return $dependents;
    }

    /**
     * Whether the dependency applies to every kind of space the module applies to.
     */
    private function covers(ModuleDefinition $dependency, ModuleDefinition $module): bool
    {
        if ([] === $dependency->kinds) {
            return true;
        }

        return [] !== $module->kinds && [] === array_diff($module->kinds, $dependency->kinds);
    }

    /**
     * Every module after the modules it requires, refusing a cycle.
     *
     * @param array<string, ModuleDefinition> $modules
     *
     * @return list<string>
     */
    private function dependencyOrderOf(array $modules): array
    {
        $done = [];

        foreach (array_keys($modules) as $name) {
            self::visit($name, [], $done, $modules);
        }

        return array_keys($done);
    }

    /**
     * A depth-first walk of the dependencies, the current path on the side to name a cycle when it closes.
     *
     * @param list<string>                    $path    the modules being visited, from the first
     * @param array<string, true>             $done    the modules whose dependencies hold no cycle, each after
     *                                                 the modules it requires
     * @param array<string, ModuleDefinition> $modules
     */
    private static function visit(string $name, array $path, array &$done, array $modules): void
    {
        if (isset($done[$name])) {
            return;
        }

        $start = array_search($name, $path, true);

        if (false !== $start) {
            $cycle = \array_slice($path, $start);
            $cycle[] = $name;

            throw InvalidModuleRegistry::because(\sprintf('The modules require one another in a cycle: %s.', implode(' → ', $cycle)));
        }

        $path[] = $name;

        foreach ($modules[$name]->requires as $required) {
            self::visit($required, $path, $done, $modules);
        }

        $done[$name] = true;
    }

    /**
     * @param array<string, ModuleDefinition> $modules
     *
     * @return list<string>
     */
    private function defaultTabOrder(array $modules): array
    {
        $tabbed = array_keys(array_filter($modules, static fn (ModuleDefinition $module): bool => $module->tab instanceof Tab));
        $rank = array_flip($tabbed);
        $successors = array_fill_keys($tabbed, []);
        $predecessors = array_fill_keys($tabbed, 0);

        foreach ($tabbed as $name) {
            $tab = $modules[$name]->tab;
            \assert(null !== $tab);

            foreach ($tab->before as $other) {
                if (isset($rank[$other]) && !isset($successors[$name][$other])) {
                    $successors[$name][$other] = true;
                    ++$predecessors[$other];
                }
            }

            foreach ($tab->after as $other) {
                if (isset($rank[$other]) && !isset($successors[$other][$name])) {
                    $successors[$other][$name] = true;
                    ++$predecessors[$name];
                }
            }
        }

        $order = [];
        $ready = array_keys(array_filter($predecessors, static fn (int $count): bool => 0 === $count));

        while ([] !== $ready) {
            usort($ready, static fn (string $a, string $b): int => $rank[$a] <=> $rank[$b]);
            $name = array_shift($ready);
            $order[] = $name;

            foreach (array_keys($successors[$name]) as $next) {
                if (0 === --$predecessors[$next]) {
                    $ready[] = $next;
                }
            }
        }

        if (\count($order) !== \count($tabbed)) {
            throw InvalidModuleRegistry::because(\sprintf('The tabs are placed before and after one another in a cycle among: %s.', implode(', ', array_diff($tabbed, $order))));
        }

        return $order;
    }
}
