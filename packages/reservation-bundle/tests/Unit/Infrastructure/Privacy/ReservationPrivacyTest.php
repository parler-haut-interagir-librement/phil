<?php

declare(strict_types=1);

namespace Phil\ReservationBundle\Tests\Unit\Infrastructure\Privacy;

use Override;
use Phil\ReservationBundle\Domain\Event\HolderErasing;
use Phil\ReservationBundle\Domain\Model\Reservation;
use Phil\ReservationBundle\Infrastructure\Doctrine\DoctrineReservationRepository;
use Phil\ReservationBundle\Infrastructure\Privacy\ReservationPrivacy;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(DoctrineReservationRepository::class)]
#[CoversClass(HolderErasing::class)]
#[CoversClass(Reservation::class)]
#[CoversClass(ReservationPrivacy::class)]
final class ReservationPrivacyTest extends ReservationPrivacyTestCase
{
    #[Override]
    protected function variable(): ?string
    {
        return null;
    }
}
