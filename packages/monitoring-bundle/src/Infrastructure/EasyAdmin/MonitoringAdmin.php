<?php

declare(strict_types=1);

namespace Phil\MonitoringBundle\Infrastructure\EasyAdmin;

use EasyCorp\Bundle\EasyAdminBundle\Config\Menu\ControllerMenuItem;
use EasyCorp\Bundle\EasyAdminBundle\Config\MenuItem;
use EasyCorp\Bundle\EasyAdminBundle\Contracts\Context\AdminContextInterface;
use Phil\MonitoringBundle\Infrastructure\Http\QueuesController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Translation\TranslatableMessage;
use Symfony\Contracts\Translation\TranslatableInterface;

/**
 * The page of the Messenger queues inside an EasyAdmin back office. When EasyAdminBundle is registered, the bundle
 * grafts `QueuesController` on every dashboard through `#[AdminRoute]`: the same page, role and forms, rendered in the
 * dashboard's layout, under routes EasyAdmin names after the dashboard's — `admin_queues_index` under a dashboard whose
 * route is `admin`. The dashboard's menu links to it:
 *
 *     public function configureMenuItems(): iterable
 *     {
 *         yield MonitoringAdmin::menuItem();
 *     }
 */
final class MonitoringAdmin
{
    /** The request attribute EasyAdmin keeps its context in, on the routes of a dashboard. */
    public const string CONTEXT_ATTRIBUTE = 'easyadmin_context';

    /** The layout of the page in a back office: EasyAdmin's content page, its main block filled. */
    public const string LAYOUT = '@PhilMonitoring/easyadmin/layout.html.twig';

    /** The bundle's route of each action, by the part of its name that `#[AdminRoute]` adds after the dashboard's. */
    public const array ROUTES = [
        'index' => [QueuesController::INDEX_ROUTE, '_queues_index'],
        'retry' => [QueuesController::RETRY_ROUTE, '_queues_retry'],
        'remove' => [QueuesController::REMOVE_ROUTE, '_queues_remove'],
    ];

    private function __construct()
    {
    }

    /**
     * The link to the page of the queues, on the dashboard that renders the menu; labelled in the `phil_monitoring`
     * domain unless a label is given.
     */
    public static function menuItem(TranslatableInterface|string|null $label = null, ?string $icon = 'fa fa-layer-group'): ControllerMenuItem
    {
        return MenuItem::linkTo(QueuesController::class, $label ?? new TranslatableMessage('menu.queues', [], 'phil_monitoring'), $icon)->setAction('index');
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
     * The route of each action for the request: the bundle's, or those of the dashboard it came through.
     *
     * @return array<key-of<self::ROUTES>, string>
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
