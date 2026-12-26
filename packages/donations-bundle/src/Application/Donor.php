<?php

declare(strict_types=1);

namespace Phil\DonationsBundle\Application;

use Phil\DonationsBundle\Domain\Exception\DonationRefused;

/**
 * Who made a gift: where to write to them, their name, their language, and the address an official tax receipt states.
 */
final readonly class Donor
{
    /** The language, `en`, `fr` or `fr_CA`; null for the application's default. */
    public ?string $locale;

    /**
     * @param string|null  $email   where to thank them, null when they are not to be written to
     * @param string|null  $name    their full name, as a tax receipt states it
     * @param string|null  $locale  `fr-CA` is read as `fr_CA`
     * @param list<string> $address the lines of their postal address, up to ten
     *
     * @throws DonationRefused when the e-mail address, the name, the locale or a line is refused
     */
    public function __construct(
        public ?string $email = null,
        public ?string $name = null,
        ?string $locale = null,
        public array $address = [],
    ) {
        if (null !== $email && (\strlen($email) > 254 || false === filter_var($email, \FILTER_VALIDATE_EMAIL))) {
            throw DonationRefused::because('The address of a donor is an e-mail address of 254 characters at most.');
        }

        if (\count($address) > 10) {
            throw DonationRefused::because('The postal address of a donor has ten lines at most.');
        }

        foreach ([...(null === $name ? [] : [$name]), ...$address] as $text) {
            if ('' === trim($text) || 1 !== preg_match('/^\P{Cc}{1,200}$/uD', $text)) {
                throw DonationRefused::because('The name of a donor and each line of their address are 1 to 200 characters on one line.');
            }
        }

        $locale = null === $locale ? null : str_replace('-', '_', $locale);

        if (null !== $locale && 1 !== preg_match('/^[a-z]{2,3}(?:_[A-Za-z0-9]{2,8})?$/D', $locale)) {
            throw DonationRefused::because('The locale of a donor is a language code, then optionally a region, as fr_CA.');
        }

        $this->locale = $locale;
    }
}
