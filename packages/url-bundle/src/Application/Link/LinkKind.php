<?php

declare(strict_types=1);

namespace Phil\UrlBundle\Application\Link;

/**
 * A kind of link the field `LinkType` offers: a web address, an e-mail address, a phone number — and, from the
 * application, a page of its content or a file of its media library, which only it knows how to address. A service
 * that implements it is offered by the field, under its name.
 */
interface LinkKind
{
    /**
     * The name the field submits and a `Link` keeps: `url`, `email`, `page`; lowercase letters, digits, `-` and `_`.
     */
    public function name(): string;

    /**
     * The label of the choice, a translation key of the domain `messages` or a text.
     */
    public function label(): string;

    /**
     * The `href` of a value typed or chosen, or `null` when the value is none of this kind.
     */
    public function href(string $value): ?string;

    /**
     * The text of the link when nobody wrote one: the address as people read it, the page's title.
     */
    public function text(string $value): string;
}
