<?php

declare(strict_types=1);

namespace Phil\ActivitypubBundle\Infrastructure\Http;

use Phil\ActivitypubBundle\Application\WebFinger;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

/**
 * A document of the site, as application/activity+json.
 */
final class ActivityResponse
{
    private function __construct()
    {
    }

    /**
     * @param array<array-key, mixed> $document
     */
    public static function of(array $document, int $status = Response::HTTP_OK): JsonResponse
    {
        $response = new JsonResponse(null, $status, ['Content-Type' => WebFinger::MEDIA_TYPE]);
        $response->setEncodingOptions(\JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE);
        $response->setData($document);

        return $response;
    }
}
