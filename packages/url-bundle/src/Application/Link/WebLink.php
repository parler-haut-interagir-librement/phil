<?php

declare(strict_types=1);

namespace Phil\UrlBundle\Application\Link;

use Override;
use Phil\Url\Exception\UrlException;
use Phil\Url\TrackingParameters;
use Phil\Url\Url;

/**
 * A web address, read by `Url`: `https://` added when the scheme is missing, the tracking parameters taken out when the
 * application asks for it (`phil_url.link.strip_tracking`), shown as people read it.
 */
final readonly class WebLink implements LinkKind
{
    public function __construct(
        private bool $allowLocalhost = false,
        private ?TrackingParameters $tracking = null,
    ) {
    }

    #[Override]
    public function name(): string
    {
        return 'url';
    }

    #[Override]
    public function label(): string
    {
        return 'phil_url.link.url';
    }

    #[Override]
    public function href(string $value): ?string
    {
        return $this->url($value)?->toString();
    }

    #[Override]
    public function text(string $value): string
    {
        return $this->url($value)?->display() ?? $value;
    }

    private function url(string $value): ?Url
    {
        try {
            $url = Url::fromString(1 === preg_match('#^[a-z][a-z0-9+.-]*:#i', $value) ? $value : 'https://'.$value, $this->allowLocalhost);
        } catch (UrlException) {
            return null;
        }

        return $this->tracking instanceof TrackingParameters ? $url->withoutTracking($this->tracking) : $url;
    }
}
