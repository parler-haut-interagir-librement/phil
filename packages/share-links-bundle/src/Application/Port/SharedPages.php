<?php

declare(strict_types=1);

namespace Phil\ShareLinksBundle\Application\Port;

use Phil\ShareLinks\SharedResource;
use Phil\ShareLinks\ShareLink;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The application's read-only page of a shared resource, called once the link opened it. The bundle has checked the
 * token, the expiry, the password, the policy and the scope; it adds the headers of a shared page to the response.
 *
 * Links on the page to the resources below it, when the link covers them, go to the route
 * `phil_share_links_open_descendant` with the same `address`; any other link leaves the shared page.
 */
interface SharedPages
{
    /**
     * @param SharedResource $resource the resource asked for: the link's own, or one below it
     * @param string         $address  the path segment of the link, its readable prefix and its token, for the links
     *                                 of the page to its descendants
     */
    public function show(Request $request, ShareLink $link, SharedResource $resource, string $address): Response;
}
