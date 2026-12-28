<?php

declare(strict_types=1);

namespace Phil\SmsBundle\Infrastructure\Privacy;

use Override;
use Phil\Phone\Exception\InvalidPhoneNumber;
use Phil\Phone\PhoneNumber;
use Phil\SmsBundle\Application\Consents;
use Phil\SmsBundle\Application\Contract\SubjectPhones;

/**
 * The default: the identifier of the request is the number itself, in E.164, as for a person who texted without an
 * account. An application whose accounts have other identifiers gives its own `SubjectPhones`.
 */
final readonly class SubjectIsPhone implements SubjectPhones
{
    #[Override]
    public function phonesOf(string $subject): array
    {
        try {
            $phone = PhoneNumber::parse($subject);
        } catch (InvalidPhoneNumber) {
            return [];
        }

        return Consents::key($phone) === $subject ? [$phone] : [];
    }
}
