<?php

declare(strict_types=1);

namespace Phil\FormsBundle\Application;

use Phil\FormsBundle\Application\Contract\LinkRecords;
use Phil\FormsBundle\Domain\Repository\FormRepository;
use Psr\Clock\ClockInterface;

/**
 * Deletes the entries whose time is over, as each form's retention says, and the personal links that expired: personal
 * information is kept no longer than its purpose needs.
 */
final readonly class Retention
{
    public function __construct(
        private FormRepository $forms,
        private ClockInterface $clock,
        private ?LinkRecords $links = null,
    ) {
    }

    /**
     * The invitations the entries answered go first: a failure then leaves the entries for the next run, which finds
     * both, rather than invitations nothing names any more.
     *
     * @return int how many entries were deleted
     */
    public function purge(int $limit): int
    {
        $expired = $this->forms->expired($this->clock->now(), $limit);

        if ([] !== $expired) {
            $this->links?->eraseAnsweredBy(...$expired);
            $this->forms->remove(...$expired);
        }

        return \count($expired);
    }

    /**
     * @return int how many personal links that expired were deleted
     */
    public function purgeLinks(int $limit): int
    {
        return $this->links?->purge($limit) ?? 0;
    }
}
