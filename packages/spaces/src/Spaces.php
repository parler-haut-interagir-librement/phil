<?php

declare(strict_types=1);

namespace Phil\Spaces;

use Phil\Spaces\Contract\SpaceStoreInterface;
use Phil\Spaces\Event\ModuleConfigured;
use Phil\Spaces\Event\ModuleDisabled;
use Phil\Spaces\Event\ModuleEnabled;
use Phil\Spaces\Event\PermissionRolesChanged;
use Phil\Spaces\Event\TabsReordered;
use Phil\Spaces\Exception\ConcurrentModification;
use Phil\Spaces\Exception\InvalidSetting;
use Phil\Spaces\Exception\InvalidSpace;
use Phil\Spaces\Exception\ModuleDependencyMissing;
use Phil\Spaces\Exception\ModuleNotAvailable;
use Phil\Spaces\Exception\ModuleStillRequired;
use Phil\Spaces\Exception\UnknownModule;
use Psr\EventDispatcher\EventDispatcherInterface;

/**
 * The modules of each space: enabled and disabled, configured, their tabs ordered and their permissions given to the
 * roles of the space, each change saved under the version read and then dispatched.
 *
 * Holds no state between calls: the registry is immutable and every state comes from the store, so one instance
 * serves every request of a worker. A change that meets a concurrent one throws ConcurrentModification and saves
 * nothing; the caller reads again and decides.
 */
