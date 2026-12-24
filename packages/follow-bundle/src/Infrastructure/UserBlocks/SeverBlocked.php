<?php

declare(strict_types=1);

namespace Phil\FollowBundle\Infrastructure\UserBlocks;

use Phil\FollowBundle\Application\Contract\MemberInteractions;
use Phil\FollowBundle\Domain\Contract\FollowRepository;
use Phil\FollowBundle\Domain\Contract\FollowRequestRepository;
use Phil\FollowBundle\Domain\Contract\MutualRepository;
use Phil\FollowBundle\Domain\Identifier;
use Phil\FollowBundle\Domain\ValueObject\MemberPair;
use Phil\FollowBundle\Infrastructure\Doctrine\DbalMemberLinks;

/**
 * Ends what still joins the members one of whom blocks the other: the blocks taken before the bundle followed them, which
 * `SeverOnBlock` never heard of. Each link is removed on its own, so that a dry run counts what a run removes.
 */
final readonly class SeverBlocked
{
    public function __construct(
        private DbalMemberLinks $links,
        private FollowRepository $follows,
        private MutualRepository $mutuals,
        private FollowRequestRepository $requests,
        private MemberInteractions $interactions,
        private string $memberType = 'member',
    ) {
    }

    /**
     * @return array{follows: int, mutuals: int, requests: int} how many were removed, or would be in a dry run
     */
    public function __invoke(bool $dryRun = false): array
    {
        $severed = ['follows' => 0, 'mutuals' => 0, 'requests' => 0];

        foreach ($this->links->follows($this->memberType) as [$member, $followed]) {
            if (!$this->interactions->mayFollow($member, $followed) && ($dryRun || $this->follows->remove($member, Identifier::subject($this->memberType, $followed)))) {
                ++$severed['follows'];
            }
        }

        foreach ($this->links->mutuals() as [$first, $second]) {
            if (!$this->interactions->mayFollow($first, $second) && ($dryRun || $this->mutuals->remove(MemberPair::of($first, $second)))) {
                ++$severed['mutuals'];
            }
        }

        foreach ($this->links->requests($this->memberType) as [$id, $requester, $asked]) {
            if (!$this->interactions->mayFollow($requester, $asked) && ($dryRun || $this->requests->remove($id))) {
                ++$severed['requests'];
            }
        }

        return $severed;
    }
}
