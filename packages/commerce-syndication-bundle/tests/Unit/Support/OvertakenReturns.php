<?php

declare(strict_types=1);

namespace Phil\CommerceSyndicationBundle\Tests\Unit\Support;

use Closure;
use Override;
use Phil\CommerceSyndicationBundle\Domain\Model\PartnerReturn;
use Phil\CommerceSyndicationBundle\Domain\Repository\PartnerReturnRepository;

/**
 * The returns of a store, overtaken once: right before the order is locked for the first time, something else happens
 * — another connection commits a return of the same order, or the lock is lost.
 */
final class OvertakenReturns implements PartnerReturnRepository
{
    public int $locks = 0;

    /**
     * @param Closure(): void $meanwhile
     */
    public function __construct(
        private readonly PartnerReturnRepository $returns,
        private readonly Closure $meanwhile,
    ) {
    }

    #[Override]
    public function findReturn(string $partner, string $returnNumber): ?PartnerReturn
    {
        return $this->returns->findReturn($partner, $returnNumber);
    }

    #[Override]
    public function addReturn(PartnerReturn $return): void
    {
        $this->returns->addReturn($return);
    }

    #[Override]
    public function returnsOf(string $partner, string $orderNumber): array
    {
        return $this->returns->returnsOf($partner, $orderNumber);
    }

    #[Override]
    public function lockReturnsOf(string $partner, string $orderNumber): array
    {
        if (1 === ++$this->locks) {
            ($this->meanwhile)();
        }

        return $this->returns->lockReturnsOf($partner, $orderNumber);
    }
}
