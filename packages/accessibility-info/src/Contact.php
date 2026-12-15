<?php

declare(strict_types=1);

namespace Phil\AccessibilityInfo;

use Phil\AccessibilityInfo\Exception\InvalidAccessibilityInfo;
use Phil\AccessibilityInfo\Internal\Text;

/**
 * Who answers questions, accommodation requests and requests for another way to get the service (CAN-ASC-5.2.1,
 * clause 13). A role is enough: a person's name is not required.
 */
final readonly class Contact
{
    public const int NAME = 120;

    public const int EMAIL = 254;

    public const int PHONE = 40;

    private function __construct(
        public string $name,
        public ?string $email,
        public ?string $phone,
    ) {
    }

    /**
     * @param string $name a person or a role, such as "Accessibility desk"
     *
     * @throws InvalidAccessibilityInfo when a text breaks its rule, or there is no way to reach the contact
     */
    public static function of(string $name, ?string $email = null, ?string $phone = null): self
    {
        if (null === $email && null === $phone) {
            throw InvalidAccessibilityInfo::because('a contact has an email address or a phone number');
        }

        if (null !== $email && false === filter_var(Text::line($email, 'email address', self::EMAIL), \FILTER_VALIDATE_EMAIL)) {
            throw InvalidAccessibilityInfo::because('the email address is not valid');
        }

        return new self(Text::line($name, 'contact name', self::NAME), $email, null === $phone ? null : Text::line($phone, 'phone number', self::PHONE));
    }
}
