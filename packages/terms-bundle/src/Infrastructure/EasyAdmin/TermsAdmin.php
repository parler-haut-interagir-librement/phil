<?php

declare(strict_types=1);

namespace Phil\TermsBundle\Infrastructure\EasyAdmin;

use EasyCorp\Bundle\EasyAdminBundle\Config\Menu\ControllerMenuItem;
use EasyCorp\Bundle\EasyAdminBundle\Config\MenuItem;
use EasyCorp\Bundle\EasyAdminBundle\Contracts\Context\AdminContextInterface;
use Phil\TermsBundle\Infrastructure\Http\TermsAdminController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Translation\TranslatableMessage;
use Symfony\Contracts\Translation\TranslatableInterface;

/**
 * The administration of the terms inside an EasyAdmin back office. When EasyAdminBundle is registered, the bundle
 * grafts `TermsAdminController` on every dashboard through `#[AdminRoute]`: the same pages, role and forms, rendered in
 * the dashboard's layout, under routes EasyAdmin names after the dashboard's — `admin_terms_list` under a dashboard
 * whose route is `admin`. The dashboard's menu links to the list:
 *
 *     public function configureMenuItems(): iterable
 *     {
 *         yield TermsAdmin::menuItem();
 *     }
 */
final class TermsAdmin
{
    /** The request attribute EasyAdmin keeps its context in, on the routes of a dashboard. */
    public const string CONTEXT_ATTRIBUTE = 'easyadmin_context';

    /** The layout of the pages in a back office: EasyAdmin's content page, its main block filled. */
    public const string LAYOUT = '@PhilTerms/easyadmin/layout.html.twig';

    /** The bundle's route of each page, by the part of its name that `#[AdminRoute]` adds after the dashboard's. */
    public const array ROUTES = [
        'list' => [TermsAdminController::LIST_ROUTE, '_terms_list'],
        'publish' => [TermsAdminController::PUBLISH_ROUTE, '_terms_publish'],
    ];

    private function __construct()
    {
    }

    /**
     * The link to the policies and their versions, on the dashboard that renders the menu; labelled in the
     * `phil_terms` domain unless a label is given.
     */
    public static function menuItem(TranslatableInterface|string|null $label = null, ?string $icon = 'fa fa-file-contract'): ControllerMenuItem
    {
        return MenuItem::linkTo(TermsAdminController::class, $label ?? new TranslatableMessage('menu.terms', [], 'phil_terms'), $icon)->setAction('list');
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
     * The route of each page for the request: the bundle's, or those of the dashboard it came through.
     *
     * @return array{list: string, publish: string}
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
