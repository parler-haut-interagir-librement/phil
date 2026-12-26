<?php

declare(strict_types=1);

namespace Phil\DonationsBundle\Domain\Donation;

use Phil\DonationsBundle\Domain\Exception\DonationRefused;

/**
 * A gift made in someone's name, and the address to tell of it, when the donor gives one: the application sends the
 * notice, without the amount unless the donor chose to share it.
 */
final readonly class Tribute
{
    /** The longest name, in characters. */
    public const int MAX_NAME = 120;

    /** What a mail program turns into a link: a `/`, an `@`, `www.`, or a dot stuck between a word and two letters. */
    private const string WEB_ADDRESS = '#[/@]|\bwww\.|[\p{L}\p{N}][.\x{3002}\x{FF0E}\x{FF61}]\p{L}{2}#iu';

    /**
     * @throws DonationRefused when the name is blank, longer than 120 characters, padded with spaces, or holds a control
     *                         character or a web address, or when the address is not an e-mail address
     */
    public function __construct(
        public TributeKind $kind,
        public string $name,
        public ?string $notify = null,
    ) {
        if (1 !== preg_match('/^[^\s\p{Cc}](?:[^\p{Cc}]{0,118}[^\s\p{Cc}])?$/uD', $name)) {
            throw DonationRefused::because(\sprintf('The name a gift is made in is 1 to %d characters, without spaces around or control characters.', self::MAX_NAME));
        }

        // The notice carries the name to a third party, in the organization's name.
        if (self::holdsWebAddress($name)) {
            throw DonationRefused::because('The name a gift is made in holds no web address: put a space after a dot, as in "J. Robert".');
        }

        if (null !== $notify && (\strlen($notify) > 254 || false === filter_var($notify, \FILTER_VALIDATE_EMAIL))) {
            throw DonationRefused::because("The address to tell of a gift made in someone's name is an e-mail address of 254 characters at most.");
        }
    }

    public static function holdsWebAddress(string $name): bool
    {
        return 1 === preg_match(self::WEB_ADDRESS, $name);
    }

    /**
     * The name with a space after the dots that would make a link: `J.Robert` becomes `J. Robert`.
     */
    public static function spaced(string $name): string
    {
        return (string) preg_replace('/(?<=[\p{L}\p{N}])([.\x{3002}\x{FF0E}\x{FF61}])(?=\p{L}{2})/u', '$1 ', $name);
    }
}
