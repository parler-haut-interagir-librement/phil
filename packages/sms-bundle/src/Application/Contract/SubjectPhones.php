<?php

declare(strict_types=1);

namespace Phil\SmsBundle\Application\Contract;

use Phil\Phone\PhoneNumber;

/**
 * The numbers a person of an access or erasure request is known by here, the package keeping its consents by number:
 * the application gives those of a member's account, a number they no longer use too when it still knows it.
 */
interface SubjectPhones
{
    /**
     * @param string $subject the identifier of the request, opaque to the package
     *
     * @return list<PhoneNumber> none when the identifier names nobody the application knows
     */
    public function phonesOf(string $subject): array;
}
