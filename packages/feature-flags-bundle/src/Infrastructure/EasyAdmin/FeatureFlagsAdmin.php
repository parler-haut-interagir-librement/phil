<?php

declare(strict_types=1);

namespace Phil\FeatureFlagsBundle\Infrastructure\EasyAdmin;

use EasyCorp\Bundle\EasyAdminBundle\Config\Menu\ControllerMenuItem;
use EasyCorp\Bundle\EasyAdminBundle\Config\MenuItem;
use EasyCorp\Bundle\EasyAdminBundle\Contracts\Context\AdminContextInterface;
use Phil\FeatureFlagsBundle\Infrastructure\Http\FlagAdminController;
use Symfony\Component\HttpFoundation\Request;

/**
 * The admin screens of the flags inside an EasyAdmin back office. When EasyAdminBundle is registered, the bundle
 * grafts `FlagAdminController` on every dashboard through `#[AdminRoute]`: the same screens, guard and forms,
 * rendered in the dashboard's layout, under routes EasyAdmin names after the dashboard's — `admin_flags_list` under a
 * dashboard whose route is `admin`. The dashboard's menu links to the list:
 *
 *     public function configureMenuItems(): iterable
 *     {
 *         yield FeatureFlagsAdmin::menuItem();
 *     }
 */
final class FeatureFlagsAdmin
{
    /** The request attribute EasyAdmin keeps its context in, on the routes of a dashboard. */
    public const string CONTEXT_ATTRIBUTE = 'easyadmin_context';

    /** The layout of the screens in a back office: EasyAdmin's content page, its main block filled. */
    public const string LAYOUT = '@PhilFeatureFlags/easyadmin/layout.html.twig';

    /** The bundle's route of each screen, by the part of its name that `#[AdminRoute]` adds after the dashboard's. */
    public const array ROUTES = [
        'list' => ['phil_feature_flags_admin_list', '_flags_list'],
        'create' => ['phil_feature_flags_admin_create', '_flags_create'],
        'show' => ['phil_feature_flags_admin_show', '_flags_show'],
        'toggle' => ['phil_feature_flags_admin_toggle', '_flags_toggle'],
        'edit' => ['phil_feature_flags_admin_edit', '_flags_edit'],
    ];

    private function __construct()
    {
    }

    /**
     * The link to the list of the flags, on the dashboard that renders the menu.
     */
    public static function menuItem(string $label = 'Feature flags', ?string $icon = 'fa fa-toggle-on'): ControllerMenuItem
    {
        return MenuItem::linkTo(FlagAdminController::class, $label, $icon)->setAction('list');
    }

    /**
     * The route of the dashboard the request was routed through, or `null` outside a back office.
     */
    public static function dashboardRoute(Request $request): ?string
    {
        $context = $request->attributes->get(self::CONTEXT_ATTRIBUTE);

        return $context instanceof AdminContextInterface ? $context->getDashboardRouteName() : null;
    }

    /**
     * The route of each screen for the request: the bundle's, or those of the dashboard it came through.
     *
     * @return array{list: string, create: string, show: string, toggle: string, edit: string}
     */
    public static function routes(Request $request): array
    {
        $dashboard = self::dashboardRoute($request);

        return array_map(
            static fn (array $route): string => null === $dashboard ? $route[0] : $dashboard.$route[1],
            self::ROUTES,
        );
    }
}
