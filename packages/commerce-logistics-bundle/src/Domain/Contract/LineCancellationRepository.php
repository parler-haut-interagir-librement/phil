<?php

declare(strict_types=1);

namespace Phil\CommerceLogisticsBundle\Domain\Contract;

use Phil\CommerceLogisticsBundle\Domain\Model\LineCancellation;

interface LineCancellationRepository
{
    public function addCancellation(LineCancellation $cancellation): void;

    /**
     * @return list<LineCancellation> the order's cancellations, oldest first
     */
    public function cancellationsOf(string $orderNumber): array;
}