final readonly class Spaces
{
    /** At most this many permissions of a space have roles chosen by the space. */
    public const int MAX_ROLE_CHOICES = 1024;

    public function __construct(
        private ModuleRegistry $registry,
        private SpaceStoreInterface $store,
        private ?EventDispatcherInterface $dispatcher = null,
    ) {
    }

    public function registry(): ModuleRegistry
    {
        return $this->registry;
    }

    /**
     * What the space chose, as stored, or an empty state at version 0.
     */
    public function state(SpaceRef $space): SpaceState
    {
        return $this->store->find($space) ?? SpaceState::empty($space);
    }

    /**
     * What the space shows, read once: its active modules, tabs, settings and permissions.
     */
    public function view(SpaceRef $space): SpaceView
    {
        return new SpaceView($this->registry, $this->state($space));
    }

    /**
     * Enables a module, with settings to set at the same time; a module enabled again finds the settings it had.
     *
     * @param array<array-key, mixed> $settings values by setting name, null giving a setting back its default
     *
     * @return bool whether anything changed
     *
     * @throws UnknownModule           when no module of that name is installed
     * @throws ModuleNotAvailable      when the module does not apply to the kind of the space
     * @throws ModuleDependencyMissing when a module it requires is not active in the space
     * @throws InvalidSetting          when a setting is unknown or its value refused; nothing is saved
     * @throws ConcurrentModification  when the space changed since it was read
     */
    public function enable(SpaceRef $space, string $module, array $settings = []): bool
    {
        $definition = $this->available($space, $module);
        $state = $this->state($space);
        $view = new SpaceView($this->registry, $state);
        $missing = [];

        foreach ($definition->requires as $required) {
            if (!$view->isActive($required)) {
                $missing[] = $required;
            }
        }

        if ([] !== $missing) {
            throw ModuleDependencyMissing::because(\sprintf('The module "%s" requires %s, not enabled in the space "%s".', $definition->name, $this->quoted($missing), $space->key()));
        }

        $current = $state->module($definition->name) ?? new ModuleState(false);
        [$values, $changed] = $this->merge($definition, $current->settings, $settings);
        $wasEnabled = $current->enabled;

        if ($wasEnabled && [] === $changed) {
            return false;
        }

        $this->save($state, $state->withModule($definition->name, new ModuleState(true, $values)));

        if (!$wasEnabled) {
            $this->dispatch(new ModuleEnabled($space->kind, $space->id, $definition->name));
        }

        if ([] !== $changed) {
            $this->dispatch(new ModuleConfigured($space->kind, $space->id, $definition->name, $changed));
        }

        return true;
    }

    /**
     * Disables a module: its tab and its permissions go, its settings and its content stay.
     *
     * @return bool whether anything changed
     *
     * @throws UnknownModule          when no module of that name is installed
     * @throws ModuleStillRequired    when an active module of the space requires it
     * @throws ConcurrentModification when the space changed since it was read
     */
    public function disable(SpaceRef $space, string $module): bool
    {
        $definition = $this->registry->get(Identifier::name($module, 'module'));
        $state = $this->state($space);
        $current = $state->module($definition->name);

        if (!$current instanceof ModuleState || !$current->enabled) {
            return false;
        }

        $view = new SpaceView($this->registry, $state);
        $dependents = [];

        foreach ($this->registry->dependentsOf($definition->name) as $dependent) {
            if ($view->isActive($dependent)) {
                $dependents[] = $dependent;
            }
        }

        if ([] !== $dependents) {
            throw ModuleStillRequired::because(\sprintf('The module "%s" is required by %s, enabled in the space "%s": disable them first.', $definition->name, $this->quoted($dependents), $space->key()));
        }

        $this->save($state, $state->withModule($definition->name, $current->withEnabled(false)));
        $this->dispatch(new ModuleDisabled($space->kind, $space->id, $definition->name));

        return true;
    }

    /**
     * Sets settings of a module, enabled or not; null gives a setting back its default.
     *
     * @param array<array-key, mixed> $settings values by setting name
     *
     * @return list<string> the names of the settings that changed
     *
     * @throws UnknownModule          when no module of that name is installed
     * @throws ModuleNotAvailable     when the module does not apply to the kind of the space
     * @throws InvalidSetting         when a setting is unknown or its value refused; nothing is saved
     * @throws ConcurrentModification when the space changed since it was read
     */
    public function configure(SpaceRef $space, string $module, array $settings): array
    {
        $definition = $this->available($space, $module);
        $state = $this->state($space);
        $current = $state->module($definition->name) ?? new ModuleState(false);
        [$values, $changed] = $this->merge($definition, $current->settings, $settings);

        if ([] === $changed) {
            return [];
        }

        $this->save($state, $state->withModule($definition->name, $current->withSettings($values)));
        $this->dispatch(new ModuleConfigured($space->kind, $space->id, $definition->name, $changed));

        return $changed;
    }

    /**
     * Puts these tabs first, in this order; the tabs of the other active modules follow in the default order.
     *
     * @param list<string> $modules modules that have a tab, each once
     *
     * @return bool whether anything changed
     *
     * @throws UnknownModule          when a module is not installed or has no tab
     * @throws InvalidSpace           when a module is named twice
     * @throws ConcurrentModification when the space changed since it was read
     */
    public function reorderTabs(SpaceRef $space, array $modules): bool
    {
        if (\count($modules) > ModuleRegistry::MAX_MODULES) {
            throw InvalidSpace::because(\sprintf('An order of tabs names at most %d modules.', ModuleRegistry::MAX_MODULES));
        }

        foreach ($modules as $module) {
            if (!$this->registry->get(Identifier::name($module, 'module'))->tab instanceof Tab) {
                throw UnknownModule::because(\sprintf('The module "%s" has no tab to order.', $module));
            }
        }

        if (\count(array_unique($modules)) !== \count($modules)) {
            throw InvalidSpace::because('An order of tabs names each module once.');
        }

        $state = $this->state($space);

        if ($state->tabOrder === $modules) {
            return false;
        }

        $this->save($state, $state->withTabOrder($modules));
        $this->dispatch(new TabsReordered($space->kind, $space->id));

        return true;
    }

    /**
     * Chooses the roles of the space that hold a permission, instead of its default roles; an empty list gives it to
     * no role.
     *
     * @param list<string> $roles
     *
     * @return bool whether anything changed
     *
     * @throws UnknownModule          when no installed module declares the permission
     * @throws InvalidSpace           when a role is refused or there are too many
     * @throws ConcurrentModification when the space changed since it was read
     */
    public function setRoles(SpaceRef $space, string $permission, array $roles): bool
    {
        $this->permission($permission);

        if (\count($roles) > Permission::MAX_ROLES) {
            throw InvalidSpace::because(\sprintf('A permission is held by at most %d roles.', Permission::MAX_ROLES));
        }

        $unique = [];

        foreach ($roles as $role) {
            $unique[Identifier::name($role, 'role')] = true;
        }

        $roles = array_keys($unique);
        $state = $this->state($space);

        if (($state->roles[$permission] ?? null) === $roles) {
            return false;
        }

        if (!isset($state->roles[$permission]) && \count($state->roles) >= self::MAX_ROLE_CHOICES) {
            throw InvalidSpace::because(\sprintf('A space chooses the roles of at most %d permissions.', self::MAX_ROLE_CHOICES));
        }

        $this->save($state, $state->withRoles($permission, $roles));
        $this->dispatch(new PermissionRolesChanged($space->kind, $space->id, $permission));

        return true;
    }

    /**
     * Gives a permission back the default roles of its module.
     *
     * @return bool whether anything changed
     *
     * @throws UnknownModule          when no installed module declares the permission
     * @throws ConcurrentModification when the space changed since it was read
     */
    public function resetRoles(SpaceRef $space, string $permission): bool
    {
        $this->permission($permission);
        $state = $this->state($space);

        if (!isset($state->roles[$permission])) {
            return false;
        }

        $this->save($state, $state->withRoles($permission, null));
        $this->dispatch(new PermissionRolesChanged($space->kind, $space->id, $permission));

        return true;
    }

    /**
     * Forgets everything the space chose, when the group or the organization is deleted.
     */
    public function forget(SpaceRef $space): void
    {
        $this->store->remove($space);
    }

    private function available(SpaceRef $space, string $module): ModuleDefinition
    {
        $definition = $this->registry->get(Identifier::name($module, 'module'));

        if (!$definition->appliesTo($space->kind)) {
            throw ModuleNotAvailable::because(\sprintf('The module "%s" does not apply to a space of kind "%s".', $definition->name, $space->kind));
        }

        return $definition;
    }

    private function permission(string $permission): void
    {
        Identifier::permission($permission);

        if (!$this->registry->moduleOf($permission) instanceof ModuleDefinition) {
            throw UnknownModule::because(\sprintf('No installed module declares the permission "%s".', $permission));
        }
    }

    private function save(SpaceState $read, SpaceState $changed): void
    {
        $this->store->save($changed->withVersion($read->version + 1), $read->version);
    }

    private function dispatch(object $event): void
    {
        $this->dispatcher?->dispatch($event);
    }

    /**
     * The settings stored after the change, each value checked, and the names of those that changed.
     *
     * @param array<string, bool|int|string> $stored
     * @param array<array-key, mixed>        $settings a form may give a key PHP reads as a number
     *
     * @return array{array<string, bool|int|string>, list<string>}
     */
    private function merge(ModuleDefinition $definition, array $stored, array $settings): array
    {
        $changed = [];

        foreach ($settings as $name => $value) {
            $setting = $definition->setting((string) $name);

            if (null === $value) {
                if (\array_key_exists($setting->name, $stored)) {
                    unset($stored[$setting->name]);
                    $changed[] = $setting->name;
                }

                continue;
            }

            $checked = $setting->check($value);

            if (!\array_key_exists($setting->name, $stored) || $stored[$setting->name] !== $checked) {
                $stored[$setting->name] = $checked;
                $changed[] = $setting->name;
            }
        }

        return [$stored, $changed];
    }

    /**
     * @param list<string> $names
     */
    private function quoted(array $names): string
    {
        return '"'.implode('", "', $names).'"';
    }
}
