<?php

declare(strict_types=1);

namespace Phil\SpacesBundle\Infrastructure\Http;

use Closure;
use Phil\Spaces\Exception\ConcurrentModification;
use Phil\Spaces\Exception\InvalidSpace;
use Phil\Spaces\Exception\ModuleDependencyMissing;
use Phil\Spaces\Exception\ModuleStillRequired;
use Phil\Spaces\Exception\UnknownModule;
use Phil\Spaces\ModuleDefinition;
use Phil\Spaces\SpaceRef;
use Phil\Spaces\Spaces;
use Phil\SpacesBundle\Application\SpaceAdministration;
use Phil\SpacesBundle\Application\TabMove;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * The pages where those who manage a space turn its modules on and off, set them, order their tabs and choose who holds
 * their permissions. Every page works without a script.
 */
final readonly class SpaceModulesController
{
    public const string INDEX_ROUTE = 'phil_spaces_modules';

    public const string ENABLE_ROUTE = 'phil_spaces_module_enable';

    public const string DISABLE_ROUTE = 'phil_spaces_module_disable';

    public const string SETTINGS_ROUTE = 'phil_spaces_module_settings';

    public const string PERMISSIONS_ROUTE = 'phil_spaces_module_permissions';

    public const string MOVE_TAB_ROUTE = 'phil_spaces_tab_move';

    public const string RESET_TABS_ROUTE = 'phil_spaces_tabs_reset';

    public function __construct(
        private SpaceGuard $guard,
        private Spaces $spaces,
        private SpaceAdministration $administration,
        private ModuleList $modules,
        private ModuleLabels $labels,
        private SettingsForm $settingsForm,
    ) {
    }

    public function index(Request $request, string $kind, string $id): Response
    {
        return $this->page($request, $this->guard->open($request, $kind, $id));
    }

    public function enable(Request $request, string $kind, string $id, string $module): Response
    {
        $space = $this->guard->open($request, $kind, $id);

        return $this->change($request, $space, 'enabled', $this->moduleAnchor($module), function (int $version) use ($space, $module): void {
            $this->administration->enable($space, $module, $version);
        });
    }

    public function disable(Request $request, string $kind, string $id, string $module): Response
    {
        $space = $this->guard->open($request, $kind, $id);

        return $this->change($request, $space, 'disabled', $this->moduleAnchor($module), function (int $version) use ($space, $module): void {
            $this->administration->disable($space, $module, $version);
        });
    }

    public function moveTab(Request $request, string $kind, string $id, string $module): Response
    {
        $space = $this->guard->open($request, $kind, $id);
        $move = TabMove::tryFrom($request->request->getString('move')) ?? throw new BadRequestHttpException('A tab moves "up" or "down".');

        return $this->change($request, $space, 'tabs', 'phil-spaces-tab-'.$module, function (int $version) use ($space, $module, $move): void {
            $this->administration->moveTab($space, $module, $move, $version);
        });
    }

    public function resetTabs(Request $request, string $kind, string $id): Response
    {
        $space = $this->guard->open($request, $kind, $id);

        return $this->change($request, $space, 'tabs', 'phil-spaces-tabs', function (int $version) use ($space): void {
            $this->administration->resetTabs($space, $version);
        });
    }

    public function settings(Request $request, string $kind, string $id, string $module): Response
    {
        $space = $this->guard->open($request, $kind, $id);
        $definition = $this->module($space, $module);

        if ([] === $definition->settings) {
            throw new NotFoundHttpException('This module has no setting.');
        }

        if (!$request->isMethod('POST')) {
            return $this->settingsPage($request, $space, $definition, $this->spaces->view($space)->settings($module));
        }

        $version = $this->versionSeen($request);

        if ($request->request->has('reset')) {
            return $this->change($request, $space, 'settings', $this->moduleAnchor($module), function (int $version) use ($space, $module): void {
                $this->administration->resetSettings($space, $module, $version);
            });
        }

        $this->expectWhole($request);
        $values = $this->settingsForm->read($definition, $request);
        $refused = $this->settingsForm->refused($definition, $values);

        if ([] !== $refused) {
            // The version the person saw: a change made meanwhile is still told at the next save.
            return $this->settingsPage($request, $space, $definition, $values, $refused, 'refused', $version);
        }

        try {
            $this->administration->configure($space, $module, $values, $version);
        } catch (ConcurrentModification) {
            return $this->settingsPage($request, $space, $definition, $values, [], 'stale');
        } catch (InvalidSpace) {
            return $this->settingsPage($request, $space, $definition, $values, [], 'too_much', $version);
        }

        return $this->guard->done($space, 'settings', $this->moduleAnchor($module));
    }

    public function permissions(Request $request, string $kind, string $id, string $module): Response
    {
        $space = $this->guard->open($request, $kind, $id);
        $definition = $this->module($space, $module);

        if ([] === $definition->permissions) {
            throw new NotFoundHttpException('This module has no permission.');
        }

        $current = $this->currentRoles($space, $definition);

        if (!$request->isMethod('POST')) {
            return $this->permissionsPage($request, $space, $definition, $current);
        }

        if ($request->request->has('reset')) {
            return $this->change($request, $space, 'permissions', $this->moduleAnchor($module), function (int $version) use ($space, $module): void {
                $this->administration->resetRoles($space, $module, $version);
            });
        }

        $this->expectWhole($request);
        $chosen = $this->chosenRoles($request, $space, $current);
        $version = $this->versionSeen($request);

        try {
            $this->administration->giveRoles($space, $module, $chosen, $version);
        } catch (ConcurrentModification) {
            return $this->permissionsPage($request, $space, $definition, $chosen, 'stale');
        } catch (InvalidSpace) {
            return $this->permissionsPage($request, $space, $definition, $chosen, 'too_much');
        }

        return $this->guard->done($space, 'permissions', $this->moduleAnchor($module));
    }

    /**
     * @param Closure(int): void $change given the version of the space the person was looking at
     */
    private function change(Request $request, SpaceRef $space, string $outcome, string $fragment, Closure $change): Response
    {
        try {
            $change($this->versionSeen($request));
        } catch (ConcurrentModification) {
            return $this->page($request, $space, 'stale', Response::HTTP_CONFLICT);
        } catch (ModuleDependencyMissing) {
            return $this->page($request, $space, 'dependency_missing', Response::HTTP_UNPROCESSABLE_ENTITY);
        } catch (ModuleStillRequired) {
            return $this->page($request, $space, 'still_required', Response::HTTP_UNPROCESSABLE_ENTITY);
        } catch (UnknownModule $unknownModule) {
            throw new NotFoundHttpException('No such module.', $unknownModule);
        } catch (InvalidSpace) {
            return $this->page($request, $space, 'too_much', Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        return $this->guard->done($space, $outcome, $fragment);
    }

    private function page(Request $request, SpaceRef $space, ?string $error = null, int $status = Response::HTTP_OK): Response
    {
        return $this->guard->render($request, $space, 'modules', $this->modules->of($space) + ['error' => $error], $status);
    }

    /**
     * @param array<string, mixed> $values  the values entered, by setting
     * @param list<string>         $refused
     */
    private function settingsPage(Request $request, SpaceRef $space, ModuleDefinition $module, array $values, array $refused = [], ?string $error = null, ?int $version = null): Response
    {
        return $this->guard->render($request, $space, 'settings', [
            'module_label' => $this->labels->text($module->label),
            // A setting the form did not send shows what the space keeps, not the default the next save would write.
            'fields' => $this->settingsForm->fields($module, $values + $this->spaces->view($space)->settings($module->name), $refused),
            'version' => $version ?? $this->spaces->state($space)->version,
            'error' => $error,
        ], $this->statusOf($error));
    }

    /**
     * @param array<string, list<string>> $roles the roles ticked, by permission
     */
    private function permissionsPage(Request $request, SpaceRef $space, ModuleDefinition $module, array $roles, ?string $error = null): Response
    {
        return $this->guard->render($request, $space, 'permissions', [
            'module_label' => $this->labels->text($module->label),
            'permissions' => $this->modules->permissions($module),
            'roles' => $this->guard->roles($space),
            'chosen' => $roles,
            'version' => $this->spaces->state($space)->version,
            'error' => $error,
        ], $this->statusOf($error));
    }

    private function statusOf(?string $error): int
    {
        return match ($error) {
            null => Response::HTTP_OK,
            'stale' => Response::HTTP_CONFLICT,
            default => Response::HTTP_UNPROCESSABLE_ENTITY,
        };
    }

    private function module(SpaceRef $space, string $module): ModuleDefinition
    {
        try {
            return $this->administration->module($space, $module);
        } catch (UnknownModule $unknownModule) {
            throw new NotFoundHttpException('No such module.', $unknownModule);
        }
    }

    /**
     * @return array<string, list<string>> by permission
     */
    private function currentRoles(SpaceRef $space, ModuleDefinition $module): array
    {
        $view = $this->spaces->view($space);
        $roles = [];

        foreach (array_keys($module->permissions) as $permission) {
            $roles[$permission] = $view->rolesFor($permission);
        }

        return $roles;
    }

    /**
     * The roles ticked, among those of the kind of space. A role that holds a permission without being one of them, so
     * that the page cannot show it, keeps it.
     *
     * @param array<string, list<string>> $current
     *
     * @return array<string, list<string>> by permission
     */
    private function chosenRoles(Request $request, SpaceRef $space, array $current): array
    {
        $sent = $request->request->all('roles');
        $known = array_keys($this->guard->roles($space));
        $chosen = [];

        foreach ($current as $permission => $held) {
            $ticked = $sent[$permission] ?? [];
            $chosen[$permission] = [
                ...array_filter($known, static fn (string $role): bool => \is_array($ticked) && \in_array($role, $ticked, true)),
                ...array_diff($held, $known),
            ];
        }

        return $chosen;
    }

    /**
     * The version of the space the person was looking at; a form that names none is told that the space changed.
     */
    private function versionSeen(Request $request): int
    {
        return $request->request->getInt('version', \PHP_INT_MIN);
    }

    /**
     * A box missing from the form reads as not ticked: a form cut short by PHP would turn off what it lost.
     */
    private function expectWhole(Request $request): void
    {
        if (!$request->request->has('complete')) {
            throw new BadRequestHttpException('The form arrived cut short: PHP reads at most "max_input_vars" fields.');
        }
    }

    private function moduleAnchor(string $module): string
    {
        return 'phil-spaces-module-'.$module;
    }
}
