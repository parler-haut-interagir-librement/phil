<?php

declare(strict_types=1);

namespace Phil\ContentAccessBundle\Infrastructure\Http;

use Phil\ContentAccess\Decision;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * What a decision means for the HTTP response of a controller:
 *
 * - `assertVisible()`: a hidden content is answered with the same 404 as a content that does not exist — the same
 *   exception, without a message —, so that its address tells nothing;
 * - `cache()`: a personal decision is never kept by a shared cache, nor stored by the browser.
 */
final readonly class DecisionResponses
{
    /**
     * @throws NotFoundHttpException when the content is hidden from the viewer
     */
    public function assertVisible(Decision $decision): void
    {
        if (!$decision->isVisible()) {
            throw new NotFoundHttpException();
        }
    }

    /**
     * Adjusts the cache headers the controller set to what the decision allows, and returns the response: a personal
     * decision makes the response private and never stored; a decision the same for everyone leaves the headers as
     * they are.
     *
     * The library's decisions for everyone — a public content, an early access ended — never change later; a decision
     * that changes at the end of an early access is personal, so no cache keeps it past that instant.
     */
    public function cache(Response $response, Decision $decision): Response
    {
        if ($decision->personal) {
            $response->setPrivate();
            $response->headers->removeCacheControlDirective('s-maxage');
            $response->headers->addCacheControlDirective('no-store');
        }

        return $response;
    }
}
