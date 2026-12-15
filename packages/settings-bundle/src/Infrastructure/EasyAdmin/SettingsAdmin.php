<?php

declare(strict_types=1);

namespace Phil\SettingsBundle\Infrastructure\EasyAdmin;

use EasyCorp\Bundle\EasyAdminBundle\Config\Menu\ControllerMenuItem;
use EasyCorp\Bundle\EasyAdminBundle\Config\MenuItem;
use EasyCorp\Bundle\EasyAdminBundle\Contracts\Context\AdminContextInterface;
use Phil\SettingsBundle\Infrastructure\Http\Routes;
use Phil\SettingsBundle\Infrastructure\Http\SettingsController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Translation\TranslatableMessage;
use Symfony\Contracts\Translation\TranslatableInterface;

/**
 * The site's settings inside an EasyAdmin back office. When EasyAdminBundle is registered, the bundle grafts the page
 * of the site's settings on every dashboard through `#[AdminRoute]`: the same sections, roles and forms, rendered in
 * the dashboard's layout, under a route EasyAdmin names after the dashboard's — `admin_settings_site` under a dashboard
 * whose route is `admin`. The preferences stay on the bundle's routes. The dashboard's menu links to the page:
 *
 *     public function configureMenuItems(): iterable
 *     {
 *         yield SettingsAdmin::menuItem();
 *     }
 */
final class SettingsAdmin
{
    /** The request attribute EasyAdmin keeps its context in, on the routes of a dashboard. */
    public const string CONTEXT_ATTRIBUTE = 'easyadmin_context';

    /** The layout of the page in a back office: EasyAdmin's content page, its main block filled. */
    public const string LAYOUT = '@PhilSettings/easyadmin/layout.html.twig';

    /** The part of the page's route name that `#[AdminRoute]` adds after the dashboard's. */
    public const string SITE_ROUTE_SUFFIX = '_settings_site';

    private function __construct()
    {
    }

    /**
     * The link to the site's settings, on the dashboard that renders the menu; labelled in the `phil_settings` domain
     * unless a label is given.
     */
    public static function menuItem(TranslatableInterface|string|null $label = null, ?string $icon = 'fa fa-sliders'): ControllerMenuItem
    {
        return MenuItem::linkTo(SettingsController::class, $label ?? new TranslatableMessage('phil_settings.title.site', [], 'phil_settings'), $icon)->setAction('site');
    }

    /**
     * @return list<ControllerMenuItem>
     */
    public static function menuItems(): array
    {
        return [self::menuItem()];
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
     * The route of the site's settings for the request: the bundle's, or that of the dashboard it came through.
     */
    public static function siteRoute(Request $request): string
    {
        $dashboard = self::dashboardRoute($request);

        return null === $dashboard ? Routes::SITE : $dashboard.self::SITE_ROUTE_SUFFIX;
    }
}
