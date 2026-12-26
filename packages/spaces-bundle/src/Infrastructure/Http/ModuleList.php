<?php

declare(strict_types=1);

namespace Phil\SpacesBundle\Infrastructure\Http;

use Phil\Spaces\ModuleDefinition;
use Phil\Spaces\ModuleRegistry;
use Phil\Spaces\SpaceRef;
use Phil\Spaces\Spaces;

/**
 * What the page of a space lists: the modules it may turn on, with what stops each from changing, and its tabs.
 */
final readonly class ModuleList
{
    public function __construct(
        private Spaces $spaces,
        private ModuleLabels $labels,
    ) {
    }

    /**
     * @return array{version: int, modules: list<array<string, mixed>>, tabs: list<array{module: string, label: string}>, has_tab_order: bool}
     */
    public function of(SpaceRef $space): array
    {
        $registry = $this->spaces->registry();
        $state = $this->spaces->state($space);
        $view = $this->spaces->view($space);
        $isInactive = static fn (string $module): bool => !$view->isActive($module);
        $modules = [];

        foreach ($registry->availableFor($space->kind) as $name => $module) {
            $modules[] = [
                'name' => $name,
                'label' => $this->labels->text($module->label),
                'enabled' => $state->isEnabled($name),
                'missing' => $this->named($registry, array_values(array_filter($module->requires, $isInactive))),
                'dependents' => $this->named($registry, array_values(array_filter($registry->dependentsOf($name), $view->isActive(...)))),
                'has_settings' => [] !== $module->settings,
                'has_permissions' => [] !== $module->permissions,
            ];
        }

        $tabs = [];

        foreach ($view->tabs() as $tab) {
            $tabs[] = ['module' => $tab->module, 'label' => $this->labels->text($tab->label)];
        }

        return ['version' => $state->version, 'modules' => $modules, 'tabs' => $tabs, 'has_tab_order' => [] !== $state->tabOrder];
    }

    /**
     * @return array<string, string> the label by permission
     */
    public function permissions(ModuleDefinition $module): array
    {
        $labels = [];

        foreach (array_keys($module->permissions) as $permission) {
            $labels[$permission] = $this->labels->permission($module, $permission);
        }

        return $labels;
    }

    /**
     * @param list<string> $modules
     *
     * @return list<string> their labels
     */
    private function named(ModuleRegistry $registry, array $modules): array
    {
        return array_map(fn (string $module): string => $this->labels->text($registry->get($module)->label), $modules);
    }
}
