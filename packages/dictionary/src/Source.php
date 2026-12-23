<?php

declare(strict_types=1);

namespace Phil\Dictionary;

use Phil\Dictionary\Exception\InvalidLexicalData;

/**
 * Where an answer comes from and under which licence: data under CC BY-SA, such as the Wiktionary's, may be shown only
 * with its attribution, so every entry carries its own.
 */
final readonly class Source
{
    /**
     * @param string      $license the SPDX identifier of the data's licence, such as `CC-BY-SA-4.0`
     * @param string|null $url     the page the attribution links to
     *
     * @throws InvalidLexicalData without a name or a licence, or with an address that is not http(s)
     */
    public function __construct(
        public string $name,
        public string $license,
        public ?string $url = null,
    ) {
        if ('' === trim($name)) {
            throw InvalidLexicalData::because('A source has a name: the attribution shows it.');
        }
        if ('' === trim($license)) {
            throw InvalidLexicalData::because(\sprintf('The source "%s" names the licence of its data.', $name));
        }
        // The attribution is a link in the page: a `javascript:` address must not reach it.
        if (null !== $url && 1 !== preg_match('~^https?://[^/\s]~i', $url)) {
            throw InvalidLexicalData::because(\sprintf('The source "%s" links to an http(s) address; got "%s".', $name, $url));
        }
    }
}
