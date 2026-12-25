<?php

declare(strict_types=1);

namespace Phil\CarpoolBundle\Tests\Unit\Fixture;

use Override;
use Phil\CarpoolBundle\Application\Contract\MemberDirectory;

/**
 * Names every member but `nameless`, and counts how often it is asked.
 */
final class Names implements MemberDirectory
{
    /** @var list<list<string>> */
    public array $asked = [];

    #[Override]
    public function names(array $members): array
    {
        $this->asked[] = $members;
        $names = [];

        foreach ($members as $member) {
            if ('nameless' !== $member) {
                $names[$member] = 'Name of '.$member;
            }
        }

        return $names;
    }

    public function forget(): void
    {
        $this->asked = [];
    }
}
