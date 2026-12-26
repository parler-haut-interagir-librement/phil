<?php

declare(strict_types=1);

namespace Phil\SpacesBundle\Application;

use Phil\Spaces\Exception\ConcurrentModification;
use Phil\Spaces\Exception\InvalidSetting;
use Phil\Spaces\Exception\InvalidSpace;
use Phil\Spaces\Exception\ModuleDependencyMissing;
use Phil\Spaces\Exception\ModuleStillRequired;
use Phil\Spaces\Exception\UnknownModule;
use Phil\Spaces\ModuleDefinition;
use Phil\Spaces\SpaceRef;
use Phil\Spaces\Spaces;
use Phil\Spaces\SpaceTab;

/**
 * The changes the pages make to a space. Each one names the version of the space the person was looking at, and is
 * refused with ConcurrentModification when someone else changed the space since.
 *
 * It checks no right: the caller asks for PHIL_SPACES_MANAGE first.
 */
final readonly class SpaceAdministration
{
    public function __construct(
        private Spaces $spaces,
    ) {
    }

    /**
     * @throws UnknownModule           when no module of that name applies to the space
     * @throws ModuleDependencyMissing when a module it requires is not active
     * @throws ConcurrentModification
     */
    public function enable(SpaceRef $space, string $module, int $version): void
    {
        $definition = $this->module($space, $module);
        $this->expect($space, $version);
        $this->spaces->enable($space, $definition->name);
    }

    /**
     * @throws UnknownModule          when no module of that name applies to the space
     * @throws ModuleStillRequired    when an active module requires it
     * @throws ConcurrentModification
     */
    public function disable(SpaceRef $space, string $module, int $version): void
    {
        $definition = $this->module($space, $module);
        $this->expect($space, $version);
        $this->spaces->disable($space, $definition->name);
    }

    /**
     * Sets the settings given. A value equal to the default is not kept: the space then follows the default, should
     * the module change it.
     *
     * @param array<string, mixed> $settings the values by setting; one left out does not change
     *
     * @throws UnknownModule          when no module of that name applies to the space
     * @throws InvalidSetting         when a value is refused; nothing is saved
     * @throws InvalidSpace           when the space would keep more than its bound
     * @throws ConcurrentModification
     */
    public function configure(SpaceRef $space, string $module, array $settings, int $version): void
    {
        $definition = $this->module($space, $module);
        $values = [];

        foreach ($settings as $name => $value) {
            $setting = $definition->setting($name);
            $checked = $setting->check($value);
            $values[$name] = $checked === $setting->default ? null : $checked;
        }

        $this->expect($space, $version);
        $this->spaces->configure($space, $definition->name, $values);
    }

    /**
     * Gives every setting of the module back its default.
     *
     * @throws UnknownModule          when no module of that name applies to the space
     * @throws ConcurrentModification
     */
    public function resetSettings(SpaceRef $space, string $module, int $version): void
    {
        $definition = $this->module($space, $module);
        $this->expect($space, $version);
        $this->spaces->configure($space, $definition->name, array_fill_keys(array_keys($definition->settings), null));
    }

    /**
     * Chooses the roles that hold permissions of the module. The roles equal to the default ones are not kept: the
     * space then follows the default. Each permission is saved on its own, so a concurrent change may stop the list
     * midway.
     *
     * @param array<string, list<string>> $roles the roles by permission; one left out does not change
     *
     * @throws UnknownModule          when no module of that name applies to the space, or it has no such permission
     * @throws InvalidSpace           when a role is refused, or the space would keep more than its bound
     * @throws ConcurrentModification
     */
    public function giveRoles(SpaceRef $space, string $module, array $roles, int $version): void
    {
        $definition = $this->module($space, $module);

        foreach (array_keys($roles) as $permission) {
            if (!isset($definition->permissions[$permission])) {
                throw UnknownModule::because(\sprintf('The module "%s" has no such permission.', $definition->name));
            }
        }

        foreach ($roles as $permission => $chosen) {
            $this->expect($space, $version);

            if ($this->same($chosen, $this->spaces->view($space)->rolesFor($permission))) {
                continue;
            }

            if ($this->same($chosen, $definition->permissions[$permission]->defaultRoles)) {
                $this->spaces->resetRoles($space, $permission);
            } else {
                $this->spaces->setRoles($space, $permission, $chosen);
            }

            ++$version;
        }
    }

    /**
     * Gives every permission of the module back its default roles.
     *
     * @throws UnknownModule          when no module of that name applies to the space
     * @throws ConcurrentModification
     */
    public function resetRoles(SpaceRef $space, string $module, int $version): void
    {
        $definition = $this->module($space, $module);

        foreach (array_keys($definition->permissions) as $permission) {
            $this->expect($space, $version);

            if ($this->spaces->resetRoles($space, $permission)) {
                ++$version;
            }
        }
    }

    /**
     * Swaps the tab of an active module with the one shown before or after it; the first does not go up, nor the last
     * down. The tabs of the modules turned off keep their place for the day they come back.
     *
     * @throws UnknownModule          when the module shows no tab in the space
     * @throws ConcurrentModification
     */
    public function moveTab(SpaceRef $space, string $module, TabMove $move, int $version): void
    {
        $this->expect($space, $version);
        $shown = array_map(static fn (SpaceTab $tab): string => $tab->module, $this->spaces->view($space)->tabs());
        $position = array_search($module, $shown, true);

        if (false === $position) {
            throw UnknownModule::because('This module shows no tab in the space.');
        }

        $neighbour = $shown[TabMove::Up === $move ? $position - 1 : $position + 1] ?? null;

        if (null === $neighbour) {
            return;
        }

        $this->spaces->reorderTabs($space, array_map(static fn (string $name): string => match ($name) {
            $module => $neighbour,
            $neighbour => $module,
            default => $name,
        }, $this->tabOrder($space)));
    }

    /**
     * Gives the tabs back the order the modules ask for.
     *
     * @throws ConcurrentModification
     */
    public function resetTabs(SpaceRef $space, int $version): void
    {
        $this->expect($space, $version);
        $this->spaces->reorderTabs($space, []);
    }

    /**
     * @throws UnknownModule when no module of that name applies to the space
     */
    public function module(SpaceRef $space, string $module): ModuleDefinition
    {
        return $this->spaces->registry()->availableFor($space->kind)[$module] ?? throw UnknownModule::because('No such module applies to the space.');
    }

    /**
     * Every module with a tab that applies to the space, active or not, in the order the tabs are shown.
     *
     * @return list<string>
     */
    private function tabOrder(SpaceRef $space): array
    {
        $registry = $this->spaces->registry();
        $available = $registry->availableFor($space->kind);
        $order = array_unique([...$this->spaces->state($space)->tabOrder, ...$registry->tabOrder()]);

        return array_values(array_filter($order, static fn (string $name): bool => null !== ($available[$name]->tab ?? null)));
    }

    private function expect(SpaceRef $space, int $version): void
    {
        if ($this->spaces->state($space)->version !== $version) {
            throw ConcurrentModification::because('The space changed since its page was shown.');
        }
    }

    /**
     * @param list<string> $some
     * @param list<string> $others
     */
    private function same(array $some, array $others): bool
    {
        return [] === array_diff($some, $others) && [] === array_diff($others, $some);
    }
}
