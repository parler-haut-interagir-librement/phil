<?php

declare(strict_types=1);

namespace Phil\Contact;

use Override;
use Phil\Contact\Exception\InvalidContact;
use Phil\EmailAddress\EmailAddress;
use Phil\EmailAddress\Exception\InvalidEmailAddress;
use Phil\EmailAddress\SyntaxPolicy;
use Stringable;

/**
 * An email address, its domain in lowercase. A domain in another script is checked in its ASCII form and kept as
 * written: `ada@exämple.com`.
 */
final readonly class Email implements Stringable
{
    private function __construct(
        public string $value,
    ) {
    }

    public static function of(string $input): self
    {
        $text = trim($input);
        $at = strrpos($text, '@');
        $domain = false === $at ? '' : mb_strtolower(substr($text, $at + 1));
        $local = false === $at ? '' : substr($text, 0, $at);

        // At most 254 bytes as written, the at sign included, whatever the length of the domain's ASCII form.
        if ('' === $domain || \strlen($local) + \strlen($domain) >= 254) {
            throw InvalidContact::email($input);
        }

        // A quoted part before the @ stays an address, as a card may carry one: `"a,da"@example.com`.
        try {
            EmailAddress::parse($local.'@'.$domain, new SyntaxPolicy(quotedLocalPart: true));
        } catch (InvalidEmailAddress) {
            throw InvalidContact::email($input);
        }

        return new self($local.'@'.$domain);
    }

    /**
     * The `mailto:` address.
     */
    public function link(): string
    {
        return 'mailto:'.$this->value;
    }

    public function equals(self $other): bool
    {
        return $this->value === $other->value;
    }

    #[Override]
    public function __toString(): string
    {
        return $this->value;
    }
}
