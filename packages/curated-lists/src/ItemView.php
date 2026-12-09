<?php

declare(strict_types=1);

namespace Phil\CuratedLists;

use Uri\WhatWg\Url;

/**
 * How an export shows an item: the label the application gives it and, when it has one, the address of its page.
 *
 * The label is made safe rather than refused, as it comes from the content: invalid UTF-8 is replaced, every control
 * character and run of white space becomes one space, and it is cut at 200 characters. The address is kept only when it
 * is an absolute `http` or `https` URL, serialized as a browser would: without white space, a `<` or a `>`.
 */
final readonly class ItemView
{
    public const int MAX_LABEL_LENGTH = 200;

    public string $label;

    public ?string $url;

    public function __construct(string $label, ?string $url = null)
    {
        $label = trim((string) preg_replace('/[\p{C}\s]+/u', ' ', mb_scrub($label, 'UTF-8')));
        $this->label = mb_substr($label, 0, self::MAX_LABEL_LENGTH, 'UTF-8');
        $this->url = null === $url ? null : $this->url($url);
    }

    private function url(string $url): ?string
    {
        $parsed = Url::parse($url);

        if (!$parsed instanceof Url || !\in_array($parsed->getScheme(), ['http', 'https'], true)) {
            return null;
        }

        // The WHATWG serialization percent-encodes white space, `<` and `>` everywhere they may stand.
        return $parsed->toAsciiString();
    }
}
