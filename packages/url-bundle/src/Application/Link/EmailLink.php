<?php

declare(strict_types=1);

namespace Phil\UrlBundle\Application\Link;

use Override;

/**
 * An e-mail address, written `mailto:`; the characters a `mailto:` address cannot hold as they are, `?`, `#`, `%` or
 * `&`, escaped, so that none of them starts a subject or a body.
 */
final readonly class EmailLink implements LinkKind
{
    #[Override]
    public function name(): string
    {
        return 'email';
    }

    #[Override]
    public function label(): string
    {
        return 'phil_url.link.email';
    }

    #[Override]
    public function href(string $value): ?string
    {
        if (false === filter_var($value, \FILTER_VALIDATE_EMAIL)) {
            return null;
        }

        $local = explode('@', $value);
        $domain = array_pop($local);

        return 'mailto:'.rawurlencode(implode('@', $local)).'@'.strtolower($domain);
    }

    #[Override]
    public function text(string $value): string
    {
        return $value;
    }
}
