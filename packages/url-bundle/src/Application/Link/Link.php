<?php

declare(strict_types=1);

namespace Phil\UrlBundle\Application\Link;

/**
 * A link as an editor sets it: its kind and the value typed or chosen, the `href` they make, and the attributes of the
 * tag — its text, a new window, a title, a name for screen readers, a download, an anchor. `link_tag` writes it as a
 * whole `<a>` tag.
 */
final readonly class Link
{
    /**
     * @param string       $href      the address the kind made of the value, the anchor included
     * @param string       $text      the text shown, the kind's own when nobody wrote one
     * @param bool         $newWindow whether it opens in a new window, `target="_blank"`, which adds `noopener noreferrer`
     * @param string|null  $ariaLabel the name screen readers announce, when the text alone does not say where it leads
     * @param list<string> $rel       the other relations, `nofollow`, `sponsored` or `ugc`
     */
    public function __construct(
        public string $kind,
        public string $value,
        public string $href,
        public string $text,
        public bool $newWindow = false,
        public ?string $title = null,
        public ?string $ariaLabel = null,
        public bool $download = false,
        public ?string $anchor = null,
        public array $rel = [],
    ) {
    }

    /**
     * The value of `rel`: the relations asked for, then those a new window needs, so that the page opened can neither
     * reach this one by `window.opener` nor learn its address; `null` when there are none.
     */
    public function relation(): ?string
    {
        $rel = array_unique([...$this->rel, ...($this->newWindow ? ['noopener', 'noreferrer'] : [])]);

        return [] === $rel ? null : implode(' ', $rel);
    }
}
