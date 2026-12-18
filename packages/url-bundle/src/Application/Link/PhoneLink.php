<?php

declare(strict_types=1);

namespace Phil\UrlBundle\Application\Link;

use Override;

/**
 * A phone number, called by `tel:` or written to by `sms:`: digits with an optional `+` before them, and the spaces,
 * dots, hyphens and parentheses people write between them, which the `href` leaves out (RFC 3966, RFC 5724).
 */
final readonly class PhoneLink implements LinkKind
{
    /**
     * @param bool $sms whether the link writes a text message, `sms:`, rather than calls, `tel:`
     */
    public function __construct(
        private bool $sms = false,
    ) {
    }

    #[Override]
    public function name(): string
    {
        return $this->sms ? 'sms' : 'phone';
    }

    #[Override]
    public function label(): string
    {
        return $this->sms ? 'phil_url.link.sms' : 'phil_url.link.phone';
    }

    #[Override]
    public function href(string $value): ?string
    {
        // Three digits at least, the shortest numbers (911, 211); fifteen at most, the longest E.164 allows.
        if (1 !== preg_match('/^\+?[0-9 ().-]+$/D', $value)) {
            return null;
        }

        $digits = str_replace(['+', ' ', '(', ')', '.', '-'], '', $value);

        if (\strlen($digits) < 3 || \strlen($digits) > 15) {
            return null;
        }

        return ($this->sms ? 'sms:' : 'tel:').(str_starts_with($value, '+') ? '+' : '').$digits;
    }

    #[Override]
    public function text(string $value): string
    {
        return $value;
    }
}
