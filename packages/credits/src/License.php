<?php

declare(strict_types=1);

namespace Phil\Credits;

use Phil\Credits\Exception\InvalidCredits;
use Phil\Credits\Internal\Text;

/**
 * A licence by its name and the address of its text.
 */
final readonly class License
{
    public const int NAME = 200;

    private function __construct(
        public string $name,
        public ?string $url,
    ) {
    }

    /**
     * @throws InvalidCredits
     */
    public static function of(string $name, ?string $url = null): self
    {
        return new self(Text::line($name, 'licence name', self::NAME), null === $url ? null : Text::url($url, 'address of the licence'));
    }

    /**
     * @throws InvalidCredits when the version is not 2.0, 2.5, 3.0 or 4.0
     */
    public static function creativeCommons(CreativeCommons $licence, string $version = '4.0'): self
    {
        if (!\in_array($version, ['2.0', '2.5', '3.0', '4.0'], true)) {
            throw InvalidCredits::because('the version of a Creative Commons licence is not 2.0, 2.5, 3.0 or 4.0');
        }

        return new self(\sprintf('CC %s %s', strtoupper($licence->value), $version), \sprintf('https://creativecommons.org/licenses/%s/%s/', $licence->value, $version));
    }

    public static function cc0(): self
    {
        return new self('CC0 1.0', 'https://creativecommons.org/publicdomain/zero/1.0/');
    }
}
