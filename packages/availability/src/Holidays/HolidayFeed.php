<?php

declare(strict_types=1);

namespace Phil\Availability\Holidays;

use Phil\Availability\Exception\InvalidFeed;
use Phil\Availability\Internal\Text;
use SensitiveParameter;

/**
 * A calendar of holidays published at an address, as iCalendar. The address of a private calendar carries its secret:
 * it goes in no log and no message.
 */
final readonly class HolidayFeed
{
    public const int MAX_ADDRESS_LENGTH = 2048;

    /**
     * @throws InvalidFeed when the identifier or the address is out of bounds; whether the address can be read is up to
     *                     the `HolidaySource`
     */
    public function __construct(
        public string $id,
        #[SensitiveParameter]
        public string $address,
    ) {
        if (!Text::isId($id)) {
            throw InvalidFeed::because(\sprintf('The identifier of a feed is 1 to %d bytes, on one line.', Text::MAX_ID_BYTES));
        }

        if (!Text::isLine($address, self::MAX_ADDRESS_LENGTH)) {
            throw InvalidFeed::because(\sprintf('The address of a feed is 1 to %d characters, on one line.', self::MAX_ADDRESS_LENGTH));
        }
    }
}
