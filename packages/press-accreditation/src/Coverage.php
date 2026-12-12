<?php

declare(strict_types=1);

namespace Phil\PressAccreditation;

use Phil\PressAccreditation\Exception\InvalidAccreditation;
use Phil\PressAccreditation\Internal\Rules;

/**
 * A piece an accredited outlet published about the event. It names the outlet, never the person: it stays after the
 * requests are purged, for the organiser's press review.
 */
final readonly class Coverage
{
    /**
     * @param non-empty-string $outlet
     */
    private function __construct(
        public string $outlet,
        public string $url,
        public Medium $medium,
    ) {
    }

    /**
     * @throws InvalidAccreditation when the outlet or the link breaks its rule
     */
    public static function of(string $outlet, string $url, Medium $medium): self
    {
        return new self(Rules::text($outlet, 'an outlet', AccreditationRequest::MAX_OUTLET), Rules::url($url, 'a coverage link'), $medium);
    }
}
