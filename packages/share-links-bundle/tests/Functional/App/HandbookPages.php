<?php

declare(strict_types=1);

namespace Phil\ShareLinksBundle\Tests\Functional\App;

use Override;
use Phil\ShareLinks\SharedResource;
use Phil\ShareLinks\ShareLink;
use Phil\ShareLinksBundle\Application\Port\SharedPages;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The application's page of a shared resource, cacheable as its other pages are.
 */
final class HandbookPages implements SharedPages
{
    #[Override]
    public function show(Request $request, ShareLink $link, SharedResource $resource, string $address): Response
    {
        return new Response('The handbook '.$resource->id, headers: ['Cache-Control' => 'public, max-age=600']);
    }
}
