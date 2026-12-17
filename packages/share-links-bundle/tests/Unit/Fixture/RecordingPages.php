<?php

declare(strict_types=1);

namespace Phil\ShareLinksBundle\Tests\Unit\Fixture;

use Override;
use Phil\ShareLinks\SharedResource;
use Phil\ShareLinks\ShareLink;
use Phil\ShareLinksBundle\Application\Port\SharedPages;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The application's page of a shared resource, which names what it shows and keeps the links it was shown for.
 */
final class RecordingPages implements SharedPages
{
    /** @var list<ShareLink> */
    public array $shown = [];

    #[Override]
    public function show(Request $request, ShareLink $link, SharedResource $resource, string $address): Response
    {
        $this->shown[] = $link;

        return new Response(\sprintf('%s/%s at %s', $resource->type, $resource->id, $address));
    }
}
