<?php

declare(strict_types=1);

namespace Phil\MediaBundle\Infrastructure\EasyAdmin;

use EasyCorp\Bundle\EasyAdminBundle\Config\Menu\ControllerMenuItem;
use EasyCorp\Bundle\EasyAdminBundle\Config\MenuItem;
use EasyCorp\Bundle\EasyAdminBundle\Contracts\Context\AdminContextInterface;
use Phil\MediaBundle\Infrastructure\Admin\MediaAdminController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Contracts\Translation\TranslatableInterface;

/**
 * The file explorer inside an EasyAdmin back office. When EasyAdminBundle is registered, the bundle grafts the explorer
 * on every dashboard through `#[AdminRoute]`: the same listing, forms, access and stateless CSRF tokens, every change
 * through `MediaLibrary`, rendered in the dashboard's layout under routes EasyAdmin names after the dashboard's —
 * `admin_media_index` under a dashboard whose route is `admin`. The dashboard's menu links to it:
 *
 *     public function configureMenuItems(): iterable
 *     {
 *         yield MenuItem::section('Content');
 *         yield MediaAdmin::menuItem();
 *     }
 */
final class MediaAdmin
{
    /** The request attribute EasyAdmin keeps its context in, on the routes of a dashboard. */
    public const string CONTEXT_ATTRIBUTE = 'easyadmin_context';

    /** The layout of the pages in a back office: EasyAdmin's content page, its main block filled. */
    public const string LAYOUT = '@PhilMedia/easyadmin/layout.html.twig';

    /** The bundle's route of each page, by the part of its name that `#[AdminRoute]` adds after the dashboard's. */
    public const array ROUTES = [
        'index' => [MediaAdminController::INDEX_ROUTE, '_media_index'],
        'upload' => [MediaAdminController::UPLOAD_ROUTE, '_media_upload'],
        'collection' => [MediaAdminController::COLLECTION_ROUTE, '_media_collection'],
        'rename' => [MediaAdminController::RENAME_ROUTE, '_media_rename'],
        'move' => [MediaAdminController::MOVE_ROUTE, '_media_move'],
        'attachments' => [MediaAdminController::ATTACHMENTS_ROUTE, '_media_attachments'],
        'delete' => [MediaAdminController::DELETE_ROUTE, '_media_delete'],
    ];

    private function __construct()
    {
    }

    /**
     * The link to the file explorer on the dashboard that renders the menu, opened on a collection when one is named.
     */
    public static function menuItem(string|TranslatableInterface $label = 'Media', ?string $icon = 'fa fa-photo-film', ?string $collection = null): ControllerMenuItem
    {
        $item = MenuItem::linkTo(MediaAdminController::class, $label, $icon)->setAction('index');

        return null === $collection ? $item : $item->setQueryParameter('collection', $collection);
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
