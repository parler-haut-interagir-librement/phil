<?php

declare(strict_types=1);

namespace Phil\FormsBundle\Domain\Subject;

/**
 * What an `EmailDigester` whose key was replaced implements too, so that an access or erasure request still finds the
 * entries kept under the keys before.
 */
interface PreviousEmailDigests
{
    /**
     * The digests of the address under the replaced keys, normalized as `EmailDigester::digest()` does.
     *
     * @return list<string>
     */
    public function previous(string $email): array;
}
