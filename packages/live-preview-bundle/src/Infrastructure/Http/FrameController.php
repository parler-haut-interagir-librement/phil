<?php

declare(strict_types=1);

namespace Phil\LivePreviewBundle\Infrastructure\Http;

use Symfony\Component\HttpFoundation\Response;

/**
 * The empty document the panel writes previews in, in its frame or in a window of its own. It holds nothing private.
 * Its policy outlives what is written in it: no script runs, no form is sent, and only this site frames it.
 */
final readonly class FrameController
{
    /** Without `</body>`, where the debug toolbar of Symfony would write itself. */
    private const string DOCUMENT = '<!doctype html><html data-phil-live-preview-frame><head><meta charset="utf-8"><title></title></head><body>';

    public const string POLICY = "script-src 'none'; object-src 'none'; base-uri 'self'; form-action 'none'; frame-ancestors 'self'";

    public function __invoke(): Response
    {
        return new Response(self::DOCUMENT, Response::HTTP_OK, [
            'Content-Type' => 'text/html; charset=UTF-8',
            'Content-Security-Policy' => self::POLICY,
            'X-Frame-Options' => 'SAMEORIGIN',
            'X-Content-Type-Options' => 'nosniff',
            'X-Robots-Tag' => 'noindex, nofollow',
            'Referrer-Policy' => 'same-origin',
            'Cache-Control' => 'no-store, private',
        ]);
    }
}
