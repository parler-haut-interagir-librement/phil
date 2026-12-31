<?php

declare(strict_types=1);

namespace Phil\WebmentionBundle\Application\Contract;

use Phil\Url\Url;

/**
 * The addresses of the person a request of phil/privacy-bundle is about: their site, or their page on a shared one. The
 * mentions of an address are those its pages wrote. The bundle's `AddressSubjects` reads the subject as an address; an
 * application that knows the sites of its members replaces it.
 */
interface MentionSubjects
{
    /**
     * @return list<Url>
     */
    public function addressesOf(string $subject): array;
}
