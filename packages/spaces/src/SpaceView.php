<?php

declare(strict_types=1);

namespace Phil\Spaces;

use Phil\Spaces\Exception\InvalidSetting;

/**
 * What one space shows, computed once from the registry and the state read: its active modules, its tabs in order,
 * their settings and who holds each permission. Every question after that is a lookup, for a page that asks several.
 *
 * A module is active when the space enabled it, the application still installs it, it applies to the kind of the
 * space, and every module it requires is active too.
 */
final readonly class SpaceView
{
    public SpaceRef $space;

    /** @var array<string, ModuleDefinition> by name, in the order of the registry */
    private array $active;

    /** @var list<SpaceTab> */
    private array $tabs;

    public function __construct(
        private ModuleRegistry $registry,
        private SpaceState $state,
    ) {
        $this->space = $state->space;
        $this->active = $this->activeOf($registry, $state);
        $this->tabs = $this->tabsOf($registry, $state, $this->active);
    }

    public function isActive(string $module): bool
    {
        return isset($this->active[$module]);
    }

    /**
     * @return array<string, ModuleDefinition> by name, in the order of the registry
     */
    public function activeModules(): array
    {
        return $this->active;
    }

    /**
     * The tabs of the active modules: first those the space ordered, in its order, then the others in the default
     * order of the registry.
     *
     * @return list<SpaceTab>
     */
    public function tabs(): array
    {
        return $this->tabs;
    }

    /**
     * Every setting of an installed module for this space: the value the space chose, or the default. A value stored
     * that the module no longer accepts — its bounds narrowed since — gives the default.
     *
     * @return array<string, bool|int|string>
     */
    public function settings(string $module): array
    {
        $definition = $this->registry->get($module);
        $chosen = $this->state->module($module)->settings ?? [];
        $values = [];

        foreach ($definition->settings as $name => $setting) {
            $values[$name] = $setting->default;

            if (\array_key_exists($name, $chosen)) {
                try {
                    $values[$name] = $setting->check($chosen[$name]);
                } catch (InvalidSetting) {
                    // The default, as documented above.
                }
            }
        }

        return $values;
    }

    public function setting(string $module, string $name): bool|int|string
    {
        $setting = $this->registry->get($module)->setting($name);

        return $this->settings($module)[$setting->name];
    }

    /**
     * The roles holding a permission in this space: those the space chose, or the default roles of the module. A
     * permission no installed module declares is held by no role.
     *
     * @return list<string>
     */
    public function rolesFor(string $permission): array
    {
        $module = $this->registry->moduleOf($permission);

        if (!$module instanceof ModuleDefinition) {
            return [];
        }

        return $this->state->roles[$permission] ?? $module->permissions[$permission]->defaultRoles;
    }

    /**
     * Whether a member holding these roles in the space has the permission: its module is active and one of the roles
     * holds it. The roles come from the application, which knows who is an organizer or a member of the space.
     *
     * @param list<string> $roles
     */
    public function allows(array $roles, string $permission): bool
    {
        $module = $this->registry->moduleOf($permission);

        if (!$module instanceof ModuleDefinition || !isset($this->active[$module->name])) {
            return false;
        }

        return [] !== array_intersect($roles, $this->rolesFor($permission));
    }

    /**
     * @return array<string, ModuleDefinition>
     */
    private function activeOf(ModuleRegistry $registry, SpaceState $state): array
    {
        $active = [];

        // Each module is judged after the modules it requires.
        foreach ($registry->dependencyOrder() as $name) {
            $module = $registry->get($name);

            if (!$state->isEnabled($name) || !$module->appliesTo($state->space->kind)) {
                continue;
            }

            foreach ($module->requires as $required) {
                if (!isset($active[$required])) {
                    continue 2;
                }
            }

            $active[$name] = true;
        }

        return array_filter($registry->all(), static fn (ModuleDefinition $module): bool => isset($active[$module->name]));
    }

    /**
     * @param array<string, ModuleDefinition> $active
     *
     * @return list<SpaceTab>
     */
    private function tabsOf(ModuleRegistry $registry, SpaceState $state, array $active): array
    {
        $tabs = [];
        $seen = [];

        foreach ([...$state->tabOrder, ...$registry->tabOrder()] as $name) {
            if (isset($seen[$name])) {
                continue;
            }

            $seen[$name] = true;
            $tab = isset($active[$name]) ? $active[$name]->tab : null;

            if (null !== $tab) {
                $tabs[] = new SpaceTab($name, $tab->route, $tab->label);
            }
        }

        return $tabs;
    }
}
