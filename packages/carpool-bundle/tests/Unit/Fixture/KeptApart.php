<?php

declare(strict_types=1);

namespace Phil\CarpoolBundle\Tests\Unit\Fixture;

use Override;
use Phil\CarpoolBundle\Application\Contract\MemberMeetings;

/**
 * The pairs of members who blocked each other, whichever did.
 */
final class KeptApart implements MemberMeetings
{
    /** @var list<array{string, string}> */
    public array $pairs = [];

    /** @var list<list<string>> the others asked about, one entry a call */
    public array $asked = [];

    public function between(string $one, string $other): void
    {
        $this->pairs[] = [$one, $other];
    }

    #[Override]
    public function keptApart(string $member, array $others): array
    {
        $this->asked[] = $others;

        return array_values(array_filter($others, fn (string $other): bool => \in_array([$member, $other], $this->pairs, true) || \in_array([$other, $member], $this->pairs, true)));
    }
}
