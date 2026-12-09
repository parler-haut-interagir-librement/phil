<?php

declare(strict_types=1);

namespace Phil\FeedImport\Source;

use Phil\Url\Url;

/**
 * What a source gave: the text of a feed and the address that answered it, after its redirects — the base of the
 * relative addresses the feed holds —, or word that nothing changed since the validators sent, a `304 Not Modified`.
 */
final readonly class Fetched
{
    private function __construct(
        public ?string $body,
        public ?Url $url,
        public FetchValidators $validators,
    ) {
    }

    public static function body(string $body, Url $url, FetchValidators $validators = new FetchValidators()): self
    {
        return new self($body, $url, $validators);
    }

    public static function notModified(FetchValidators $validators): self
    {
        return new self(null, null, $validators);
    }

    public function isNotModified(): bool
    {
        return null === $this->body;
    }
}
