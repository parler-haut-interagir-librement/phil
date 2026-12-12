<?php

declare(strict_types=1);

namespace Phil\LandingPages\Rendering;

/**
 * A page ready to send: its body for the site's layout, what goes in the layout's head, and its response headers.
 */
final readonly class RenderedPage
{
    /**
     * @param string                $body    the page's HTML, for the content block of the site's layout
     * @param string                $head    the <title> and <meta> elements of the page, escaped
     * @param array<string, string> $headers
     */
    public function __construct(
        public string $body,
        public string $head,
        public array $headers,
    ) {
    }
}
