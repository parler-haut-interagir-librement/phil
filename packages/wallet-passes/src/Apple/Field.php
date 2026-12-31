<?php

declare(strict_types=1);

namespace Phil\WalletPasses\Apple;

use DateTimeImmutable;
use Phil\WalletPasses\Exception\PassRefused;
use Phil\WalletPasses\Internal\Text;
use Phil\WalletPasses\LocalizedText;

/**
 * A label and its value on a pass. With a change message, the phone tells the person when an update changes the value;
 * `%@` in the message is the new value.
 */
final readonly class Field
{
    private function __construct(
        public string $key,
        public LocalizedText $label,
        public DateTimeImmutable|LocalizedText|string $value,
        public ?LocalizedText $changeMessage,
        public bool $inEventTimeZone,
    ) {
        if (1 !== preg_match('/^[A-Za-z0-9_.-]{1,64}$/D', $key)) {
            throw PassRefused::because('The key of a field has 1 to 64 letters, digits, dots, hyphens or underscores.');
        }

        if ($changeMessage instanceof LocalizedText && array_any($changeMessage->translations, static fn (string $text): bool => !str_contains($text, '%@'))) {
            throw PassRefused::because('A change message holds "%@", where the phone writes the new value, in every language.');
        }
    }

    public static function text(string $key, LocalizedText $label, LocalizedText|string $value, ?LocalizedText $changeMessage = null): self
    {
        return new self($key, $label, \is_string($value) ? Text::block($value, 'The value of a field') : $value, $changeMessage, false);
    }

    /**
     * A date and a time, which the phone writes in the reader's language.
     *
     * @param bool $inEventTimeZone shows the time in the zone of `$value`, that of the venue; the zone of the phone
     *                              otherwise
     */
    public static function dateTime(string $key, LocalizedText $label, DateTimeImmutable $value, bool $inEventTimeZone = true, ?LocalizedText $changeMessage = null): self
    {
        return new self($key, $label, $value, $changeMessage, $inEventTimeZone);
    }

    /**
     * An HTTPS address, which the phone makes a link of on the back of the pass.
     */
    public static function link(string $key, LocalizedText $label, string $url): self
    {
        return new self($key, $label, Text::https($url, 'The link of a field'), null, false);
    }
}
